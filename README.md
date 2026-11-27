# FreeAdmin

FreeAdmin 是一个基于 ThinkPHP 8.1 多应用模式和 Layui 2.11 的后台管理框架，适合中后台系统、内部管理平台和外包项目。登录、权限、菜单、日志、上传、备份、定时任务和接口鉴权这些通用功能已经做好，开发业务时主要处理自己的数据表和页面。

当前版本 1.0.0，MIT 协议，数据表前缀默认 `fa_`，字符集 `utf8mb4`。项目依赖 ThinkPHP 官方组件，后台功能没有引入第三方扩展包；权限、上传、回收站、接口加密与签名、代码生成等代码都在项目里，可以直接阅读和修改。Layui 与 RequireJS 作为静态资源放在 `public/static`，不需要额外的构建工具。

更完整的说明见 [docs/README.md](docs/README.md)。

## 功能

- 权限管理：管理员、部门、角色、菜单、权限节点。控制器方法加 `#[AuthNode]` 注解即可注册节点，支持按钮级权限和五种数据范围。
- 界面布局：`side`、`side_top`、`top`、`mixed` 四套布局，`default`、`dark`、`blue`、`green` 四套主题，多标签页，偏好按管理员保存。
- 登录页：`split`、`center`、`tech`、`corp`、`warm`、`cute`、`bigtech` 七套独立模板，通过 `.env` 的 `LOGIN_STYLE` 切换。
- 代码生成：`php think freeadmin:build` 根据表结构生成控制器、模型、验证器、页面和前端脚本，可选分页、导出、导入、批量、API 等选项；后台“系统管理 → 代码生成”提供应用生成、应用删除和可视化 CRUD 入口。
- 系统管理：系统配置、数据字典、附件管理、回收站、操作日志、接口日志、区域数据、敏感词、定时任务、数据库备份。
- 消息中心：站内消息、短信记录、邮件记录。短信支持 log 与阿里云驱动，邮件使用原生 SMTP。
- 接口应用：独立于后台的 `api` 应用，支持 Token、AES-256-CBC 报文加密、HMAC-SHA256 签名、时间戳与 nonce 防重放、限流、接口日志和在线文档。
- 安装方式：Web 安装向导、命令行安装、SQL 脚本安装；支持演示模式，开启后只能浏览，不能增删改。
- 前端组件：在 Layui 基础上封装了 `FA.request`、`FA.table`、`FA.form`、`FA.modal`、`FA.upload`、`FA.dict`、`FA.tree`、`FA.layout`、`FA.auth`、`FA.region`、`FA.markdown`。
- 安全：表单令牌、上传三重校验、登录失败锁定、同账号踢下线、敏感词过滤、日志脱敏、配置敏感值加密存储。

## 环境要求

| 项目 | 要求 |
| --- | --- |
| PHP | 8.2 及以上 |
| MySQL | 8.0（兼容 5.7，安装时默认只提示不阻断） |
| Web 服务器 | Nginx 或 Apache，站点根目录指向 `public` |
| Composer | 2.x |
| PHP 扩展 | `pdo`、`pdo_mysql`、`openssl`、`mbstring`、`json`、`fileinfo`、`gd`；建议安装 `curl`、`zip`、`bcmath` |
| 前端 | Layui 2.11.6 与 RequireJS 已放在 `public/static`，不需要额外构建 |

Linux 下需要给 `runtime` 和 `public/storage` 写权限：

```bash
chown -R www:www runtime public/storage
chmod -R 775 runtime public/storage
```

## 目录结构

```
freeadmin/
├── app/
│   ├── admin/          后台应用：控制器、验证器、视图
│   ├── api/            接口应用：控制器、路由、在线接口文档
│   ├── install/        安装向导
│   ├── common/         模型、服务、中间件、命令、公共类
│   └── AppService.php  应用启动服务
├── config/             应用配置与 freeadmin.php
├── database/           迁移、seeds、SQL 脚本、全国省市区数据
├── public/             站点入口、静态资源、上传目录
├── runtime/            缓存、会话、日志、备份、安装锁
├── docs/               使用与开发文档
├── .env.example        环境变量模板
├── composer.json
└── think               命令行入口
```

