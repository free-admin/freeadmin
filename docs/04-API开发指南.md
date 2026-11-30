# 04 API 开发指南

> 本篇面向需要把 FreeAdmin 作为「接口服务端」使用的开发者：给小程序、App、第三方系统提供数据接口，或对接自己的业务系统。
> 读完你应该能：5 分钟调通内置接口、理解 Token / 加密 / 签名 / 限流四层安全机制、独立开发并授权一个新接口、写出可直接上线的客户端对接代码。

---

## 目录

1. [API 应用概览](#一api-应用概览)
2. [快速体验：5 分钟调通第一个接口](#二快速体验5-分钟调通第一个接口)
3. [内置接口清单](#三内置接口清单)
4. [安全机制详解](#四安全机制详解)
5. [开发自己的接口](#五开发自己的接口)
6. [CRUD 生成器产出的 API](#六crud-生成器产出的-api)
7. [客户端对接完整示例](#七客户端对接完整示例)
8. [在线接口文档与调试](#八在线接口文档与调试)
9. [生产环境配置清单](#九生产环境配置清单)
10. [排错 FAQ](#十排错-faq)

---

## 一、API 应用概览

### 1.1 定位与设计

FreeAdmin 的接口能力是「后台的一部分，但完全独立运行」：

| 设计点 | 说明 |
| --- | --- |
| 独立应用 | `app/api/` 与 `app/admin/` 平级，互不影响；后台升级不会破坏接口 |
| 独立鉴权 | 不读后台 Session，使用 `Authorization: Bearer {token}`，天然适合 App / 小程序 / 服务端调用 |
| 统一入口 | 所有接口都是 `/api/{版本}/{controller}/{action}`（默认 `/api/v1/...`，多版本见第六章 6.4），没有散落的路由文件 |
| 自动注册 | 控制器方法加 `#[ApiDoc]` 即自动注册路由、自动出现在在线文档 |
| 与后台同一套模型/验证器 | 后台和接口复用 `app/common/model`、`app/common/service`，不做重复建设 |
| 安全内建 | 客户端凭证、Token、AES 报文加密、HMAC 签名防重放、限流、日志全部内置 |

> 一句话：**在后台写完业务，接口只需「加一个注解的控制器」就能对外提供，且默认就是加密 + 签名 + 限流的安全形态。**

### 1.2 目录结构

```
app/api/                          # 接口应用
├── controller/                   # 接口控制器（Auth、User、Doc + CRUD 生成）
│   ├── Auth.php                  # 令牌接口（登录/刷新/注销/自检）
│   ├── User.php                  # 管理员接口（信息/列表）
│   ├── Doc.php                   # 在线接口文档
│   └── v2/                       # 非默认版本控制器（v2+，按需创建）
├── validate/                     # 接口验证器（与后台验证器分开维护）
│   └── v2/                       # 非默认版本验证器
├── route/app.php                 # 唯一路由文件：遍历 ApiRoutes 自动注册
├── support/ApiRoutes.php         # 接口注册表：内置清单 + 注解自动发现（含多版本）
└── view/doc.html                 # 在线接口文档页面

app/common/
├── base/BaseApiController.php    # 接口控制器基类（统一返回/分页/鉴权/事务）
├── attribute/ApiDoc.php          # #[ApiDoc] 注解类（同时驱动路由与文档）
├── middleware/
│   ├── CrossDomain.php           # 跨域与预检
│   ├── ApiLog.php                # 接口日志
│   ├── RateLimit.php             # 固定窗口限流
│   ├── ApiCrypt.php              # 报文解密 / 签名校验 / 响应加密
│   └── ApiAuth.php               # Token 鉴权
├── library/
│   ├── Encrypt.php               # AES 统一入口
│   └── crypt/
│       ├── Aes.php               # AES-256-CBC 实现
│       ├── Sign.php              # HMAC-SHA256 签名与防重放
│       └── ...
├── library/token/ApiToken.php    # 令牌签发与解析
└── service/ApiService.php        # 客户端凭证、令牌、接口日志服务
```

### 1.3 一次接口请求的完整链路

```mermaid
sequenceDiagram
    participant C as 客户端
    participant R as public/index.php
    participant M as api 应用中间件
    participant Ctl as 控制器（BaseApiController）
    participant DB as MySQL

    C->>R: POST /api/v1/notice/list<br/>Header: Bearer + X-Sign + X-Encrypt
    R->>M: 路由到 api 应用
    M->>M: CrossDomain 跨域
    M->>M: ApiLog 记录请求
    M->>M: RateLimit 限流（超限返回 429）
    M->>M: ApiCrypt 解密报文 + 校验签名
    M->>M: SensitiveFilter 敏感词过滤
    M->>M: ApiAuth 校验 Token
    M->>M: DemoGuard 演示模式拦截写操作
    M->>Ctl: 进入业务方法（参数已是明文）
    Ctl->>DB: 查询 / 写入
    Ctl-->>C: apiSuccess / apiTable
    M->>M: X-Encrypt: 1 时加密 data
    M-->>C: {code, msg, data 或 encrypt}
```

### 1.4 中间件顺序

`app/api/middleware.php` 中定义的顺序（顺序即执行顺序，不要随意调整）：

| 顺序 | 中间件 | 职责 | 典型失败 |
| --- | --- | --- | --- |
| 1 | `CrossDomain` | 跨域头、OPTIONS 预检 | - |
| 2 | `ApiLog` | 记录接口日志（脱敏） | - |
| 3 | `RateLimit` | 固定窗口限流 | HTTP 429 |
| 4 | `ApiCrypt` | 解密请求、验签、加密响应 | 400 / 403 |
| 5 | `SensitiveFilter` | 敏感词过滤 | 业务提示 |
| 6 | `ApiAuth` | Token 校验与续期 | HTTP 401 |
| 7 | `DemoGuard` | 演示模式下拦截写操作 | 403 |

### 1.5 返回格式约定

**普通接口**（`apiSuccess` / `apiError`）：

```json
{
  "code": 0,
  "msg": "操作成功",
  "data": { "id": 1 }
}
```

**表格/列表接口**（`apiTable`，分页信息放在 `data` 内）：

```json
{
  "code": 0,
  "msg": "",
  "data": {
    "list": [ { "id": 1 } ],
    "count": 128,
    "page": 1,
    "limit": 20
  }
}
```

**HTTP 状态码映射**（抛出 `ApiException` 时；控制器用 `apiError()` 直接返回时 HTTP 恒为 200，以 `code` 为准）：

| 业务 code | HTTP 状态 | 含义 |
| --- | --- | --- |
| 0 | 200 | 成功 |
| 1 | 200 | 业务失败（参数不合法、库存不足等） |
| 401 | 401 | 未登录 / Token 无效或过期 |
| 403 | 403 | 无权限 / 签名失败 / 客户端未注册 |
| 404 | 200 | 数据不存在（业务码；未注册路由的 404 才是 HTTP 404） |
| 422 | 200 | 验证器校验失败（`msg` 为首条错误） |
| 429 | 429 | 触发限流 |
| 500 | 500 | 服务端异常 |

> 前端判断原则：先看 HTTP 状态码处理鉴权跳转，再看 `code === 0` 判断业务成功。

### 1.6 与后台的隔离

- 接口应用**不渲染后台布局**，不读 Session，不写后台登录态；
- 后台的权限节点与接口的权限节点共用 `fa_auth_node`，但 `app` 字段区分（后台 `admin`、接口 `api`）；
- 演示模式（`DEMO_MODE`）同样作用于接口：非 GET 请求一律拦截（`demo.allow` 白名单之外），避免演示站被写数据。

---

## 二、快速体验：5 分钟调通第一个接口

### 2.1 准备

1. 本地已按 [01-快速开始](01-快速开始.md) 完成安装，站点已启动（如 `http://127.0.0.1:8000`）；
2. 确认 `.env` 中已生成以下密钥（安装命令会自动写入）：

```ini
[SECURITY]
AES_KEY = 32字节随机字符串
SIGN_SECRET = 32字节随机字符串
ADMIN_TOKEN = 后台配置加密主密钥
```

3. 默认联调客户端（`config/freeadmin.php` → `api.clients`）：

| 参数 | 默认值 |
| --- | --- |
| client_id | `freeadmin_client` |
| client_secret | `freeadmin_secret_123456` |

> 生产环境务必修改默认 `client_secret`，或在后台「系统配置 → 接口设置 → api_clients」中新增客户端。

### 2.2 第一步：客户端凭证自检

`auth/check` 属于白名单接口，**不需要 Token、不需要签名、不需要加密**，最适合联调第一步：

```bash
curl.exe -X POST "http://127.0.0.1:8000/api/v1/auth/check" ^
  -H "Content-Type: application/json" ^
  -d "{\"client_id\":\"freeadmin_client\",\"client_secret\":\"freeadmin_secret_123456\"}"
```

成功返回：

```json
{
  "code": 0,
  "msg": "客户端凭证有效",
  "data": {
    "client_id": "freeadmin_client",
    "token_expire": 7200,
    "sign_expire": 300,
    "encrypt_enable": true
  }
}
```

这一步能验证：站点可访问、路由正常、客户端凭证正确、加密开关状态。

### 2.3 第二步：获取访问令牌

```bash
curl.exe -X POST "http://127.0.0.1:8000/api/v1/auth/login" ^
  -H "Content-Type: application/json" ^
  -d "{\"client_id\":\"freeadmin_client\",\"client_secret\":\"freeadmin_secret_123456\",\"username\":\"admin\",\"password\":\"123456\"}"
```

返回：

```json
{
  "code": 0,
  "msg": "令牌签发成功",
  "data": {
    "access_token": "64位随机令牌",
    "refresh_token": "64位刷新令牌",
    "expires_in": 7200,
    "token_type": "Bearer"
  }
}
```

两种登录方式：

| 方式 | 参数 | 能力 |
| --- | --- | --- |
| 仅客户端凭证 | 只传 `client_id` + `client_secret` | 只能调用不依赖管理员身份的接口 |
| 绑定管理员 | 额外传 `username` + `password` | 可使用 `needAdminId()` / `needNode()` 的 RBAC 业务接口 |

> 即使不绑定管理员，令牌依然代表「某个合法客户端」，适合只读的公共数据接口。

### 2.4 第三步：携带 Token 调用接口

以 `GET /api/v1/user/info` 为例。它不在白名单中，开启加密后**必须签名**（GET 无请求体，所以不需要加密报文体）：

先生成签名（把 `SIGN_SECRET` 换成 `.env` 中的真实值）：

```php
<?php
$secret = '复制 .env 中的 SECURITY.SIGN_SECRET';
$method = 'GET';
$path   = '/api/v1/user/info';        // 不含域名、不含 query
$ts     = time();
$nonce  = bin2hex(random_bytes(16));  // 至少 8 位，10 分钟内不可重复
$sign   = hash_hmac('sha256', "{$method}\n{$path}\n{$ts}\n{$nonce}\n", $secret);

echo "X-Timestamp: {$ts}\n";
echo "X-Nonce: {$nonce}\n";
echo "X-Sign: {$sign}\n";
```

再发起请求：

```bash
curl.exe "http://127.0.0.1:8000/api/v1/user/info" ^
  -H "Authorization: Bearer 上一步的access_token" ^
  -H "X-Client-Id: freeadmin_client" ^
  -H "X-Timestamp: 时间戳" ^
  -H "X-Nonce: 随机串" ^
  -H "X-Sign: 签名"
```

返回 `data` 即当前令牌绑定的管理员信息（含角色、权限节点、界面偏好）。

> 觉得手写签名麻烦？打开浏览器访问 `http://127.0.0.1:8000/api/v1/doc/index`，在在线文档里点「调试」即可自动算签名、自动加密，详见[第八章](#八在线接口文档与调试)。

### 2.5 第四步：令牌刷新与注销

```bash
# 刷新（白名单接口，免 Token 免签名）
curl.exe -X POST "http://127.0.0.1:8000/api/v1/auth/refresh" ^
  -H "Content-Type: application/json" ^
  -d "{\"client_id\":\"freeadmin_client\",\"client_secret\":\"freeadmin_secret_123456\",\"refresh_token\":\"登录时的refresh_token\"}"
```

注销：`POST /api/v1/auth/logout`，携带 `Authorization: Bearer {token}` 并完成签名即可使令牌立即失效（`status = 0`）。

---

## 三、内置接口清单

### 3.1 管理端接口（令牌存 `fa_api_token`）

| 方法 | 路径 | 免 Token | 免签名/加密 | RBAC 节点 | 说明 |
| --- | --- | --- | --- | --- | --- |
| POST | `/api/v1/auth/check` | 是 | 是 | - | 客户端凭证自检 |
| POST | `/api/v1/auth/login` | 是 | 是 | - | 获取访问令牌 |
| POST | `/api/v1/auth/refresh` | 是 | 是 | - | 刷新访问令牌 |
| POST | `/api/v1/auth/logout` | 否 | 否 | - | 注销访问令牌 |
| GET | `/api/v1/user/info` | 否 | 否 | - | 当前管理员信息 |
| GET | `/api/v1/user/list` | 否 | 否 | `api/user/list` | 管理员列表（分页） |
| GET | `/api/v1/doc/index` | 是 | 是 | - | 在线接口文档页面 |
| GET | `/api/v1/doc/data` | 是 | 是 | - | 接口元数据 JSON |
| POST | `/api/v1/doc/debug` | 是 | 是 | - | 接口在线调试（仅本机 + 调试模式） |

内置接口定义在 `app/api/support/ApiRoutes::builtin()`，新增接口不需要改这里（见第五章自动发现）。

### 3.2 客户端会员接口（令牌存 `fa_user_token`）

> 面向 C 端用户（公众号 H5 / 小程序 / APP）；除在线文档外全部要求签名与加密（不在白名单内），
> 登录成功返回会员 Token，后续请求携带 `Authorization: Bearer {token}`，由 `ApiAuth` 中间件与管理端令牌自动区分。

| 方法 | 路径 | 需要会员 Token | 说明 |
| --- | --- | --- | --- |
| POST | `/api/v1/clientauth/login` | 否 | 账号密码登录（用户名或手机号 + 密码） |
| POST | `/api/v1/clientauth/register` | 否 | 账号注册（用户名/密码，可选手机、昵称、邮箱） |
| POST | `/api/v1/clientauth/sms_code` | 否 | 发送短信验证码（60 秒间隔，5 分钟有效） |
| POST | `/api/v1/clientauth/sms_login` | 否 | 短信验证码登录（手机号未注册时自动建号） |
| GET/POST | `/api/v1/clientauth/wechat_url` | 否 | 生成公众号网页授权地址（`redirect_uri` 必填） |
| POST | `/api/v1/clientauth/wechat_login` | 否 | 公众号授权登录（回调 code 换 Token） |
| POST | `/api/v1/clientauth/mini_login` | 否 | 小程序登录（`wx.login` 的 code，可选 `phone_code`） |
| POST | `/api/v1/clientauth/refresh` | 否 | 刷新会员令牌（`refresh_token`） |
| POST | `/api/v1/clientauth/logout` | 是 | 退出登录（当前令牌立即失效） |
| GET/POST | `/api/v1/clientuser/info` | 是 | 当前用户信息与社交绑定列表 |
| POST | `/api/v1/clientuser/update` | 是 | 修改昵称/头像/邮箱/性别 |
| POST | `/api/v1/clientuser/bind_mobile` | 是 | 短信验证码绑定手机号 |
| GET/POST | `/api/v1/wechatserver/serve` | 否 | 公众号服务器回调（验签 + 解密，需穿透签名/加密白名单） |

**公众号授权流程**（两步）：

```
① GET/POST clientauth/wechat_url {redirect_uri, account_id?}
   → 返回 {url, account}，前端跳转 url
② 用户在微信内确认授权 → 回调 redirect_uri?code=CODE&state=...
③ POST clientauth/wechat_login {code, account_id?}
   → 返回 {token, user, is_new}，token.platform = mp
```

**小程序登录流程**：小程序端 `wx.login()` 取 `code` → `clientauth/mini_login`；
若同时拿到 `getPhoneNumber` 的 `code`，作为 `phone_code` 传入即可自动绑定手机号。

**多登录方式账号合并规则**（依次匹配，命中即绑定）：

1. `account_id + openid` 已有社交绑定 → 直接登录；
2. `unionid` 相同（同主体多应用）→ 合并到已有会员；
3. 手机号已注册 → 合并到已有会员；
4. 均未命中 → 新建会员（自动生成 `wx_` / `m_` 开头的唯一用户名）。

> 会员令牌同样支持自动续期（响应头 `X-Renew-Token`）；后台禁用会员、重置密码或强制下线后，旧令牌立即失效。

---

## 四、安全机制详解

FreeAdmin 的接口安全是「四层防线」，全部可在配置中开关与调参：

| 层 | 机制 | 防什么 | 默认状态 |
| --- | --- | --- | --- |
| 1 | 客户端凭证 `client_id + client_secret` | 未授权系统调用 | 开启 |
| 2 | Token（Bearer） | 未登录用户、令牌过期/注销 | 开启（可配 IP 绑定） |
| 3 | AES-256-CBC 报文加密 | 报文被窃听、被明文抓包 | 开启 |
| 4 | HMAC-SHA256 签名 + 时间戳 + nonce | 报文被篡改、重放攻击 | 开启 |
| + | 限流 / 日志 / 敏感词 | 刷接口、审计追溯 | 开启 |

### 4.1 第一层：客户端凭证

```php
// ApiService::checkClient() 的取数逻辑
// 1) config/freeadmin.php → freeadmin.api.clients
// 2) 数据库 fa_config → api_clients（JSON，优先级更高，可在后台维护）
```

- 客户端凭证明文传输只发生在 `auth/login` 等白名单接口，生产环境必须 HTTPS；
- `client_secret` 只用于换取 Token，**不参与签名计算**（签名用全局 `SIGN_SECRET`）；
- 新增客户端：后台「系统管理 → 系统配置 → 接口设置 → api_clients」，按 JSON 数组追加：

```json
[
  { "client_id": "mini_program", "client_secret": "请改成强随机值", "remark": "微信小程序" },
  { "client_id": "erp", "client_secret": "请改成强随机值", "remark": "ERP 对接" }
]
```

### 4.2 第二层：Token

| 项目 | 默认值 | 配置位置 |
| --- | --- | --- |
| access_token 有效期 | 7200 秒（2 小时） | `freeadmin.api.token_expire` |
| refresh_token 有效期 | 604800 秒（7 天） | `freeadmin.api.refresh_expire` |
| 是否绑定 IP | 否 | `freeadmin.api.bind_ip` |
| 存储表 | `fa_api_token` | - |

特性：

1. **令牌是 64 位随机字符串**，不是 JWT，服务端可随时注销、可查库审计；
2. **自动续期**：剩余有效期不足 1/10 时，响应头会带 `X-Renew-Token`，客户端检测到后替换本地令牌即可，无需主动刷新；
3. **管理员状态联动**：令牌绑定的管理员被禁用后，令牌立即失效（401）；
4. **注销即失效**：`auth/logout` 将令牌 `status` 置 0，重放旧令牌无效；
5. **兼容取参**：部分客户端无法设置请求头时，可用 `access_token` 参数传递。

推荐的客户端令牌策略：

```
登录 → 保存 access_token + refresh_token
每次请求 → 带 Bearer
收到 401（未过期场景）→ 用 refresh_token 换新令牌并重试 1 次
收到 401（refresh 也失效）→ 重新登录
检测到响应头 X-Renew-Token → 静默替换本地 access_token
```

### 4.3 第三层：报文加密（AES-256-CBC）

**算法细节**（`Encrypt` / `Aes` 实现）：

| 项目 | 值 |
| --- | --- |
| 算法 | AES-256-CBC（PKCS7 填充，OpenSSL 默认） |
| 密钥 | `.env` → `SECURITY.AES_KEY`；长度不等于 32 字节时用 `sha256` 派生前 32 字节 |
| IV | 每次加密随机 16 字节 |
| 密文格式 | `base64(IV(16字节) + cipher_text)` |
| 字符集 | UTF-8，数组自动 `JSON_UNESCAPED_UNICODE` |

**请求加密**：`Content-Type: application/json`，报文体为

```json
{ "encrypt": "base64(iv+cipher)" }
```

加密前的明文 JSON 就是接口参数：

```json
{ "client_id": "mini_program", "keyword": "公告", "page": 1, "limit": 20 }
```

服务端解密后会用明文重新接管请求参数，控制器里 `$this->request->param()` 拿到的始终是明文。

**响应加密**：请求头带 `X-Encrypt: 1` 且接口不在白名单时，响应变为

```json
{ "code": 0, "msg": "操作成功", "encrypt": "base64(iv+cipher)" }
```

解密 `encrypt` 后得到的就是原 `data` 内容（数组）。

**白名单接口不加密**（登录、刷新、文档），保证登录链路可以直连调试。

> 注意：开启加密后，非白名单接口**必须先发送密文报文体**（本机调试 IP 例外，见 4.7）；加密只负责机密性，完整性由签名负责，两者缺一不可。

### 4.4 第四层：签名与防重放（HMAC-SHA256）

**请求头**：

| 头 | 说明 |
| --- | --- |
| `X-Client-Id` | 客户端标识，必须是已注册客户端 |
| `X-Timestamp` | 秒级时间戳，与服务器偏差不得超过 `sign_expire`（默认 300 秒） |
| `X-Nonce` | 随机串，长度 ≥ 8，窗口期内不可重复（默认 600 秒） |
| `X-Sign` | 64 位小写十六进制签名 |

**待签串**（顺序固定，LF 换行）：

```
METHOD
PATH
TIMESTAMP
NONCE
BODY_MD5
```

- `METHOD`：大写 HTTP 方法；
- `PATH`：**对外完整路径**，不含域名与 query，如 `/api/v1/notice/save`；
- `TIMESTAMP`：与请求头一致的秒级时间戳；
- `NONCE`：与请求头一致的随机串；
- `BODY_MD5`：**客户端实际发送的原始请求体**的 MD5（十六进制小写）；GET 或空请求体传空字符串（不是 MD5 空串）。

**签名密钥**：`.env` → `SECURITY.SIGN_SECRET`（不是 client_secret）。

**计算示例**（PHP）：

```php
$method = 'POST';
$path   = '/api/v1/notice/save';
$ts     = time();
$nonce  = bin2hex(random_bytes(16));
$body   = json_encode(['title' => '公告', 'content' => '正文'], JSON_UNESCAPED_UNICODE);
// 若启用加密，$body 必须是加密后的 {"encrypt":"..."} 原文，与实际发送完全一致

$sign = hash_hmac('sha256', implode("\n", [
    $method,
    $path,
    $ts,
    $nonce,
    $body === '' ? '' : md5($body),
]), $signSecret);
```

服务端校验顺序：时间戳窗口 → nonce 去重 → 签名比对（`hash_equals` 防时序攻击）。

**常见失败原因**：

1. 路径带了域名或 query；
2. 先压缩/美化 JSON 再签名，但发送的 body 与签名用的 body 不一致；
3. 加密模式下用「明文 body」算签名（必须用密文 body）；
4. GET 请求把 `md5('')` 当作 BODY_MD5（应为空串）；
5. 时间戳用了毫秒（必须是秒）；
6. nonce 复用了上一次请求的随机串。

### 4.5 限流

由 `RateLimit` 中间件实现固定窗口计数，配置在**系统配置**（`fa_config`）中：

| 配置键 | 默认值 | 说明 |
| --- | --- | --- |
| `api_rate_limit` | 1 | 总开关 |
| `api_rate_max` | 120 | 窗口内最大请求数 |
| `api_rate_window` | 60 | 窗口秒数 |

- 计数维度：`IP + 接口节点 + 请求方法`；
- 超限返回 HTTP 429，并在响应头下发 `X-RateLimit-Limit` / `X-RateLimit-Remaining` / `Retry-After`；
- 正常响应也会带 `X-RateLimit-Limit` / `X-RateLimit-Remaining` / `X-RateLimit-Window`，便于客户端自适应；
- 缓存异常时自动放行，限流组件不会拖垮接口。

### 4.6 接口日志

| 项目 | 说明 |
| --- | --- |
| 存储表 | `fa_api_log` |
| 记录内容 | 客户端、接口、方法、参数（截断 8000 字符）、IP、业务码、耗时、是否密文 |
| 敏感字段 | `password`、`token`、`client_secret`、`sign` 等脱敏后再落库 |
| 开关 | `freeadmin.api.log_enable`（默认开） |
| 后台查看 | 系统管理 → 接口日志 |

### 4.7 三层白名单

`config/freeadmin.php` 中 `freeadmin.api` 的白名单：

| 白名单 | 默认值 | 作用 |
| --- | --- | --- |
| `crypt_whitelist` | `auth/login`、`auth/refresh`、`auth/check`、`doc/*` | 免加密、免签名 |
| `auth_whitelist` | 同上 | 免 Token |
| `ip_whitelist` | `127.0.0.1,::1` | 允许明文调试的来源 IP（配合 `debug_plain`） |

调试相关开关：

```ini
# .env
[API]
DEBUG = true          # 允许在线调试与明文调试
DEBUG_PLAIN = true    # 允许白名单 IP 发送明文报文
IP_WHITELIST = 127.0.0.1,::1
ALLOW_ORIGIN = *      # 跨域来源，生产请收敛为具体域名
```

> 生产环境必须：`APP_DEBUG=false`、`API.DEBUG=false`、`API.DEBUG_PLAIN=false`、清空或严格限制 `IP_WHITELIST`。

---

## 五、开发自己的接口

### 5.1 四步流程

```mermaid
flowchart LR
    A[新建控制器<br/>app/api/controller] --> B[方法加 #[ApiDoc] + #[AuthNode]]
    B --> C[扫描节点<br/>php think freeadmin:node]
    C --> D[角色授权<br/>后台→权限管理→角色→节点]
    D --> E[在线文档验证<br/>/api/v1/doc/index]
```

### 5.2 完整示例：公告接口

**第一步：控制器** `app/api/controller/Notice.php`

```php
<?php
declare(strict_types=1);

namespace app\api\controller;

use app\api\validate\NoticeValidate;
use app\common\attribute\ApiDoc;
use app\common\attribute\AuthNode;
use app\common\base\BaseApiController;
use app\common\model\Notice;
use think\db\BaseQuery;
use think\Response;

/**
 * 公告接口
 * 访问路径：/api/v1/notice/{action}
 */
class Notice extends BaseApiController
{
    /**
     * 公告列表
     */
    #[ApiDoc(
        title: '公告列表',
        group: '公告',
        method: 'GET',
        param: 'page:int:否:页码，默认1|limit:int:否:每页条数，默认20，最大100|keyword:string:否:标题关键词',
        return: '{"list":[],"count":0,"page":1,"limit":20}'
    )]
    #[AuthNode(title: '公告列表', module: '公告', app: 'api')]
    public function list(): Response
    {
        [$page, $limit] = $this->pageParam();
        $params = $this->only(['keyword']);

        $count = $this->buildQuery($params)->count();
        $rows  = $this->buildQuery($params)
            ->order('id desc')
            ->page($page, $limit)
            ->select()
            ->toArray();

        return $this->apiTable($rows, (int) $count);
    }

    /**
     * 公告详情
     */
    #[ApiDoc(title: '公告详情', group: '公告', method: 'GET', param: 'id:int:是:公告ID', return: '单条公告')]
    #[AuthNode(title: '公告详情', module: '公告', app: 'api')]
    public function detail(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = Notice::find($id);
        if ($row === null) {
            return $this->apiError('公告不存在', 404);
        }
        return $this->apiSuccess($row->toArray());
    }

    /**
     * 发布公告（需要绑定管理员的令牌 + RBAC 节点）
     */
    #[ApiDoc(
        title: '发布公告',
        group: '公告',
        param: 'title:string:是:标题|content:string:是:正文',
        return: '{"id":1}'
    )]
    #[AuthNode(title: '发布公告', module: '公告', app: 'api')]
    public function save(): Response
    {
        $this->needAdminId();                 // 令牌必须绑定管理员，否则 401
        $this->needNode('api/notice/save');   // 该管理员必须有此节点权限，否则 403

        $data = $this->only(['title', 'content']);
        $this->validate(NoticeValidate::class, $data, 'add');

        $notice = Notice::create([
            'title'       => $data['title'],
            'content'     => $data['content'],
            'status'      => 1,
            'create_time' => time(),
        ]);

        return $this->apiSuccess(['id' => (int) $notice->id], '发布成功');
    }

    /**
     * 查询构造（count 与取数据各用一次，避免 Query 条件被消费）
     */
    protected function buildQuery(array $params): BaseQuery
    {
        $query = Notice::where('status', 1);
        $keyword = trim((string) ($params['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->whereLike('title', '%' . $keyword . '%');
        }
        return $query;
    }
}
```

**第二步：验证器** `app/api/validate/NoticeValidate.php`

```php
<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

class NoticeValidate extends Validate
{
    protected $rule = [
        'title'   => 'require|max:100',
        'content' => 'require',
    ];

    protected $message = [
        'title.require'   => '标题不能为空',
        'title.max'       => '标题最多 100 个字符',
        'content.require' => '正文不能为空',
    ];

    protected $scene = [
        'add'  => ['title', 'content'],
        'edit' => ['title', 'content'],
    ];
}
```

**第三步：扫描节点**

```bash
php think freeadmin:node
```

> CRUD 生成器 `--api=1` 会自动扫描 api 节点；手写控制器需要手动执行一次。节点 `sign` 规则：`api/{controller}/{action}` 全小写。

**第四步：后台授权**

后台 → 权限管理 → 角色 → 编辑 → 节点树 → 勾选「接口服务 / 公告 / 公告列表、公告详情、发布公告」→ 保存。

> 超级管理员（`is_super = 1`）默认拥有全部节点，无需勾选。
> 绑定管理员的 Token，未授权节点会返回 403，这是接口级 RBAC 的核心价值；
> 未绑定管理员的纯客户端令牌不做 RBAC 校验（只受客户端凭证约束），因此写接口建议先调用 `needAdminId()`。

**第五步：验证**

打开在线文档 `http://127.0.0.1:8000/api/v1/doc/index`，新接口会自动出现在「公告」分组中，直接调试即可。

### 5.3 `#[ApiDoc]` 注解参数

| 参数 | 类型 | 默认 | 说明 |
| --- | --- | --- | --- |
| `title` | string | 方法名 | 接口标题，同时作为路由描述与文档标题 |
| `group` | string | `默认` | 文档分组，同名分组自动聚合 |
| `param` | string | 空 | 参数说明，格式 `字段:类型:必填:说明|字段:...` |
| `return` | string | 空 | 返回示例（字符串，可写 JSON 片段） |
| `needToken` | bool | `true` | 文档展示用；实际鉴权由白名单控制 |
| `needEncrypt` | bool | `true` | 文档展示用；实际加密由白名单控制 |
| `method` | string | 空 | 留空时：`list/detail/index/info/data/option` 默认 `GET,POST`，其余 `POST` |

`param` 参数说明示例：

```
page:int:否:页码，默认1|limit:int:否:每页条数|keyword:string:否:关键词|ids:string:是:逗号分隔的主键
```

### 5.4 路由如何自动注册

1. `app/api/route/app.php` 遍历 `ApiRoutes::all()` 注册路由；
2. `ApiRoutes::all()` = 内置接口 + `discovered()`；
3. `discovered()` 按版本扫描控制器目录（默认版本为 `app/api/controller/`，`v2` 为 `app/api/controller/v2/`，以此类推）：
   - 必须是 `BaseApiController` 子类、非抽象类；
   - 只认**本类声明**的 public 方法，且方法上有 `#[ApiDoc]`；
   - 路由名：默认版本 `notice/list`，v2 为 `v2/notice/list`；
   - 控制器段统一转蛇形小写：`Notice` → `notice`、`AuditDemo` → `audit_demo`；权限节点 sign 再统一去下划线：`api/auditdemo/list`、`api/v2/auditdemo/list`；
4. 扫描结果缓存 86400 秒（键 `fa_api_routes_discovered_v2`），改完控制器执行：

```bash
php think clear
```

> 不需要改 `route/app.php`，也不需要手工登记接口清单。新增版本只需在 `config/freeadmin.php` 的 `api.versions` 登记版本与路由前缀。

### 5.5 `BaseApiController` 常用方法

| 方法 | 说明 |
| --- | --- |
| `apiSuccess($data, $msg)` | 成功返回 `{code:0,msg,data}` |
| `apiError($msg, $code)` | 失败返回（默认 code=1） |
| `apiTable($list, $count)` | 分页列表返回，`data` 内含 `list/count/page/limit` |
| `respond($data, $code, $msg)` | 自定义响应 |
| `pageParam()` | 读取并规范化 `page` / `limit`（limit 上限 100） |
| `only(array $fields)` | 只取白名单参数（过滤多余字段） |
| `validate($class, $data, $scene)` | 执行验证器，失败抛 422 |
| `needAdminId()` | 取令牌绑定的管理员 ID，未绑定抛 401 |
| `needNode($sign)` | 校验绑定管理员的 RBAC 节点，无权限抛 403；未绑定管理员的纯客户端令牌直接放行 |
| `transaction(callable $fn)` | 数据库事务包装 |
| `clientId()` | 当前令牌的客户端标识 |
| `request` | ThinkPHP 请求对象（`$this->request->param()`） |

### 5.6 参数与输出安全约定

| 约定 | 做法 |
| --- | --- |
| 入参白名单 | 永远用 `$this->only([...])`，不要直接 `$request->param()` 全量入库 |
| 输出白名单 | 列表/详情只返回需要的字段，敏感字段（密码、密钥）绝不下发 |
| 排序白名单 | `field` / `order` 参数必须对照白名单校验，禁止拼接 SQL |
| 批量删除上限 | 主键数组最多 100 条 |
| 分页上限 | `limit` 最大 100，防止拖库 |
| 写操作鉴权 | 涉及数据的写接口使用 `needAdminId()` + `needNode()` |
| 事务 | 多表写入用 `$this->transaction()` 包裹 |

---

## 六、CRUD 生成器产出的 API

### 6.1 一条命令生成

```bash
# 生成后台 CRUD + 默认版本（v1）接口
php think freeadmin:build --table=fa_notice --controller=Notice --title=公告 --api=1

# 指定版本：v2 已登记时，接口落到 app/api/controller/v2 与 app/api/validate/v2
php think freeadmin:build --table=fa_notice --controller=Notice --title=公告 --api=1 --api-version=v2

# 只生成接口（后台「接口服务 → 接口管理」的等价命令）：不产出后台控制器/视图/JS
php think freeadmin:build --table=fa_notice --controller=Notice --api-only=1 --api-version=v2
```

生成/追加文件：

| 文件 | 说明 |
| --- | --- |
| `app/api/controller/Notice.php` | 默认版本接口控制器（list/detail/save/update/remove） |
| `app/api/validate/NoticeValidate.php` | 默认版本接口验证器 |
| `app/api/controller/v2/Notice.php` | v2 接口控制器（`--api-version=v2` 时生成） |
| `app/api/validate/v2/NoticeValidate.php` | v2 接口验证器 |
| `app/admin/...` | 后台控制器、模型、视图等（与 `--api` 无关，照常生成） |

生成时会自动执行节点扫描（含 `api` 应用），无需再手动 `freeadmin:node`。后台「代码生成」页面开启「API 接口」后会显示版本下拉，可选版本来自 `config/freeadmin.php` 的 `api.versions`。

后台「接口服务 → 接口管理」是接口生成专用入口，与「代码生成」共用同一份字段与多表联查配置（`runtime/build/{应用}/{控制器}.json`），但只产出指定版本的 API 控制器与验证器：模型已存在时只复用不覆盖，缺少时按需补生成。

### 6.2 生成接口一览

下表为默认版本（v1）；指定 `--api-version=v2` 时把 `/api/v1` 换成 `/api/v2`，方法签名与参数完全一致。

| 方法 | 路径 | 动作 | 说明 |
| --- | --- | --- | --- |
| GET/POST | `/api/v1/notice/list` | `list` | 分页列表，支持筛选/排序 |
| GET/POST | `/api/v1/notice/detail` | `detail` | 单条详情 |
| POST | `/api/v1/notice/save` | `save` | 新增 |
| POST | `/api/v1/notice/update` | `update` | 修改 |
| POST | `/api/v1/notice/remove` | `remove` | 删除（支持 `id` 或 `ids`，软删除表进回收站） |

生成代码的安全设计（可放心直接用）：

- `FILTER_FIELDS` / `FORM_FIELDS` / `SORT_FIELDS` / `VISIBLE_FIELDS` 四组白名单，防越权字段；
- 列表查询统一走模型的 `scopeSearch()`，与后台筛选逻辑一致；
- 删除复用模型软删除，自动进入回收站（可恢复）；
- 每个方法都带 `#[ApiDoc]` + `#[AuthNode(app: 'api')]`，自动进文档与权限树；
- 每个方法开头 `$this->needNode()`，令牌绑定管理员时真正参与 RBAC（纯客户端令牌放行）；
- 接口验证器与后台一致启用 `unique` 规则，重复提交返回「XX已存在，请更换」而非数据库异常。

### 6.3 生成后还要做什么

1. 后台 → 角色 → 勾选「接口服务」下新生成的节点（v1 节点为 `api/notice/*`，v2 为 `api/v2/notice/*`）；
2. 打开在线文档确认接口出现（顶部可切换版本）；
3. 用第七章的客户端类联调即可。

> 通过「接口管理」生成的接口同样会自动注册节点并出现在在线文档中，无需额外操作。

> 生成器产出的接口默认「需 Token + 需签名」，不满足条件的请求会被中间件直接拦下，无需额外写安全代码。

### 6.4 多版本接口（v2 / v3 …）

#### 6.4.1 版本约定

| 概念 | 规则 |
| --- | --- |
| 版本登记 | `config/freeadmin.php` → `api.versions`（版本 => 路由前缀） |
| 默认版本 | `api.prefix` 的最后一段（默认 `v1`）；控制器固定位于 `app/api/controller/` 顶层，内置接口（登录/文档等）只挂在该版本 |
| 非默认版本 | 控制器位于 `app/api/controller/{version}/`，验证器位于 `app/api/validate/{version}/`，命名空间带版本段 |
| 路由 name | v1：`notice/list`；v2：`v2/notice/list` |
| 访问地址 | v1：`/api/v1/notice/list`；v2：`/api/v2/notice/list`（前缀取自 `api.versions`） |
| 权限节点 sign | v1：`api/notice/list`；v2：`api/v2/notice/list`（控制器段去下划线，与扫描口径一致） |

```php
// config/freeadmin.php
'api' => [
    'prefix'   => '/api/v1',
    'versions' => [
        'v1' => '/api/v1',
        'v2' => '/api/v2',
    ],
],
```

#### 6.4.2 新增版本与生成

1. 在 `api.versions` 登记，如 `'v3' => '/api/v3'`；
2. 后台「接口服务 → 接口管理」或「代码生成」开启「API 接口」后选择版本，或 CLI 传 `--api-version=v3`；
3. 生成器自动创建 `controller/v3`、`validate/v3` 目录，写入带版本命名空间的代码；
4. 重新打开在线文档即可看到 v3 分组（路由缓存已随生成自动清除）。

> 不需要新建路由文件，也不需要动 `route/app.php`；版本目录由 `ApiRoutes` 自动扫描。

#### 6.4.3 访问不同版本

同一条数据、同一套 Token 与客户端凭证，只需换地址：

```bash
# v1
curl.exe "http://127.0.0.1:8000/api/v1/notice/list" -H "Authorization: Bearer {token}"

# v2
curl.exe "http://127.0.0.1:8000/api/v2/notice/list" -H "Authorization: Bearer {token}"
```

签名注意事项（与单版本完全一致，只是路径变了）：

- 待签串中的 PATH 是**实际请求路径**（含 `/api/v2`），不含 query，如 `/api/v2/notice/list`；
- GET 的 BODY_MD5 为空字符串；POST 对原始 JSON 报文做 md5；
- 时间戳、nonce 规则不变；v1 与 v2 互不影响。

#### 6.4.4 文档、调试与白名单

- 在线文档顶部有版本标签，条目卡片带 `version`；`GET /api/v1/doc/data?version=v2` 可按版本过滤，`meta.versions` 返回全部已登记版本；
- 在线调试直接选择 v2 的条目即可（内部按 `v2/notice/list` 转发到 `app\api\controller\v2\Notice`）；
- 如某个 v2 接口需要免签/免登录，白名单写法为 `v2/notice/list`（多级目录控制器统一用斜杠分隔）。

### 6.5 多表联查接口

接口生成前可勾选「启用多表联查」（代码生成与接口管理两个入口都支持，最多 5 张联查表），生成的接口自动带上联查输出与搜索：

- 主表别名 `t`，联查表别名 `j1`~`j5`，输出字段命名为 `{别名}_{字段}`（如 `j1_title`），只读输出；
- 联查字段自动进入 `VISIBLE_FIELDS`、`SORT_FIELDS` 与列表/详情返回，关键字搜索包含联查文本字段；
- `LEFT JOIN` 允许主表记录无关联数据；`INNER JOIN` 仅返回存在关联的数据；联查表本身是软删除表时自动追加 `delete_time IS NULL`；
- 生成代码显式 `removeOption('soft_delete')` 后按主表别名过滤 `t.delete_time`，避免联查后误删主表条件；
- 新增/修改接口仍只写主表字段，联查字段不会进入 `FORM_FIELDS` 与验证器。

```bash
# 联查分类表：输出分类名称与排序，名称支持 like 搜索
php think freeadmin:build --table=fa_goods --controller=Goods --api-only=1 --api-version=v2 \
  --joins='{"tables":[{"table":"fa_cate","type":"left","main_field":"cate_id","join_field":"id","fields":[{"name":"title","search":"like"},{"name":"sort"}]}]}'
```

> 联查配置与字段配置保存在同一个 `runtime/build/{应用}/{控制器}.json`，两个生成入口自动回填；后台页面操作无需手写 JSON。

---

## 七、客户端对接完整示例

### 7.1 对接时序

```mermaid
sequenceDiagram
    participant App as 客户端
    participant API as FreeAdmin API

    App->>API: POST /auth/check（自检）
    API-->>App: client_id / token_expire / encrypt_enable
    App->>API: POST /auth/login（client + 账号）
    API-->>App: access_token / refresh_token
    loop 每次业务请求
        App->>App: 组装参数 → AES 加密 → 计算签名
        App->>API: 密文请求 + Bearer + X-Sign + X-Encrypt:1
        API-->>App: {code,msg,encrypt}
        App->>App: 解密 encrypt 得到 data
    end
    App->>API: POST /auth/refresh（令牌过期）
    API-->>App: 新令牌
```

### 7.2 PHP 客户端完整类（可直接复制）

```php
<?php
declare(strict_types=1);

/**
 * FreeAdmin API 客户端
 * 覆盖：登录、刷新、加密报文、签名、响应解密、Token 自动携带
 */
class FreeAdminApiClient
{
    private string $baseUrl;
    private string $clientId;
    private string $clientSecret;
    private string $signSecret;
    private string $aesKey;
    private string $token = '';
    private string $refreshToken = '';

    public function __construct(
        string $baseUrl,
        string $clientId,
        string $clientSecret,
        string $signSecret,
        string $aesKey
    ) {
        $this->baseUrl      = rtrim($baseUrl, '/');
        $this->clientId     = $clientId;
        $this->clientSecret = $clientSecret;
        $this->signSecret   = $signSecret;
        $this->aesKey       = $aesKey;
    }

    /** 登录（username/password 可空：仅客户端凭证） */
    public function login(string $username = '', string $password = ''): array
    {
        $params = [
            'client_id'     => $this->clientId,
            'client_secret' => $this->clientSecret,
        ];
        if ($username !== '') {
            $params['username'] = $username;
            $params['password'] = $password;
        }

        $data = $this->request('POST', '/api/v1/auth/login', $params, false, false);
        $this->token        = (string) ($data['access_token'] ?? '');
        $this->refreshToken = (string) ($data['refresh_token'] ?? '');
        return $data;
    }

    /** 刷新令牌 */
    public function refresh(): array
    {
        $data = $this->request('POST', '/api/v1/auth/refresh', [
            'client_id'     => $this->clientId,
            'client_secret' => $this->clientSecret,
            'refresh_token' => $this->refreshToken,
        ], false, false);

        $this->token        = (string) ($data['access_token'] ?? '');
        $this->refreshToken = (string) ($data['refresh_token'] ?? '');
        return $data;
    }

    /** 业务请求：默认加密 + 签名 + 携带 Token */
    public function request(
        string $method,
        string $path,
        array $params = [],
        bool $needToken = true,
        bool $encrypt = true
    ): array {
        $method = strtoupper($method);
        $url    = $this->baseUrl . $path;
        $body   = '';

        if ($method === 'GET') {
            if ($params !== []) {
                $url .= '?' . http_build_query($params);
            }
        } else {
            $json = json_encode($params, JSON_UNESCAPED_UNICODE);
            $body = $encrypt
                ? json_encode(['encrypt' => $this->aesEncrypt($json)], JSON_UNESCAPED_UNICODE)
                : $json;
        }

        // 签名：METHOD\nPATH\nTS\nNONCE\nBODY_MD5
        $ts    = time();
        $nonce = bin2hex(random_bytes(16));
        $sign  = hash_hmac('sha256', implode("\n", [
            $method,
            $path,
            $ts,
            $nonce,
            $body === '' ? '' : md5($body),
        ]), $this->signSecret);

        $headers = [
            'Content-Type: application/json',
            'X-Client-Id: ' . $this->clientId,
            'X-Timestamp: ' . $ts,
            'X-Nonce: ' . $nonce,
            'X-Sign: ' . $sign,
            'X-Encrypt: 1',
        ];
        if ($needToken && $this->token !== '') {
            $headers[] = 'Authorization: Bearer ' . $this->token;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 10,
        ]);
        if ($body !== '') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw  = (string) curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $result = json_decode($raw, true);
        if (!is_array($result)) {
            throw new RuntimeException('接口返回非 JSON（HTTP ' . $http . '）：' . $raw);
        }
        if (isset($result['encrypt'])) {
            $result['data'] = $this->aesDecryptToArray((string) $result['encrypt']);
        }
        if ((int) ($result['code'] ?? -1) !== 0) {
            throw new RuntimeException('接口错误：' . ($result['msg'] ?? '未知错误'));
        }
        return (array) ($result['data'] ?? []);
    }

    /** AES-256-CBC 加密：base64(iv + cipher) */
    private function aesEncrypt(string $plain): string
    {
        $key    = $this->normalizeKey($this->aesKey);
        $iv     = random_bytes(16);
        $cipher = openssl_encrypt($plain, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        return base64_encode($iv . $cipher);
    }

    /** 解密为数组 */
    private function aesDecryptToArray(string $text): array
    {
        $raw = base64_decode($text, true);
        if ($raw === false || strlen($raw) < 17) {
            return [];
        }
        $plain = openssl_decrypt(
            substr($raw, 16),
            'AES-256-CBC',
            $this->normalizeKey($this->aesKey),
            OPENSSL_RAW_DATA,
            substr($raw, 0, 16)
        );
        $arr = json_decode((string) $plain, true);
        return is_array($arr) ? $arr : ['data' => $plain];
    }

    /** 密钥长度不为 32 时用 sha256 派生，与服务端保持一致 */
    private function normalizeKey(string $key): string
    {
        return strlen($key) === 32 ? $key : substr(hash('sha256', $key), 0, 32);
    }
}
```

使用：

```php
$client = new FreeAdminApiClient(
    'http://127.0.0.1:8000',
    'freeadmin_client',
    'freeadmin_secret_123456',
    getenv('FA_SIGN_SECRET'),   // .env → SECURITY.SIGN_SECRET
    getenv('FA_AES_KEY')        // .env → SECURITY.AES_KEY
);

$client->login('admin', '123456');

// GET 列表
$page = $client->request('GET', '/api/v1/user/list', ['page' => 1, 'limit' => 20]);

// POST 加密报文
$notice = $client->request('POST', '/api/v1/notice/save', [
    'title'   => '系统升级公告',
    'content' => '今晚 22:00 系统升级，请提前保存数据。',
]);
```

### 7.3 Node.js 加密示例

```javascript
const crypto = require('crypto');

function normalizeKey(key) {
  return key.length === 32
    ? Buffer.from(key, 'utf8')
    : Buffer.from(crypto.createHash('sha256').update(key, 'utf8').digest('hex').slice(0, 32), 'utf8');
}

function aesEncrypt(plain, key) {
  const k = normalizeKey(key);
  const iv = crypto.randomBytes(16);
  const cipher = crypto.createCipheriv('aes-256-cbc', k, iv);
  const encrypted = Buffer.concat([cipher.update(plain, 'utf8'), cipher.final()]);
  return Buffer.concat([iv, encrypted]).toString('base64');
}

function aesDecrypt(text, key) {
  const raw = Buffer.from(text, 'base64');
  const iv = raw.subarray(0, 16);
  const data = raw.subarray(16);
  const decipher = crypto.createDecipheriv('aes-256-cbc', normalizeKey(key), iv);
  return Buffer.concat([decipher.update(data), decipher.final()]).toString('utf8');
}

function sign(method, path, ts, nonce, body, signSecret) {
  const bodyMd5 = body === '' ? '' : crypto.createHash('md5').update(body, 'utf8').digest('hex');
  return crypto.createHmac('sha256', signSecret)
    .update([method.toUpperCase(), path, ts, nonce, bodyMd5].join('\n'), 'utf8')
    .digest('hex');
}

// 示例：加密请求体
const params = { title: '公告', content: '正文' };
const plain = JSON.stringify(params);
const body = JSON.stringify({ encrypt: aesEncrypt(plain, process.env.FA_AES_KEY) });
const ts = Math.floor(Date.now() / 1000);
const nonce = crypto.randomBytes(16).toString('hex');
const signature = sign('POST', '/api/v1/notice/save', ts, nonce, body, process.env.FA_SIGN_SECRET);
// 将 body 原样发送，请求头带 X-Client-Id / X-Timestamp / X-Nonce / X-Sign / Authorization
```

### 7.4 对接检查清单

| 检查项 | 正确做法 |
| --- | --- |
| 请求路径 | `/api/v1/{controller}/{action}`，签名用同一路径（不含域名/query） |
| GET 参数 | 放 query string，签名 body 为空串 |
| POST 参数 | 放 JSON body；加密模式下 body 为 `{"encrypt":"..."}` |
| 签名 body | 必须与实际发送的字节完全一致（不要发送前再格式化） |
| 时间戳 | 秒级，客户端与服务器时差 < 300 秒 |
| nonce | 每次请求随机生成，长度 ≥ 8 |
| 响应解密 | 响应含 `encrypt` 字段时先解密再取 data |
| 令牌续期 | 检测响应头 `X-Renew-Token`，或收到 401 时用 refresh 重试 |
| 字符编码 | 全程 UTF-8，JSON 不转义中文（可选） |
| 传输层 | 生产必须 HTTPS，防止 client_secret / Token 在登录阶段被截获 |

---

## 八、在线接口文档与调试

### 8.1 打开文档

浏览器直接访问：

```
http://你的域名/api/v1/doc/index
```

无需登录后台、无需 Token（属于白名单接口），适合交给前端/第三方对接。

文档页面能力：

- 按 `group` 分组展示所有接口（内置 + 自动发现）；
- 展示每个接口的参数说明、返回示例、是否需要 Token；
- 一键「调试」：自动计算签名、自动 AES 加密、自动携带 Token，并展示原始请求与响应；
- 支持导出 Markdown（便于交付第三方）。

### 8.2 元数据接口 `doc/data`

```bash
curl.exe "http://127.0.0.1:8000/api/v1/doc/data"
```

返回结构：

```json
{
  "meta": {
    "version": "1.0.0",
    "prefix": "/api/v1",
    "default_version": "v1",
    "versions": [
      { "version": "v1", "prefix": "/api/v1", "default": true },
      { "version": "v2", "prefix": "/api/v2", "default": false }
    ]
  },
  "headers": [ { "name": "X-Client-Id", "desc": "客户端标识" } ],
  "groups": [
    { "name": "鉴权", "items": [ { "title": "获取访问令牌", "method": "POST", "path": "/api/v1/auth/login", "version": "v1" } ] }
  ]
}
```

`GET /api/v1/doc/data?version=v2` 只返回 v2 条目（分组为空时自动隐藏）；条目上的 `version` 字段可用于自建文档站分组。

可用于自建文档站、生成 SDK 或做接口监控。

### 8.3 在线调试 `doc/debug`

同时满足以下条件才会开放：

1. `.env` → `APP_DEBUG = true`；
2. `.env` → `API.DEBUG = true`；
3. 来源 IP 在 `freeadmin.api.ip_whitelist` 内（默认仅本机）。

安全设计：

- 文档与调试输出**永远不返回** `aes_key` / `sign_secret` / `client_secret` 原文；
- 生产环境关闭调试后，该接口直接返回 403；
- 调试 v2 条目时请求参数传 `api=v2/notice/list`，文档页已自动携带。

---

## 九、生产环境配置清单

上线前逐项确认：

- [ ] `APP_DEBUG = false`（关闭错误详情）
- [ ] `API.DEBUG = false`、`API.DEBUG_PLAIN = false`（关闭在线/明文调试）
- [ ] `API.IP_WHITELIST` 清空或仅保留内网 IP
- [ ] `API.ALLOW_ORIGIN` 收敛为具体域名（不要 `*`）
- [ ] `.env` 中 `SECURITY.AES_KEY`、`SECURITY.SIGN_SECRET` 为 32 字节强随机值，且未泄露
- [ ] 修改默认客户端 `freeadmin_client` 的 `client_secret`，按系统拆分客户端
- [ ] `freeadmin.api.enable_crypt = true`（保持加密开启）
- [ ] `api_rate_limit = 1`，根据业务调整 `api_rate_max` / `api_rate_window`
- [ ] 全站 HTTPS（登录阶段明文传输 client_secret，必须加密链路）
- [ ] 定期清理 `fa_api_log`、过期 `fa_api_token`（操作日志清理任务可复用）
- [ ] 服务器时间与 NTP 同步（签名窗口 300 秒）
- [ ] 客户端密钥只存服务端环境变量，不写进前端/小程序代码
- [ ] 观察日志中的 401 / 403 / 429，及时发现对接异常或攻击

---

## 十、排错 FAQ

| 现象 | 原因 | 解决 |
| --- | --- | --- |
| `code=404`「接口不存在」 | 控制器未加 `#[ApiDoc]`、类名/方法名大小写不符，或路由缓存未更新 | 确认继承 `BaseApiController`，执行 `php think clear` |
| v2 地址 404 / 文档无 v2 条目 | `api.versions` 未登记 v2、控制器未放在 `controller/v2`，或缓存未刷新 | 登记 `api.versions`，重新生成或移动文件后 `php think clear` |
| v2 签名失败 | 签名路径只写了 `/api/v1/...`，或把 query 算进待签串 | PATH 用实际请求路径（含 `/api/v2`），不含 query |
| `401`「缺少访问令牌」 | 未带 `Authorization: Bearer` 且非白名单 | 登录获取 Token 后携带 |
| `401`「访问令牌无效或已过期」 | 令牌过期 / 已注销 / 管理员被禁用 | 用 refresh_token 刷新或重新登录 |
| `403`「客户端标识未注册」 | `X-Client-Id` 不在 `api.clients` 或 `api_clients` 中 | 后台接口设置中新增客户端 |
| `403`「缺少签名参数」 | 请求头缺 `X-Client-Id / X-Timestamp / X-Nonce / X-Sign` | 补齐四个头（白名单接口除外） |
| `403`「请求已过期」 | 时间戳与服务器偏差 > 300 秒 | 同步服务器时间 / 使用秒级时间戳 |
| `403`「请求重复（nonce 已使用）」 | nonce 复用 | 每次请求重新生成随机串 |
| `403`「签名校验失败」 | 待签串不一致（路径带 query、body 被改写、GET 用了 md5('') 等） | 对照 4.4 节逐项排查 |
| `403`「无权限」 | 令牌绑定的管理员没有该 RBAC 节点 | 后台角色授权或换超管账号 |
| `code=1`「该接口要求使用加密报文」 | 非白名单接口发送了明文 JSON | 改为 `{"encrypt":"..."}`，或走白名单 IP 调试 |
| `400`「报文解密失败」 | AES_KEY 不一致、密文被截断、非 base64 | 检查密钥、完整传输 |
| `429`「请求过于频繁」 | 触发限流 | 按 `Retry-After` 重试，或调整限流配置 |
| `419` | 后台表单令牌失效（仅后台页面） | 刷新页面重新提交 |
| `423` | 后台界面已锁定（仅后台页面） | 输入密码解锁 |
| 响应有 `encrypt` 字段解不开 | 未按 `base64(iv+cipher)` 解析，或密钥不对 | 使用 7.2/7.3 的解密实现 |

**调试三板斧**：

1. 看后台「系统管理 → 接口日志」：请求参数、业务码、耗时、是否密文一目了然；
2. 打开 `/api/v1/doc/index` 用在线调试对照：同一接口能通说明服务端正常，问题在客户端；
3. 执行 `php think clear` 后重试：九成「接口不存在」是路由缓存未刷新。

---

上一篇：[03-开发指南](03-开发指南.md)　|　下一篇：[05-部署运维与常见问题](05-部署运维与常见问题.md)　|　服务调用速查：[06-封装调用手册](06-封装调用手册.md)