## 安装

### 1. 安装依赖

```bash
composer install --no-dev
```

开发环境需要 `think-trace` 调试条时使用 `composer install`。

### 2. 配置环境变量

```bash
cp .env.example .env
```

填写 `[DATABASE]` 段的数据库信息。`[SECURITY]` 段的 `AES_KEY`、`SIGN_SECRET`、`ADMIN_TOKEN` 可以留空，安装程序会自动生成并写回 `.env`；也可以手工生成：

```bash
php -r "echo bin2hex(random_bytes(16));"
```

`AES_KEY` 必须是 32 字节，用于接口报文加密。

### 3. 创建数据库

只需创建空库，字符集使用 `utf8mb4`：

```sql
CREATE DATABASE freeadmin DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
```

### 4. 执行安装

浏览器方式：访问站点任意地址，未安装时会跳转到 `/install`。向导会先检查 PHP 版本、扩展、目录权限和数据库连接，然后填写数据库与管理员账号即可。

命令行方式：

```bash
php think freeadmin:install

# 直接指定数据库与管理员
php think freeadmin:install --db-host=127.0.0.1 --db-name=freeadmin --db-user=root --db-pass=123456 --admin=admin --password=YourPwd123

# 使用 SQL 脚本建表
php think freeadmin:install --mode=sql
```

安装程序会依次完成：环境检查、生成密钥、建表、写入初始化数据、创建超级管理员、扫描权限节点、清理缓存、创建上传目录、写入 `runtime/install.lock`。

默认使用迁移建表；也可以在向导里选择 SQL 脚本，或使用 `--mode=sql`。两种方式得到的表结构和初始化数据一致，SQL 文件在 `database/sql/`。

### 5. 启动本地服务

```bash
php -S 127.0.0.1:8000 -t public public/router.php
```

生产环境使用 Nginx 或 Apache，站点根目录指向 `public`。Nginx 需要 `try_files $uri $uri/ /index.php$is_args$args;`，Apache 使用项目自带的 `public/.htaccess`。

### 6. 登录

打开 `http://站点域名/admin`，默认账号 `admin`，密码 `123456`。登录后先到“个人中心 → 修改密码”。

### 重装

只删除 `runtime/install.lock` 不能重装。只要数据库里还有系统表和超级管理员，安装状态检查会自动补回安装锁。需要清空重装时执行：

```bash
php think freeadmin:install --reset=1 --yes=1

# 使用 SQL 方式
php think freeadmin:install --reset=1 --yes=1 --mode=sql
```

`--reset` 必须同时带 `--yes=1`，否则不会删除任何表；删除范围仅限当前表前缀下的系统表。只想补齐缺失项、不删除数据时用 `--force=1`。

## 常用命令

| 命令 | 说明 |
| --- | --- |
| `php think freeadmin:install` | 安装系统 |
| `php think freeadmin:install --mode=sql` | 使用 SQL 脚本建表 |
| `php think freeadmin:install --force=1` | 已安装时补齐缺失项，不删表 |
| `php think freeadmin:install --reset=1 --yes=1` | 清空系统表后重装 |
| `php think freeadmin:node` | 扫描并同步权限节点 |
| `php think freeadmin:app --name=shop --title=商城` | 新建业务应用并创建默认菜单 |
| `php think freeadmin:build --table=fa_demo --title=演示` | 生成 CRUD 代码（`--fields` 可传字段配置 JSON） |
| `php think freeadmin:menu` | 增量同步菜单 |
| `php think freeadmin:region` | 导入内置全国省市区数据（含港澳台，安装时自动执行） |
| `php think freeadmin:crontab --once=1` | 执行一轮到期定时任务 |
| `php think migrate:run` | 执行数据库迁移 |
| `php think clear` | 清理运行时缓存 |

## 应用生成

后台“系统管理 → 代码生成”的“应用管理”可以生成和删除业务应用，命令行对应 `php think freeadmin:app`。

- 生成：填写应用名（小写字母、数字、下划线）和应用名称，自动创建应用目录、默认控制器、视图、布局、权限节点和左侧菜单。命令行加 `--menu=0` 可以跳过菜单创建。
- 删除：只有代码生成器创建的应用可以删除，删除前需要输入应用名确认，并且只有超级管理员可以操作。
- 删除范围：应用代码、`public/static/js/{应用}` 静态脚本、该应用生成的 API 控制器与验证器、权限节点、角色关联和菜单，以及 `runtime/build/{应用}` 下保存的字段配置。
- 保留内容：数据库表、表数据、上传文件和业务数据都不会删除。
- 系统内置的 `admin`、`api`、`install`、`common`、`index` 受保护，不能生成也不能删除。
- 旧版本生成的应用没有标记文件时，只要默认控制器里还有“由 php think freeadmin:app 生成”的注释，也会被识别为可删除应用。

## 代码生成与字段配置

后台“系统管理 → 代码生成”的“数据表 CRUD”在生成前提供字段配置表，不用等生成完再逐个改代码：

- 逐字段设置标题、控件类型（单行/多行/编辑器/JSON/数字/开关/下拉/单选/多选/单图/多图/文件/日期/日期时间/时间）、选项或字典、表单/列表显示、搜索方式、必填、唯一与排序；
- “表单”与“列表”都不勾选即忽略该字段；支持全选、批量设置控件、应用到全部/选中、忽略选中、上移下移；
- 配置随生成请求传给 `freeadmin:build`，控件、搜索条件、验证规则、导出标签与字段顺序直接落到生成的代码里；
- 多选字段以逗号分隔字符串存储，自动生成提交前合并、编辑回显与列表标签展示；
- 配置保存在 `runtime/build/{应用}/{控制器}.json`（不进版本库），下次打开生成弹窗自动回填；
- 命令行等价参数：`--fields='[{"name":"status","component":"radio","option_text":"1=启用,0=禁用","search":"equal","require":1}]'`，完整字段说明见 [03-开发指南](docs/03-开发指南.md)。

## 权限与菜单

控制器 public 方法上添加注解：

```php
#[AuthNode(title: '新增管理员', module: '管理员')]
public function add(): Response
```

然后执行 `php think freeadmin:node`，节点会写入 `fa_auth_node`。在“权限管理 → 角色”里勾选节点，菜单通过 `node_sign` 关联节点，没有权限的菜单和按钮不会显示。

超级管理员 `is_super = 1` 不受节点限制。角色可以设置数据范围：全部、本部门、本部门及下级、仅本人、自定义；列表查询由 `DataScopeService` 拼接条件。

## 布局与主题

默认布局是 `side_top`：顶部一级菜单，左侧二级菜单。另外三套是 `side`（只有侧边）、`top`（只有顶部）、`mixed`（混合）。主题有 default（浅色）、dark（深色）、blue、green。

布局、主题、标签页数量、标签圆角与图标等偏好保存在 `fa_admin_pref`，每个管理员独立。标签页默认最多 10 个，可在布局设置中调整为 5、8、10、15、20、30。

登录页的每套风格是一份独立模板，放在 `app/admin/view/login/`，模板内联了自己的 CSS 和脚本，不依赖 `freeadmin.css`，改一套不会影响其他风格。切换方式：

```ini
# .env
[ADMIN]
LOGIN_STYLE = split
LOGIN_STYLE_PREVIEW = false
```

## 前端组件

`public/static/js/freeadmin.js` 装配全局 `FA`，页面脚本按控制器放在 `public/static/js/{app}/{controller}.js`。

| 组件 | 说明 |
| --- | --- |
| `FA.request` | AJAX 封装，自动带 CSRF 令牌、会话失效跳登录、统一错误提示 |
| `FA.table` | 表格封装，支持列表、检索、排序、分页、批量删除、行内编辑、导出 |
| `FA.form` | 表单取值、赋值、校验、提交与防重复提交 |
| `FA.modal` | 弹窗封装，兼容 iframe 与页面级弹窗 |
| `FA.upload` | 图片与附件上传、回填路径、删除 |
| `FA.dict` | 字典数据加载与下拉、标签渲染 |
| `FA.tree` | 菜单树、节点树渲染与勾选 |
| `FA.layout` | 布局、侧栏、标签页、主题切换、锁屏 |
| `FA.auth` | 根据当前权限节点控制按钮显隐 |
| `FA.region` | 省市区三级联动 |
| `FA.markdown` | Markdown 编辑器与预览 |

## 接口

接口地址为 `/api/v1/{controller}/{action}`，路由由 `app/api/route/app.php` 统一注册。控制器继承 `BaseApiController`，方法上加 `#[ApiDoc]` 就会自动进入路由和在线文档。

接口中间件顺序：跨域 → 接口日志 → 限流 → 报文解密与签名 → 敏感词 → Token → 演示模式。

- 登录：`POST /api/v1/auth/login`，传 `client_id`、`client_secret`，可选 `username`、`password`。返回 `access_token`、`refresh_token`，默认有效期分别为 7200 秒和 7 天。
- Token：请求头 `Authorization: Bearer {token}`。
- 加密：请求体为 `{"encrypt":"..."}`，算法 AES-256-CBC，密钥来自 `.env` 的 `SECURITY.AES_KEY`。请求头带 `X-Encrypt: 1` 时响应也加密。
- 签名：HMAC-SHA256，签名串为 `METHOD\nPATH\nTIMESTAMP\nNONCE\nBODY_MD5`，请求头 `X-Client-Id`、`X-Timestamp`、`X-Nonce`、`X-Sign`。时间戳允许偏差 300 秒，nonce 在 600 秒内不能重复。
- 文档：浏览器打开 `/api/v1/doc/index`，可以查看全部接口并在线调试。生产环境需要关闭 `API.DEBUG` 和 `API.DEBUG_PLAIN`。

默认联调客户端是 `freeadmin_client` / `freeadmin_secret_123456`，上线前要改掉，或在后台“系统配置 → 接口设置”里新增自己的客户端。

返回格式：

```json
{"code":0,"msg":"成功","data":{}}
```

列表接口的分页信息在 `data` 里：

```json
{"code":0,"msg":"","data":{"list":[],"count":0,"page":1,"limit":20}}
```

接口开发和客户端对接的完整示例见 [04-API开发指南](docs/04-API开发指南.md)。

## 安全

- 表单令牌：`FormToken` 中间件校验 `__token__`，同一个表单 3 秒内不能重复提交。
- 上传：检查后缀白名单与黑名单、真实 MIME、目录穿越，文件名随机化，记录写入 `fa_upload`。
- 登录：连续失败 5 次锁定 30 分钟；可开启验证码；可开启同账号踢下线。
- 接口：限流、Token、报文加密、签名、防重放、接口日志。
- 日志：操作日志和接口日志对 `password`、`token`、`client_secret`、`sign` 等字段脱敏。
- 配置：敏感配置值使用 `security.master_key` 二次加密后入库，密钥只放在 `.env`。
- 回收站：软删除的数据进入 `fa_trash`，可以恢复或彻底删除。
- 备份：数据库备份保存在 `runtime/backup`，目录不对外暴露，后台下载需要登录，还原上限 128MB。

## 其他功能

- 部门管理：树形部门，支持新增、编辑、删除、状态和排序。
- 数据权限：角色设置数据范围，列表查询自动过滤。
- 站内消息：收件箱、发件箱、已读、全部已读，发送支持 Markdown。
- 短信：log 与阿里云驱动，带发送日志和测试发送。
- 邮件：原生 SMTP，支持 ssl、tls、none，带发送日志和测试发送。
- 定时任务：cron 表达式、开关、立即执行、执行日志，支持常驻轮询或系统 crontab。
- 接口限流：按 IP、接口节点和请求方法计数，阈值可在系统配置中调整。
- 敏感词：支持 block 拦截和 replace 替换，词库可批量导入。
- OSS 存储：本地与阿里云 OSS 两种驱动，在系统配置中切换。
- Excel 导入：CRUD 生成器加 `--import=1` 可以生成导入页，支持 CSV、TXT、XLSX。
- Markdown：表单编辑器和消息发送页使用，前后端渲染规则一致。
- 数据库备份：支持创建、下载、还原、删除。
- 演示模式：`.env` 的 `DEMO_MODE=true` 开启，除登录、退出、布局保存和消息已读外，其他写请求都会被拦截。

## 常见问题

**打开域名 404，或后台能打开但 CSS/JS 404**

站点根目录没有指向 `public`，或者伪静态没生效。Nginx 检查 `root` 与 `try_files`，Apache 检查 `DocumentRoot`、`mod_rewrite` 和 `AllowOverride`。

**打开后台自动跳到 `/install`**

系统认为还没有安装。检查 `runtime/install.lock` 是否存在、`runtime` 是否可写、`.env` 数据库配置是否可连接，以及库里是否有系统表。

**删除 `runtime/install.lock` 为什么不能重装**

数据库里的系统表和超级管理员还在时，安装状态检查会自动补回安装锁。重装请使用 `php think freeadmin:install --reset=1 --yes=1`。

**提示 `AES_KEY` 长度错误**

`AES_KEY` 必须是 32 字节。执行 `php think freeadmin:install` 会自动生成缺失的密钥并写回 `.env`。

**加了注解，后台按钮或菜单不显示**

执行 `php think freeadmin:node` 扫描节点，然后到角色里授权，最后执行 `php think clear` 清理缓存。

**上传失败或上传后访问 404**

确认 `public/storage` 和 `runtime` 可写，PHP 的 `upload_max_filesize`、`post_max_size` 不小于业务限制；站点根目录必须是 `public`。

**接口返回 401 或签名错误**

检查请求头是否带了 Token，`X-Timestamp` 与服务器时间是否相差超过 300 秒，签名路径是否包含 `/api/v1` 且不带 query，签名是否使用实际发送的请求体计算。

**定时任务不执行**

定时任务需要进程驱动。可以用系统 crontab 每分钟执行 `php think freeadmin:crontab --once=1`，也可以交给 supervisor 或 systemd 常驻运行。

**备份文件在哪里**

在 `runtime/backup/fa_backup_*.sql`。目录不在 Web 根下，不能直接用 URL 下载，需要通过后台的下载接口。

**MySQL 版本提示不足**

默认兼容模式只提示不阻断，MySQL 5.7 可以继续安装。如果需要严格限制，把 `install.mysql_strict` 改为 `true`。

**修改 `.env` 后配置不生效**

执行 `php think clear`。PHP-FPM 常驻模式下还需要重载 PHP；本地 `php -S` 每个请求都会重新读取 `.env`。

## 文档

- [快速开始](docs/01-快速开始.md)：环境、安装、首次登录、界面和目录说明。
- [功能使用手册](docs/02-功能使用手册.md)：后台各模块的操作步骤。
- [开发指南](docs/03-开发指南.md)：架构、CRUD 开发、控制器、前端组件和主题定制。
- [API 开发指南](docs/04-API开发指南.md)：接口开发、Token、加密、签名和客户端对接。
- [部署运维与常见问题](docs/05-部署运维与常见问题.md)：Nginx/Apache、权限、定时任务、备份、升级和排错。

## 协议

MIT License。

作者：赵建闯  
邮箱：ansuxinkf@163.com