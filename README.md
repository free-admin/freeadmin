# FreeAdmin

基于 **ThinkPHP 8.1 多应用架构 + Layui 2.11** 的 PHP 后台快速开发框架。
注解式权限（`#[AuthNode]`）、多布局个性化、CRUD 命令行生成器、独立隔离的 API 应用（Token + AES-256-CBC + HMAC-SHA256 签名 + 防重放 + 在线接口文档）全部原生手写，不依赖任何第三方功能扩展包。
并内置部门与数据权限、省市区联动、站内消息、短信/邮件、定时任务、限流与敏感词、OSS 存储、Excel 导入、Markdown 编辑器、数据库备份、同账号踢下线等扩展能力（见第十二节）。

- 框架版本：`1.0.0`
- 开源协议：MIT
- 数据表前缀：`fa_`，字符集：`utf8mb4`
- 部署方式：**在线安装向导**（未安装自动跳转 `/install`，含环境与扩展检测）或 `php think freeadmin:install`，两者共用同一套逻辑

---

## 一、环境要求

| 项目 | 要求 |
| --- | --- |
| PHP | >= 8.2（必须 `>=8.2.0`，代码使用 readonly 之外的 8.x 语法与枚举匹配） |
| MySQL | 8.0（`utf8mb4_general_ci`，InnoDB）；兼容 5.7（安装向导仅警告，由 `install.mysql_strict` 控制，详见 4.1） |
| Web server | Nginx / Apache / PHP 内置服务器，站点根目录必须指向 `public/` |
| Composer | 2.x |
| PHP 扩展 | `openssl`、`pdo`（`pdo_mysql`）、`mbstring`、`json`、`fileinfo`、`gd`、`curl`、`zip` |
| 前端 | Layui 2.11.6（已内置 `public/static/layui`）、RequireJS（已内置） |

Linux 目录权限：

```bash
chmod -R 755 runtime public/storage
# 或按 Web 用户归属
chown -R www:www runtime public/storage
```

> 以上要求无需人工核对：安装向导（见 4.1）与 `php think freeadmin:install` 会自动逐项检测，
> 包含 PHP 版本、必需/建议扩展、目录可写、`php.ini` 参数（26 项），以及数据库连通与字符集（5 项）。

---

## 二、项目目录结构

```
freeadmin/
├── app/
│   ├── admin/                         后台应用（视图在应用内 view 目录，不使用公共 view）
│   │   ├── controller/                Admin Backup Config Crontab Dept Dict Index Layout Log Login Mail Menu Message Node Profile Region Role Sensitive Sms Trash Upload
│   │   ├── validate/                  AdminValidate ConfigGroupValidate ConfigValidate DictItemValidate DictTypeValidate
│   │   │                              LoginValidate MenuValidate NodeValidate ProfileValidate RoleValidate
│   │   ├── view/                      admin/ backup/ config/ crontab/ dept/ dict/ index/ layout/ log/ login/ mail/ menu/ message/ node/ profile/ public/ region/ role/ sensitive/ sms/ trash/ upload/
│   │   │                              login/ = split/center/tech/corp/warm/cute/bigtech 7 份独立登录模板 + lock.html
│   │   └── middleware.php             应用级中间件（AdminAuth/Permission/FormToken/SensitiveFilter/OperationLog）
│   ├── api/                           接口应用（独立隔离，不读后台 Session）
│   │   ├── controller/                Auth Doc User
│   │   ├── validate/                  AuthValidate UserValidate
│   │   ├── support/ApiRoutes.php      接口自动发现与路由登记
│   │   ├── view/doc.html              在线接口文档页
│   │   ├── config/route.php           应用路由参数
│   │   ├── route/app.php              /api/v1/{controller}/{action} 路由表
│   │   └── middleware.php             CrossDomain/ApiLog/RateLimit/ApiCrypt/SensitiveFilter/ApiAuth
│   ├── common/                        公共层（模型、服务、基类、工具、中间件、命令）
│   │   ├── attribute/                 AuthNode.php（PHP 属性注解）ApiDoc.php（接口文档注解）
│   │   ├── base/                      BaseAdminController BaseApiController BaseModel BaseInstallController
│   │   ├── command/                   AddApp CrontabRun Crud Install RegionImport ScanNode
│   │   ├── exception/                 Handler ApiException
│   │   ├── library/                   Captcha Encrypt Node Tree excel/Excel（CSV/XLSX 读写） crypt/Aes crypt/Sign token/ApiToken
│   │   ├── middleware/                InstallCheck AdminAuth ApiAuth ApiCrypt ApiLog CrossDomain FormToken
│   │   │                              OperationLog Permission RateLimit SensitiveFilter
│   │   ├── model/                     Admin AdminPref AdminRole ApiLog ApiToken AuthNode Backup Config ConfigGroup
│   │   │                              Crontab CrontabLog Dept DictItem DictType Log LoginLog MailLog Menu
│   │   │                              Message Region Role RoleNode SensitiveWord SmsLog Trash Upload
│   │   ├── service/                   InstallService（安装唯一数据源，命令行与 Web 向导共用）
│   │   │                              AdminService ApiService BackupService ConfigService CrontabService
│   │   │                              DataScopeService DeptService DictService LayoutService LogService
│   │   │                              MailService MarkdownService MenuService MessageService NodeService
│   │   │                              RegionService RoleService SensitiveService SmsService StorageService
│   │   │                              SystemService TrashService UploadService；notify/（短信邮件驱动）storage/（本地/OSS 驱动）
│   │   ├── common.php                 全局助手（fa_admin / fa_time / fa_encrypt / fa_decrypt 等）
│   │   └── provider.php               容器绑定
│   ├── install/                       在线安装向导应用（未安装时自动跳转至此，不需登录、不用后台布局）
│   │   ├── controller/Index.php       index 向导页 / env 环境检测 / dbtest 数据库检测 / run 执行安装
│   │   ├── validate/InstallValidate.php
│   │   ├── view/index/index.html      四步向导页（自带独立样式与脚本）
│   │   ├── route/app.php  middleware.php
│   ├── AppService.php                 框架启动服务（自动建目录、注册命令）
│   ├── common.php  event.php  middleware.php  provider.php  service.php
├── config/
│   ├── app.php  cache.php  cookie.php  database.php  log.php  middleware.php  route.php  session.php  trace.php  view.php
│   └── freeadmin.php                  FreeAdmin 专属配置（布局/权限白名单/令牌/上传/日志/缓存/API 密钥与白名单/回收站）
├── database/
│   ├── data/                          region.csv（省市区导入数据源）
│   ├── migrations/                    25 个迁移文件（全部 fa_ 系统表）
│   ├── seeds/                         config.php config_group.php dict_type.php menu.php region.php role.php
│   └── sql/                           freeadmin.sql（26 张系统表 + migrations 结构与初始化数据） freeadmin_reset.sql（仅 DROP）
├── extend/                            外部类库目录（PSR-0 自动加载）
├── public/
│   ├── index.php  router.php  .htaccess
│   ├── static/
│   │   ├── css/                       freeadmin.css layout.css
│   │   ├── js/                        main.js freeadmin.js fa.table.js fa.form.js fa.modal.js fa.upload.js
│   │   │                              fa.dict.js fa.tree.js fa.layout.js fa.request.js fa.region.js fa.markdown.js
│   │   ├── js/admin/                  admin.js backup.js config.js crontab.js dept.js dict.js index.js layout.js
│   │   │                              log.js mail.js menu.js message.js node.js profile.js region.js role.js
│   │   │                              sensitive.js sms.js trash.js upload.js
│   │   ├── layui/                     Layui 2.11.6（layui.js + css + font）
│   │   └── requirejs/require.js
│   └── storage/                       上传落盘目录（local 落盘；后台可切换阿里云 OSS）
├── runtime/                           缓存/会话/日志/模板编译（已 gitignore），含安装锁 install.lock、数据库备份 backup/
├── .env.example                       环境变量模板
├── composer.json
└── think                              命令行入口
```

系统表（26 张，全部 `fa_` 前缀）：

`fa_admin`、`fa_role`、`fa_admin_role`、`fa_auth_node`、`fa_role_node`、`fa_menu`、`fa_admin_pref`、
`fa_config_group`、`fa_config`、`fa_dict_type`、`fa_dict_item`、`fa_log`、`fa_login_log`、`fa_trash`、
`fa_upload`、`fa_api_token`、`fa_api_log`、`fa_dept`、`fa_region`、`fa_message`、`fa_sms_log`、`fa_mail_log`、
`fa_crontab`、`fa_crontab_log`、`fa_sensitive_word`、`fa_backup`

---

## 三、Composer 依赖清单

直接依赖（`composer.json`）：

| 包 | 版本约束 | 实际安装 | 用途 |
| --- | --- | --- | --- |
| `php` | `>=8.2.0` | 本地 PHP 版本 | 运行环境 |
| `topthink/framework` | `^8.1.0` | v8.1.4 | ThinkPHP 8.1 内核 |
| `topthink/think-orm` | `^3.0.0` | v3.0.34 | 数据库 ORM（模型/软删除/迁移底座） |
| `topthink/think-multi-app` | `^1.1.0` | v1.1.1 | 多应用模式（admin / api / 业务应用） |
| `topthink/think-view` | `^2.0.0` | v2.0.5 | 模板引擎驱动 |
| `topthink/think-migration` | `^3.1.0` | v3.1.1 | 数据库迁移与 seeds |
| `topthink/think-trace` | `^2.0.0`（dev） | v2.0 | 调试期 Trace（仅 `APP_DEBUG=true` 生效） |

PHP 扩展要求：`ext-openssl`、`ext-pdo`、`ext-mbstring`、`ext-json`、`ext-fileinfo`、`ext-gd`

由框架带入的传递依赖（无需手工声明）：

`psr/container 2.0.2`、`psr/http-message 2.0`、`psr/log 3.0.2`、`psr/simple-cache 3.0.0`、
`topthink/think-container 3.0.2`、`topthink/think-helper 3.1.12`、`topthink/think-template 3.0.2`、`topthink/think-validate 3.0.7`

> 核心功能（加解密、签名、Token、权限、树、上传、回收站、CRUD 生成、CSV 导出、验证码、XLSX 解析、SMTP、OSS、Markdown、数据备份）全部原生手写，
> 未引入任何第三方功能包。Layui / RequireJS 为静态资源，直接放在 `public/static`。

---

## 四、初始化说明

1. **放置代码**：站点根目录必须指向项目里的 `public/`（Nginx `root /path/freeadmin/public;`）。
   `index.html`、`404.html`、`.user.ini` 之类由面板生成的文件若落在项目根目录，不影响运行，但建议清理以免混淆。
2. **配置环境变量**：`copy .env.example .env`（Linux `cp`），填写数据库与三个密钥：
   - `[DATABASE]` `HOSTNAME / DATABASE / USERNAME / PASSWORD / PREFIX=fa_ / CHARSET=utf8mb4`
   - `[SECURITY]` `AES_KEY`（**必须严格 32 字节**）、`SIGN_SECRET`、`ADMIN_TOKEN`
     可用 `php think freeadmin:install` 自动生成，或手工：`php -r "echo bin2hex(random_bytes(16));"`（AES_KEY/ADMIN_TOKEN 32 字符）、签名密钥任意长随机串。
   - `[ADMIN]` `LOGIN_STYLE`（登录页风格，7 选 1，详见 7.1）、`LOGIN_STYLE_PREVIEW`（是否允许 `?style=` 预览）；
     该段缺失时按默认风格 `split` 运行，安装命令不会覆盖已存在的手改内容。
3. **建库**：只需创建空库并指定 `utf8mb4`，表结构由安装程序生成（默认跑迁移，也可选 SQL 脚本，见 4.2），无需手工导入。
4. **安装依赖**：`composer install --no-dev`（开发环境保留 `think-trace` 用 `composer install`）。
5. **一键安装**（二选一，两者共用 `app\common\service\InstallService`，流程与结果完全一致）：
   - 浏览器打开站点任意地址 → 自动跳转 **在线安装向导**（见 4.1）；
   - 命令行 `php think freeadmin:install`（见第五节）。
   两条路径依次完成：环境检查 → 生成缺失密钥并回写 `.env` → 建表（迁移 或 `--mode=sql`）→ 初始化数据（seeds 或 SQL 内置）→ 创建超级管理员 → 扫描注册权限节点 → 清理缓存 → 创建 `public/storage/uploads` → 写入安装锁。
6. **首次登录**：浏览器打开 `http://站点域名/admin`，默认账号 `admin` / `123456`（登录后立即到「个人中心 → 修改密码」）。
7. **接口联调**：打开 `http://站点域名/api/v1/doc/index`（在线接口文档，需 `APP_DEBUG=true` 才允许在线调试），
   默认联调客户端见 `config/freeadmin.php` 的 `api.clients`：`freeadmin_client` / `freeadmin_secret_123456`，**生产环境务必修改**。
8. **生产加固**：`.env` 中 `APP_DEBUG=false`；`[API] DEBUG=false`（关闭在线调试）、`DEBUG_PLAIN=false`（关闭明文联调，强制加密报文）、
   `ALLOW_ORIGIN` 收敛为具体域名；删除默认 API 客户端；`freeadmin.install.enable` 置 `false` 彻底关闭安装入口。

### 4.1 在线安装向导（首次部署推荐）

框架内置 Web 安装向导，无需手工建表、无需手工填写密钥，访问站点即自动进入。

**未安装自动跳转**：全局中间件 `app\common\middleware\InstallCheck` 在请求链最前判定安装状态。

| 请求类型 | 未安装时的响应 |
| --- | --- |
| 普通页面 | `302` 跳转到 `freeadmin.install.url`（默认 `/install`） |
| AJAX / JSON | `{"code":4001,"msg":"系统尚未安装","data":{"url":"/install"}}`，前端 `FA.request` 收到 4001 自动整页跳转 |
| API 应用 | 同样返回 `4001`，不进入 Token / 加解密 / 签名流程 |
| `install` 应用自身 | 放行（由 `install.allow_apps` 保留） |

安装状态判定顺序（`InstallService::installed()`）：`runtime/install.lock` 存在 → 已安装；无 `.env` → 未安装；
命中「未安装」探测缓存（30 秒）→ 未安装；否则连库探测核心表（`{prefix}admin` 等）是否存在，
存在则**自动补写安装锁**（误删 lock 也能自愈），不存在则写入未安装缓存，避免数据库不可用时每个请求反复重连。

> 安装状态文件固定位于项目 `runtime/` 根（`install.state_dir`），刻意不使用 `runtime_path()`：
> 多应用模式下 `runtime_path()` 会随应用切换为 `runtime/{app}/`，导致中间件与控制器判定不一致；
> 会话目录同理已在 `config/session.php` 固定为 `runtime/session`。

**向导页 `/install`**：独立应用 `app/install`（自有视图与样式，不依赖后台登录、不使用后台布局），四步流程：

1. **环境检测**：加载页面即请求 `/install/env`，按分组实时展示「要求 / 当前值 / 结论」，必过项未达标时禁用「开始安装」。
2. **数据库配置**：主机/端口/库名/账号/密码/表前缀；`/install/dbtest` 即时校验连通性、MySQL 版本、utf8mb4 排序规则、建库权限、前缀合法性，并提示该库是否已有本框架的表。
3. **站点信息**：超级管理员账号/密码/昵称，是否写入演示数据（`install.with_demo`）。
4. **执行安装**：`/install/run` 依次「回写 `.env`（自动生成 `AES_KEY`/`SIGN_SECRET`/`ADMIN_TOKEN`）→ 建表（迁移或 SQL 脚本，见 4.2）→ 写入初始化数据 → 创建超管 → 扫描注册权限节点 → 清理缓存 → 写安装锁」，页面逐行输出安装日志；已安装时返回 `code=4002` 拒绝重装（重装见 4.3）。

**环境与扩展检测项**（页面加载与 `/install/env` 实测 26 项，全部达标 `pass=true`）

| 分组 | 检测内容 | 级别 |
| --- | --- | --- |
| PHP 环境（4 项） | PHP 版本 >= 8.2、ThinkPHP 内核 >= 8.1、时区、默认字符编码 | 前两项必过 |
| PHP 扩展（10 项） | 必需：`pdo`、`pdo_mysql`、`openssl`、`mbstring`、`json`、`fileinfo`、`gd`；建议：`curl`、`zip`、`bcmath` | 必需项缺失即阻断 |
| 目录权限（6 项） | `runtime/`、`public/storage`、`database/migrations` 可写；`public/static/js`、`public/static/css`（建议）；`.env` 可写（不存在时看根目录能否创建） | 前三项与 `.env` 必过 |
| 运行参数（6 项） | `memory_limit >= 128M`、`max_execution_time >= 60 或 0`、`file_uploads=On`、`upload_max_filesize >= 2M`、`post_max_size >= upload_max_filesize`、`session.auto_start=Off` | 仅 `file_uploads` 必过 |
| 数据库（5 项，由 `/install/dbtest` 返回） | 连接、MySQL 版本、目标库存在或可自动创建、utf8mb4 排序规则、表前缀合法性 | 见下方 `mysql_strict` |

必需扩展的用途：`pdo` + `pdo_mysql` 数据访问、`openssl` API 报文 AES-256-CBC、`mbstring` 中文长度处理、
`json` 统一返回格式、`fileinfo` 上传 MIME 校验、`gd` 登录验证码生成。
各分组可由 `config/freeadmin.php` 的 `install.check` 单独关闭（`php / extension / directory / ini / database`），扩展检测不建议关闭。

**MySQL 版本策略**：需求基线为 8.0，`install.min_mysql` 定义门槛，`install.mysql_strict` 决定未达标时的行为：

- `true`（严格符合需求文档）：计为必过项未达标，向导与命令行均终止安装；
- `false`（默认，兼容模式）：降级为警告项，页面与安装日志给出明确提示，仍可继续。框架已按 5.7 兼容写法实现（不依赖 JSON 函数、窗口函数、`utf8mb4_0900_ai_ci`），实测 MySQL 5.7.38 全流程通过。

**`config/freeadmin.php` 的 `install` 段**

| 键 | 默认 | 说明 |
| --- | --- | --- |
| `enable` | `true` | 是否开启在线安装；生产安装完成后建议置 `false` |
| `url` | `/install` | 未安装时的跳转目标 |
| `allow_apps` | `['install']` | 不参与安装拦截的应用 |
| `lock_file` / `state_dir` | `install.lock` / `runtime` | 安装锁文件名与所在目录 |
| `write_env` | `true` | 是否允许在线安装回写 `.env` |
| `with_demo` | `true` | 是否默认写入演示数据 |
| `mode` | `migrate` | 默认建表方式，`migrate`=跑迁移，`sql`=导入 `database/sql/freeadmin.sql` |
| `mode_list` | `['migrate','sql']` | 允许的方式白名单，向导下拉与参数校验都以它为准 |
| `sql_dir` / `sql_file` | `database/sql` / `freeadmin.sql` | SQL 安装脚本所在目录与文件名 |
| `reinstall` | `false` | 是否在向导页开放「清空旧表并重装」入口（破坏性，默认关闭） |
| `confirm_text` | `RESET` | 重装二次确认串，必须逐字一致（区分大小写） |
| `token_expire` | `7200` | 向导页令牌有效期（秒） |
| `min_mysql` / `mysql_strict` | `8.0` / `false` | MySQL 版本门槛与未达标是否阻断 |
| `check` | 均为 `true` | 五类检测项开关 |

**安全细节**：向导页下发一次性安装令牌，`/install/run` 令牌无效直接拒绝；`.env` 采用保留注释与分段的定点回写，
不整文件覆盖，`freeadmin.install.write_env=false` 时只读不写；已安装后访问 `/install` 仅展示安装信息并提示「安装向导已锁定」，
不再提供写操作入口。

> **更正一处常见误解**：单独删除 `runtime/install.lock` **不能**重装。只要库里还有 `{prefix}admin` 表且存在超管，
> `installed()` 的数据库探测就会自动补写安装锁（自愈）。正确的重装方式见 4.3。

**命令行与 Web 的关系**：`php think freeadmin:install` 复用同一个 `InstallService`，同样先跑环境检测，
已安装时需 `--force=1`；不带参数时沿用现有 `.env`（不会覆写已有密钥与数据库配置），带 `--db-*` / `--admin` / `--password` 参数时先回写 `.env` 再安装。

### 4.2 建表方式：数据库迁移 / SQL 文件

两种建表方式产出完全等价的库（同样 27 张表 = 26 张系统表 + `fa_migrations`、同样的初始化数据），按习惯二选一：

| 方式 | 做了什么 | 适用 |
| --- | --- | --- |
| `migrate`（默认） | `php think migrate:run` 逐版本建表 + 读 `database/seeds/*.php` 写初始化数据 | 需要跟随版本升级、可回溯迁移历史 |
| `sql` | 导入 `database/sql/freeadmin.sql` 一次成型，初始化数据已内置在脚本里（不再跑 seeds） | 习惯手工导 SQL、或目标环境不方便跑迁移 |

交付的两个脚本：

| 文件 | 内容 | 说明 |
| --- | --- | --- |
| `database/sql/freeadmin.sql` | 27 张表结构（26 张系统表 + `fa_migrations`）+ 初始化数据（`fa_migrations` 25 行、`fa_menu` 95、`fa_config` 38、`fa_config_group` 8、`fa_role` 3、`fa_dict_type` 5、`fa_dict_item` 12、`fa_region` 34） | 全部 `CREATE TABLE IF NOT EXISTS` + `INSERT IGNORE`，可重复执行 |
| `database/sql/freeadmin_reset.sql` | 仅 27 条 `DROP TABLE IF EXISTS` | 回到未安装状态用，执行后需手工删除 `runtime/install.lock` |

关于 SQL 脚本的几点约定：

- **不含管理员账号数据**：`fa_admin` 只有表结构，超管由安装程序按你填的密码创建（密码不落版本库）；
- **不含 `fa_auth_node`**：权限节点由安装最后一步扫描控制器 `#[AuthNode]` 注解写入；
- **含 `fa_migrations` 版本记录**：SQL 建完表后再执行 `php think migrate:run` 不会重复建表，升级链路照常可用；
- **自定义表前缀**：走安装程序（向导或 CLI 的 `--mode=sql`）会自动改写 `CREATE/DROP/INSERT` 后的表名，只动表名不动列名与数据；
  若用 mysql 客户端手工导入，则需要自行替换 `fa_` 前缀；
- **演示数据**：脚本内含演示配置项与演示字典（`demo_*`）；未勾选演示数据时安装程序会删除它们，与迁移模式的 seeds 行为一致；
- **与迁移保持同步**：新增迁移后需重新导出该脚本——在一个空库跑完 `php think freeadmin:install`（默认迁移方式），
  再把结果库导出为同风格的脚本（`CREATE TABLE IF NOT EXISTS` + `INSERT IGNORE`，带上 `fa_migrations` 版本记录，不带 `fa_admin` 数据）。
  否则 SQL 模式建出的结构会落后于迁移模式。

使用方式：

```bash
# 方式一（推荐）：交给安装程序导入，自动处理前缀、超管、节点、安装锁
php think freeadmin:install --mode=sql
# 向导页则在「建表方式」下拉里选：SQL 脚本导入（database/sql/freeadmin.sql）

# 方式二：纯手工导入，再补超管/节点/安装锁（迁移与 seeds 均幂等，不会重复建表）
mysql -h127.0.0.1 -P3306 -uroot -p freeadmin < database/sql/freeadmin.sql
php think freeadmin:install
```

### 4.3 重装（清空旧数据）的两条入口

只删 `runtime/install.lock` 无效（原因见 4.2 上方引言），需要走下面任一入口；两者都**只删「当前表前缀 + 26 张系统表 + `migrations`」且库里真实存在的表**，同库的其他前缀与业务表不受影响。

**入口一 · 命令行（默认可用）**

```bash
php think freeadmin:install --reset=1 --yes=1              # 清空旧表 → 迁移重装
php think freeadmin:install --reset=1 --yes=1 --mode=sql   # 清空旧表 → SQL 脚本重装
```

缺少 `--yes=1` 时直接拒绝执行，不做任何删除。若只想保留数据补齐缺失项，用 `--force=1`（不删表）。

**入口二 · 在线向导（默认关闭）**

1. `config/freeadmin.php` 将 `install.reinstall` 置为 `true`（生产环境用完请改回 `false`）；
2. 打开 `/install`，已锁定页面会显示「清空旧表并重装」区域；
3. 逐字输入确认串（`install.confirm_text`，默认 `RESET`，区分大小写）并点按钮，浏览器再弹一次 `confirm`；
4. 服务端四道闸门依次校验：安装入口未关闭 → POST + 一次性令牌 → `install.reinstall=true` → 确认串逐字一致；
5. 任一环节不过即中止且**不删任何表**（错确认串返回 `code=422`，错令牌返回 `code=403`）；
   全部通过则删安装锁 + 清空系统表，页面回到未安装表单，重新填写参数即可完成重装。

> 顺序说明：重装先删安装锁再删表——表清空后数据库探测查不到超管，安装锁不会被自愈补回。
> 若改用 `database/sql/freeadmin_reset.sql` 手工清库，则需自行删除 `runtime/install.lock`。

---

## 五、初始化命令（可直接复制执行）

```bash
# 1. 拉取依赖
composer install

# 2. 准备环境变量
cp .env.example .env        # Windows：copy .env.example .env
# 按提示修改 [DATABASE] 段，SECURITY 段留空即可由安装命令生成

# 3. 建库（示例，库名与 .env 保持一致）
mysql -uroot -p -e "CREATE DATABASE IF NOT EXISTS freeadmin DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"

# 4. 一键安装（建表 + 初始化数据 + 超管 + 节点扫描 + 清缓存）
php think freeadmin:install
# 可带参数直接写库与账号
php think freeadmin:install --db-host=127.0.0.1 --db-name=freeadmin --db-user=root --db-pass=123456 --admin=admin --password=YourPwd123
# 改用 SQL 脚本建表（database/sql/freeadmin.sql，免跑迁移）
php think freeadmin:install --mode=sql
# 已安装后重装（幂等，不删表）
php think freeadmin:install --force=1
# 清空旧表后重装（必须 --yes=1 确认，只删本框架前缀命中的系统表）
php think freeadmin:install --reset=1 --yes=1 --mode=sql

# 5. 本地快速起服务（已内置路由脚本，等价于 Nginx 指向 public）
php -S 127.0.0.1:8000 -t public public/router.php
# 不想用命令行？直接浏览器访问 http://127.0.0.1:8000/
# 未安装时会自动 302 到 /install 在线安装向导（环境检测 + 数据库配置 + 超管 + 一键写库）

# 6. 业务开发
php think freeadmin:app    --name=shop --title=商城        # 新建业务应用
php think freeadmin:build  --app=shop --table=fa_demo --controller=Demo --module=shop --title=演示 --api=1
php think freeadmin:node                                   # 扫描并同步权限节点
php think freeadmin:region                                 # 导入省市区数据（database/data/region.csv）
php think freeadmin:crontab --once=1                       # 执行一轮到期定时任务
php think clear                                            # 清理运行时缓存
```

---

## 六、命令行手册（统一 `freeadmin:xxx`）

### `php think freeadmin:install`
一键安装，与在线向导共用 `InstallService`（环境检测→写库→建表→初始化数据→超管→节点→清缓存→安装锁）。
选项：`--db-host --db-name --db-user --db-pass --db-port --prefix --admin --password --nick --with-demo=1`
- `--write-env=1` 强制回写 `.env`（默认仅在传了 `--db-*` / `--prefix` 时回写；无参数时沿用现有 `.env`，不会覆写已有密钥）
- `--mode=migrate|sql` 建表方式，`sql` 导入 `database/sql/freeadmin.sql`（白名单由 `install.mode_list` 控制，非法值回落默认）
- `--reset=1` 重装前先清空旧表，**必须同时带 `--yes=1`**，否则直接拒绝且不删任何表；删除范围只限「当前前缀 + 26 张系统表 + `migrations`」且真实存在的表
- `--force=1` 已安装时强制重装（幂等：已存在的表不重建、seeds 按唯一键判重、已存在的管理员不重置密码）
- 环境检测必过项未达标（如 PHP < 8.2、必需扩展缺失、`mysql_strict=true` 且 MySQL < `min_mysql`）时直接中止

### `php think freeadmin:node`
权限节点扫描与同步（读取控制器 `#[AuthNode]` 属性注解写入 `fa_auth_node`）。
- `-a, --app=admin` 仅扫描某应用，默认 `*` 全部应用
- `-l, --list=1` 只列库中节点，不扫描
- `-c, --clean=1` 扫描后物理删除已失效节点（`status=0`）

### `php think freeadmin:app`
新建业务应用（生成 `app/{name}/` 的 controller/view/model/middleware/route/layout 骨架，视图仍放在应用自身 `view` 目录）。
- `--name=shop` 必填，小写字母数字下划线
- `--title=商城` 应用中文名
- `--force=1` 目录已存在时补齐缺失文件

### `php think freeadmin:build`
CRUD 代码生成器，读表结构生成：控制器、模型、验证器、视图 HTML（`app/{app}/view/{controller}/`）、前端 JS（`public/static/js/{app}/{controller}.js`），完成后自动扫描并注册权限节点、清权限缓存。
- `--app=shop` 目标应用（默认 `admin`）
- `--table=fa_demo` 必填，含前缀表名
- `--controller=Demo` 大驼峰，默认由表名推导
- `--module=shop` `--title=演示`
- `--api=1` 同步生成 API 接口（`app/api/controller/{Controller}.php` + 验证器，自动进在线文档）
- `--soft=1` 软删除/回收站（默认按表中是否存在 `delete_time` 判定）
- `--page=1 --export=1 --import=0 --batch=1 --inline=0 --tab=0`；`--import=1` 生成 CSV/TXT/XLSX 导入页与方法（原生解析，主键存在则更新）
- `--force=1` 覆盖已存在文件

### `php think freeadmin:crontab`
定时任务执行器（读取 `fa_crontab`，按 cron 表达式执行到期任务并写入 `fa_crontab_log`）。
- 常驻轮询：`php think freeadmin:crontab`（默认 30 秒一轮，最小 10 秒）
- `--once=1` 只执行一轮后退出，适合交给系统 crontab 每分钟调用
- `--interval=30` 常驻轮询间隔（秒）
- 后台「系统管理 → 定时任务」维护表达式/开关/立即执行/执行日志

### `php think freeadmin:region`
省市区数据导入（`fa_region`，CSV 表头 `code,name,parent_code[,sort]`）。
- `--file=...` 指定 CSV，默认 `database/data/region.csv`
- `--truncate=1` 导入前清空 `fa_region`
- 后台「系统管理 → 区域数据」可维护；前端 `FA.region` 按 `data-fa-region` 自动绑定三级联动

---

## 七、权限与布局

- **注解**：控制器 `public` 方法上使用 PHP 属性注解 `#[AuthNode(title: '新增管理员', module: '管理员')]`；未加注解的方法视为公开方法（可按 `config/freeadmin.php` 的 `permission.log_unknown_node` 记录待登记提示）。
- **节点标识**：`app/controller/action` 全小写，例如 `admin/role/add`。
- **判定链**：`permission.allow` 白名单 → 超级管理员（`fa_admin.is_super=1`，后台与 API 统一放行，前端下发节点为 `["*"]`）→ 角色并集（`fa_admin_role` → `fa_role_node`），结果按 `admin_id + sign` 缓存 300 秒，改动权限即时清缓存。
- **菜单可见性**：`fa_menu.node_sign` 绑定节点，无权限的菜单与按钮自动不出现。
- **多布局**：`side_top`（顶部一级 + 左侧二级，默认）、`side`（仅侧边）、`top`（仅顶部）、`mixed`（混合），主题 `default/dark/blue/green`。
  偏好按管理员独立存储在 `fa_admin_pref`（`layout`、`theme`、`sidebar_theme`、`menu_collapse`、`tab_mode`、`extra`），
  保存时做白名单校验，非白名单值不入库；`/admin/layout/index` 为设置页，`/admin/layout/config` 读取当前配置。

### 7.1 登录页风格（7 份独立模板）

登录页内置 7 套风格，**每种风格是一份独立、自包含的模板**：`app/admin/view/login/{style}.html`。
模板内联了全部 HTML、CSS 与交互脚本，不引用任何公共样式表（连 `freeadmin.css` 与 Layui 都不加载），
因此改一套风格不会牵连其他风格，也可以单独拷贝某份模板到其他项目使用。

| 标识 | 名称 | 布局 | 观感要点 | 模板文件 |
| --- | --- | --- | --- | --- |
| `split` | 经典左右 | 左右 | 蓝色渐变品牌栏（大标题 + 卖点清单）+ 白色简洁表单，见下方 v4 记录 | `login/split.html` |
| `center` | 极简居中 | 居中 | 浅色网格底 + 单张 424px 卡片，品牌字标 + 实心深色按钮 | `login/center.html` |
| `tech` | 科技风 | 左右 | 深空网格 + 霓虹青蓝 + 玻璃卡片，能力项 `01-04` 编号 | `login/tech.html` |
| `corp` | 企业风 | 左右 | 商务深蓝 + 衬线标题 + 直角卡片，强调分级授权与留痕 | `login/corp.html` |
| `warm` | 温馨风 | 居中 | 奶油底色 + 暖橙光斑 + 26px 大圆角，日出图标 | `login/warm.html` |
| `cute` | 可爱风 | 居中 | 马卡龙底色 + 内联 SVG 吉祥物 + 漂浮气泡（尊重减少动效） | `login/cute.html` |
| `bigtech` | 大型科技企业风 | 左右 | 极光背景 + 玻璃拟态 + 渐变巨标题 + 能力网格 | `login/bigtech.html` |

**内容只写公开信息**：品牌名、一句产品定位、安全与合规类能力词（身份核验、访问控制、操作审计、加密传输等），
不写数据表数量、权限节点数、检测项等内部实现细节。文案来自 `config/freeadmin.php` 的 `admin.login_material`，
支持 `{site}` / `{version}` / `{year}` 占位符，由 `LoginThemeService::material()` 递归替换。

**统一的交互契约**（7 份模板各自内联实现，行为一致）：前端校验 → `POST /admin/login/dologin`（带 `__token__`）→
成功跳转 `freeadmin.admin.home_url`；验证码走 `/admin/login/captcha`，`login_captcha` 开关决定模板是否输出验证码行；
含密码明文切换、记住账号（`localStorage` 回填）、忘记密码提示（联系管理员）、轻提示条、按钮防重复提交与网络异常提示。

**取值优先级**：`?style=xxx`（仅预览开关开启时有效，且必须命中白名单）→ `.env` 的 `[ADMIN] LOGIN_STYLE` → `config` 的 `login_style_default`。
空值、未登记值、路径穿越（如 `?style=../split`）一律回落默认风格；对应模板文件缺失时再回落 `split`（`LoginThemeService::template()`），不会 500。

```ini
# .env
[ADMIN]
LOGIN_STYLE = split         # 上表 7 个标识之一
LOGIN_STYLE_PREVIEW = true  # 允许 ?style= 临时预览；生产环境建议 false
```

**职责划分**

| 文件 | 职责 |
| --- | --- |
| `app/common/service/LoginThemeService.php` | 白名单校验、回落、`?style=` 预览、素材装配、模板定位 |
| `app/admin/controller/Login.php` | `index()` 取风格与素材，渲染 `login/{style}.html` 并 assign `m_*` / `site_*` |
| `app/admin/view/login/{style}.html` | 7 份独立模板：结构 + 内联样式 + 内联交互，互不共享 |
| `config/freeadmin.php` → `admin.login_style_*`、`admin.login_material` | 风格清单、展示信息、每套公开文案 |

**新增一套风格只需两步**：

1. `config/freeadmin.php` 的 `admin.login_style_list` 追加标识，并在 `admin.login_style_meta` 补 `name/layout/desc`；
2. 复制 `app/admin/view/login/split.html` 为 `{标识}.html` 改配色与排版，再到 `admin.login_material` 补一份文案。

**自适应**：`split/tech/corp/bigtech` 在 `≤900~1080px` 收起品牌区、表单居中满宽；`center/warm/cute` 在 `≤480px` 变为整屏卡片；
系统开启「减少动态效果」时 `cute` 的漂浮动画停用。登录页不依赖 `freeadmin.css`（仅锁屏页等仍在使用）。

## 八、前端统一封装（Layui 二次封装 `FA`）

`public/static/js/freeadmin.js` 装配全局 `FA`，模块文件均为 AMD：

| 组件 | 说明 |
| --- | --- |
| `FA.request` | 统一 AJAX：自动带 `X-CSRF-TOKEN`、`__token__`、会话失效跳登录、`code!=0` 统一提示 |
| `FA.table` | 表格封装：列表/检索/排序/分页/批量删除/行内编辑/导出，自动按节点渲染操作按钮 |
| `FA.form` | 表单封装：取值/赋值/校验/提交/防重复提交 |
| `FA.modal` | 弹窗封装：`open/page/confirm/msg/tips`，兼容 iframe 与页面级弹窗 |
| `FA.upload` | 上传封装：分片参数、图片/附件模式、回填路径、失败提示 |
| `FA.dict` | 字典：`FA.dict.render/select/value/text`，走 `/admin/dict/data` 并本地缓存 |
| `FA.tree` | 树：菜单树/节点树渲染与勾选（原生递归，无第三方树插件） |
| `FA.layout` | 布局：4 套布局的侧栏/顶部导航、多标签页、主题切换、锁屏 |
| `FA.auth` | 权限：`data-auth="admin/role/add"` 元素按当前节点集合自动显隐，超管为 `*` 全放行 |
| `FA.region` | 省市区三级联动：扫描 `[data-fa-region]`，按 `admin/region/children` 懒加载，输出 `province/city/district` 三个下拉 |
| `FA.markdown` | Markdown 编辑器：扫描 `textarea[data-markdown]`，工具栏 + 实时预览，渲染与 PHP `MarkdownService` 同口径 |

入口脚本 `public/static/js/main.js` 完成 RequireJS `paths/shim` 与 `FA` 模块注册；页面脚本按控制器放在 `public/static/js/{app}/{controller}.js`。

## 九、API 应用

- 路由：`/api/v1/{controller}/{action}`，`config/route.php` 开启 `url_route_must`，未登记地址统一 JSON 404，屏蔽 `/api/{controller}/{action}` 旁路。
- 中间件顺序：`CrossDomain`（跨域）→ `ApiLog`（接口日志）→ `RateLimit`（限流）→ `ApiCrypt`（加解密/签名/防重放）→ `SensitiveFilter`（敏感词）→ `ApiAuth`（Token）。
- 安全：
  - Token：`access_token`（7200s）+ `refresh_token`（604800s），`fa_api_token` 存储、注销即失效；Token 绑定管理员时接口走 RBAC 校验（`needNode('api/user/list')`）。
  - 报文加密：AES-256-CBC，`{"encrypt":"..."}` 结构；响应可用请求头 `X-Encrypt: 1` 返回密文。
  - 签名：HMAC-SHA256，签名串 `METHOD\nPATH\nTIMESTAMP\nNONCE\nBODY`，请求头 `X-Client-Id / X-Timestamp / X-Nonce / X-Sign`。
  - 防重放：`timestamp` 允许偏差 300s，`nonce` 600s 内去重。
  - 白名单：`api.crypt_whitelist`（免加解密）、`api.auth_whitelist`（免 Token）；`debug_plain` + `ip_whitelist` 控制本机明文联调。
- 在线文档：`/api/v1/doc/index` 页面（`app/api/view/doc.html`），元数据来自 `#[ApiDoc]` 注解 + `/api/v1/doc/data`，支持在线调试并回显真实请求报文与 curl 命令。
- 返回格式：明文 `{"code":0,"msg":"成功","data":{}}`；加密模式外层 `{"code":0,"msg":"成功","encrypt":"..."}`，`encrypt` 解密后为业务 `data` 的 JSON 明文（外层 `code`/`msg` 恒为明文，便于客户端先判状态再解密）。

## 十、安全规则落地

- **表单令牌**：`FormToken` 中间件校验 `__token__`（框架令牌 + 同一表单 `duplicate_period=3` 秒防重复提交），页面通过 `meta[name="fa-csrf-token"]` 下发。
- **上传三重校验**：后缀白名单/黑名单（`forbid_ext` 拦截 php/phtml/exe/sh 等）、真实 MIME 白名单、`realpath` 目录穿越校验；目录段非法直接拒绝，文件名随机化，落盘 `public/storage/uploads/{app}/{module}/{Ymd}/`，记录 `fa_upload`。
- **登录防爆破**：连续失败 5 次锁定 1800 秒（`fa_admin.login_fail / lock_until`），支持管理员解锁；登录验证码可在「系统配置 → 系统参数」开关。
- **同账号踢下线**：登录写入 `fa_admin.login_token`，`AdminAuth` 每次请求比对；`login_single=1` 时新登录顶掉旧会话，管理员列表支持单行/批量「强制下线」，禁用与重置密码即时清空令牌。
- **接口限流**：`RateLimit` 中间件按 IP + 节点在时间窗口内计数（`api_rate_limit / api_rate_max / api_rate_window`），超限返回限流错误。
- **敏感词过滤**：`SensitiveFilter` 中间件检查后台 POST 与 API 请求体，`sensitive_mode=block` 拒绝提交、`replace` 替换为 `sensitive_replace`；词库在「系统管理 → 敏感词库」维护，支持批量导入。
- **数据权限**：`fa_dept` 部门树 + `fa_role.data_scope`（全部/本部门/本部门及下级/仅本人/自定义），列表查询由 `DataScopeService` 自动拼接过滤条件。
- **数据库备份**：`BackupService` 导出结构与数据到 `runtime/backup`（不对外暴露），后台鉴权下载/还原；还原上限 128MB，文件锁互斥，`0x` 十六进制保留二进制字段。
- **权限拦截**：`Permission` 中间件对所有非白名单节点校验，未授权返回 `code=403`。
- **敏感数据**：操作日志参数脱敏字段（`password`、`client_secret`、`sign`、`token` 等）；配置项敏感值用 `security.master_key` 二次加密入库；密钥只存 `.env`，禁止写库明文。
- **回收站**：软删除快照进 `fa_trash`，可恢复（按列类型还原）与彻底删除，可恢复表由 `config/freeadmin.php` 的 `trash.tables` 白名单限制。

## 十一、自检结果

| 轮次 | 覆盖范围 | 结果 |
| --- | --- | --- |
| 第一轮 HTTP 自测 | 登录与安全、RBAC 读、4 套布局切换与持久化、系统内置模块（配置/字典/上传三重校验/回收站）、CRUD 业务应用（新建应用 + 生成代码后的增删改查/状态/导出）、API（Token/加密/签名/防重放/跨域/日志） | 74 项通过，0 失败 |
| 第二轮 HTTP 自测 | RBAC 写流程（角色→授权→子账号→即时失效→禁用/解锁/重置密码→回收站还原→彻底删除）、菜单与字典 CRUD、布局偏好与非法值回落、个人中心、锁屏、令牌刷新与注销、在线调试、改密回滚 | 73 项通过，0 失败 |
| 命令行自检 | `freeadmin:app` 新建应用、`freeadmin:build`（含 `--api=1`）生成 9 文件并注册节点、`freeadmin:install` 全新库初始化、`freeadmin:node --clean=1`（当前 86 个节点，0 失效） | 通过 |
| 交付前链路抽检（清理测试产物后复跑） | 登录页令牌、登录、框架页、8 个只读接口、5 个静态资源、接口文档页、API 登录/签名/RBAC/文档元数据、加密往返、伪造签名拒绝 | 22 项通过，0 失败 |
| 在线安装全流程（切临时表前缀 `zfa_` 后从零安装） | 未安装拦截（页面 302 / 后台 AJAX 4001 / API 4001）、向导页与环境检测（必过项全达标）、`dbtest`、错误令牌拒绝、执行安装（17 张系统表 + 86 节点 + 56 菜单 + seeds）、安装锁与 `.env` 回写、新站点登录→控制台→字典接口、原库表未被改动 | 38 项通过，0 失败 |
| 安装拦截与后台回归（既有 `fa_` 库） | 已安装拒绝重装（4002）、`/install` 展示锁定、`/install/env` 26 项检测、登录链路与验证码、13 个后台页面、12 个数据接口、接口文档页、菜单无重复无孤儿、节点数量、安装锁删除后自愈 | 38 项通过，0 失败 |
| 严格模式（`mysql_strict=true`） | MySQL 5.7.38 计为必过项未达标 → `dbtest` 不通过、强制安装返回「环境检测未通过：MySQL 版本」、不建表不写锁 | 通过 |
| 首次部署（临时移除 `.env`） | `GET /` 与后台页 302 到 `/install`、AJAX/API 返回 4001、向导页无异常且环境检测正常、`.env` 不存在时提示可自动创建、无令牌拒绝安装、测试后 `.env` MD5 一致且安装锁自愈 | 16 项通过，0 失败 |
| 命令行幂等 | `freeadmin:install --force=1` 复跑：`.env` MD5 前后一致（18 张表无重建）、`fa_menu：新增 0 条`（目录型菜单按 `pid + title` 判重） | 通过 |
| 登录页 7 套风格 | 每套风格的页面 200、`body` 类名与皮肤地址对应、左侧素材区按布局显隐、标语行与素材一致、标题与占位符已替换、无残留模板标签；8 个 CSS 静态资源可用；风格白名单/回落/路径穿越/预览开关双向；素材 meta与布局映射；改 `.env` 后默认风格即时生效（测试后已原值还原）；开关图形验证码两种登录链路（错密码/错验证码拒绝、正确登录进首页、退出） | 185 项通过，0 失败 |
| 登录页视觉核验（浏览器实拍） | 7 套风格截图对比，皮肤均生效且无控制台报错/资源 404；发现并已修复：输入框前置图标与占位文字重叠（改为 `--lg-icon-zone` 同源）、split 素材左侧栏徽标与大标题重复 | 通过 |
| SQL 安装与重装入口（同库隔离，测试前缀 `qa_` / `xg_`） | 两份 SQL 交付件与幂等语句；脚本直导 131 条语句得 18 张表（数据量与 seeds 一致）；`splitStatements` 不再把 UTF-8 注释切进语句；`importSql` 前缀改写（列名与数据不受影响）；`dropSystemTables` 白名单精确删表；向导 SQL 模式安装→ 4002 拒重装→已安装块统计 19/17；`reinstall` 开关默认关闭不露入口，开启后四道闸门（错令牌 403 / 错确认串 422 均不删表 / `RESET` 删 18 张）；对照业务表 `qa_my_business` 全程保留；命令行 `--reset=1` 缺 `--yes=1` 拒绝、`--reset=1 --yes=1 --mode=sql` 成功；两种建表方式初始化数据量一致；测试后 `.env`/`config` 逐字节还原，线上 `fa_` 18 张表与数据未动 | 92 项通过，0 失败 |
| 登录页 7 份独立模板（拆分为 `login/{style}.html`） | 7 个标识逐一渲染：HTTP 200、`data-style` 对应、表单/令牌/账号密码字段齐全、接口地址正确、无外部 CSS/JS 依赖、内联样式唯一、模板变量全部解析、无内部指标文案、风格特征齐全；预览参数生效与非法值回落；真实会话 + 验证码登录成功并进入后台 | 107 项通过，0 失败 |
| 扩展功能全链路（第十二条 14 项，临时前缀 `zt_` 安装） | 登录与表单令牌、10 个新模块页面与 AJAX 列表、部门树、区域三级联动（临时市/区增删 + `FA.region` 组件）、数据权限（本部门仅见自己）、站内消息（未读提醒/详情 Markdown 渲染 + XSS 转义/全部已读/收发箱）、敏感词 block 拦截与删除后放行、短信 log 驱动与日志、邮件 log 回退与 SMTP 失败提示、定时任务（next_run/立即执行/执行日志/停用）、上传（公开访问/删除）、数据库备份（创建/落盘/下载/还原/列表/删除）、同账号踢下线、未登录 401、接口限流打满 429（响应头完整） | 85 项通过，0 失败 |

> 本轮自测发现并修复 4 处真实缺陷：`fa_table_exists` 与 `TrashService` 硬编码 `fa_` 前缀（自定义前缀下回收站与上传删除失效）；上传删除顺序错误导致「上传记录不存在」；`UploadService::remove` 未按记录存储驱动删除文件（OSS 场景）；`BackupService` 在多应用模式下将备份写入 `runtime/admin/backup`（现固定项目 `runtime/backup`，与命令行/文档一致）。测后已 drop 临时表、还原 `.env` 并清空 `runtime`，交付状态仍为未安装。
>
> 用户反馈修复（补充）：登录页验证码「看不全、看不清」——`Captcha` 将内置 5 号字体放大 4 倍（36×60）超出 44px 画布，纵向被裁 1/3 且字宽超过 4 字间距导致重叠，前端 `object-fit: cover` 又二次裁切；现改为 108×44 画布、字形 18×30 逐像素放大（实心锐利不空心），7 套登录模板统一 `108×44` + `object-fit: fill` 与画布 1:1 显示。

## 十二、扩展功能（原需求标注「不实现」，现已全部落地）

需求文档第十二条列出的 14 项，当前版本均已实现并验证，入口与开关如下：

| 功能 | 后台入口 / 命令 | 说明 |
| --- | --- | --- |
| 部门管理 | 权限管理 → 部门管理 | `fa_dept` 树结构（`pid/path`），支持新增/编辑/删除/状态/排序 |
| 数据权限 | 角色表单「数据范围」 | `fa_role.data_scope`：全部/本部门/本部门及下级/仅本人/自定义；`DataScopeService` 自动拼接列表查询条件 |
| 省市区三级联动 | 系统管理 → 区域数据；`php think freeadmin:region` | `fa_region` + `FA.region` 组件（`data-fa-region`），按需懒加载子级，支持 CSV 全量导入与后台维护 |
| 站内消息 | 消息中心 → 我的消息 / 发送消息；顶栏未读数 | `fa_message` 收件箱/发件箱、已读/全部已读/删除，发送支持指定接收管理员 |
| 短信 | 系统配置 → 短信设置；消息中心 → 短信记录 | 驱动 `log`（调试）/ `aliyun`（原生签名请求），含发送日志、测试发送 |
| 邮件 | 系统配置 → 邮件设置；消息中心 → 邮件记录 | 原生 SMTP（ssl/tls/none）实现，含发送日志、测试发送 |
| 定时任务 | 系统管理 → 定时任务；`php think freeadmin:crontab` | `fa_crontab` + `fa_crontab_log`，cron 表达式、开关、立即执行、执行日志；常驻轮询或系统 crontab 调度 |
| 接口限流 | 系统配置 → 接口设置 | `RateLimit` 中间件按 IP + 节点计数（文件缓存），`api_rate_limit / api_rate_max / api_rate_window` 可调 |
| 敏感词过滤 | 系统管理 → 敏感词库；系统配置 → 安全设置 | `SensitiveFilter` 中间件拦截后台提交与 API 请求体；`block` 拒绝 / `replace` 替换；词库支持批量导入 |
| OSS 对象存储 | 系统配置 → 存储设置 | `StorageService` 驱动本地/阿里云 OSS（原生 V1 签名），上传服务自动切换 |
| Excel 导入 | CRUD 生成器 `--import=1` | 生成导入页与 `import` 方法，`app/common/library/excel/Excel` 原生解析 CSV/TXT/XLSX，支持模板下载、主键存在则更新 |
| Markdown 编辑器 | 表单 `editor` 组件；消息发送页 | `FA.markdown` 工具栏 + 实时预览，PHP `MarkdownService` 与前端同口径安全渲染（转义优先，拦截脚本与危险链接） |
| 数据库备份还原 | 系统管理 → 数据备份 | `BackupService` 导出结构与数据到 `runtime/backup`，支持下载、还原（128MB 上限、文件锁互斥）、删除 |
| 同账号踢下线 | 系统配置 → 安全设置；管理员列表「强制下线」 | 登录写入 `fa_admin.login_token`，`AdminAuth` 逐请求校验；新登录顶掉旧会话，禁用/重置密码/强踢即时失效 |

> 以上功能的权限节点由 `#[AuthNode]` 注解扫描注册，菜单见 `database/seeds/menu.php`，
> 配置项分组见 `database/seeds/config_group.php` / `config.php`；安装后无需额外操作，菜单与配置页直接可用。

## 十三、常见问题

1. **打开域名报 404 / 无法加载静态资源**：Web 站点根目录未指向 `public/`；Nginx 需 `try_files $uri /index.php$is_args$args;`，Apache 由 `public/.htaccess` 伪静态。
2. **`AES_KEY` 长度错误**：必须 32 字节；直接执行 `php think freeadmin:install` 会自动生成缺失密钥并回写 `.env`。
3. **改了控制器注解但按钮没出现**：执行 `php think freeadmin:node` 扫描节点，再到角色授权；缓存 300 秒，可 `php think clear` 或点后台「清理缓存」。
4. **接口返回 4011/签名无效**：检查 `X-Timestamp` 与服务器时差（>300s 会被拒）、签名串里的 `PATH` 必须含 `/api/v1` 前缀且不含 query、`X-Sign` 使用**加密后**的请求体计算。
5. **上传目录无权限**：确保 `public/storage` 与 `runtime` 可写；框架启动时由 `app/AppService.php` 自动补建目录。
6. **打开后台被跳到 `/install`**：未检测到安装状态。确认 `runtime/install.lock` 存在且 `runtime` 可写（锁会被 Web 用户删除或写入失败时反复跳转），
   并核对 `.env` 的数据库配置可连通、系统表存在；锁丢失时只要库内有 `{prefix}admin` 表且存在超管就会自动补回（反之，库被清空后删锁才是真的回到未安装）。
7. **环境检测某项不通过**：逐项看表格里的「要求 / 当前值 / 提示」；必需扩展未加载需修改 `php.ini` 的 `extension=` 行后重启 PHP；
   目录不可写按提示 `chmod`/修改所有者；可临时将 `install.check` 对应分组置 `false` 跳过该类检测（不建议关扩展检测）。
8. **提示 MySQL 版本不足**：需求基线为 8.0。默认 `mysql_strict=false`（兼容模式）仅警告不阻断，可直接继续；
   若需严格拦截将 `install.mysql_strict` 改为 `true`；已按 5.7 兼容实现，但不建议依赖 8.0 专属特性。
9. **需要重新安装**：先备份数据，再走 4.3 的两条入口之一——`php think freeadmin:install --reset=1 --yes=1 [--mode=sql]`，
   或将 `install.reinstall` 置 `true` 后在 `/install` 页输入确认串 `RESET` 清空重装（两者都只删本框架前缀的系统表，不动同库其他表）。
   **仅删除 `runtime/install.lock` 无效**：库内仍有超管时，安装状态探测会自动补写安装锁。只想保留数据补齐缺失项用 `--force=1`；
   不想开放在线入口将 `freeadmin.install.enable` 置 `false`。
10. **改了 `.env` 的 `LOGIN_STYLE` 登录页不变**：确认写在 `[ADMIN]` 段且值为 7 个标识之一（空值/非法值回落默认风格）；
    PHP 以 fpm/Swoole 常驻时需重载（内置 `php -S` 每个请求重读，无需处理）；若页面带 `?style=` 则是预览风格在起作用，去掉参数即可。
11. **新增风格后仍显示旧页面**：模板文件名必须与标识一致（`app/admin/view/login/{标识}.html`），且标识已登记到 `admin.login_style_list`；
    模板缺失时会静默回落默认风格/`split`，不会报错，所以「样式没变」先看模板文件是否建对。
12. **定时任务不执行**：需要有人驱动执行器。常驻网关 `php think freeadmin:crontab`（可交给 supervisor/systemd），
    或系统 crontab 每分钟调 `php think freeadmin:crontab --once=1`；任务开关与 cron 表达式在「系统管理 → 定时任务」维护。
13. **备份文件在哪里**：`runtime/backup/fa_backup_*.sql`，目录不对外暴露，下载走后台鉴权接口；还原上限 128MB，
    还原会覆盖同表数据，操作前建议先创建一份新备份。
14. **上传到 OSS 后地址不对**：在「系统配置 → 存储设置」选 `oss` 并填 Endpoint/Bucket/AccessKey/域名（`oss_domain` 留空则用 Bucket 默认域名）；
    `oss_prefix` 是对象目录，修改前先确认 Bucket 读写权限。

## 十四、界面美化与体验修复记录（v2）

> 作者：赵建闯　邮箱：ansuxinkf@163.com

本轮针对「后台页面不够美观、页面 404、按钮点击无效果、控制台菜单错位」等问题完成以下修复与升级：

| 问题 / 内容 | 修复与升级说明 |
| --- | --- |
| 菜单 URL 双前缀导致全站 404 | `MenuService::buildUrl` 兼容种子 URL 已带应用前缀，后台 23 个菜单全部 200，「控制台」不再落到管理员列表页 |
| 自定义按钮点击无效果 | `FA.util.extend` 仅支持两参，`fa.table.tool()` 改为嵌套两次合并，`handler/config` 不再丢失；行按钮统一中文文案，实测重置密码弹窗正常打开 |
| 时间字段显示 1970-01-01 | `fa_time` 助手改为 `mixed`，字符串日期与时间戳均可正确格式化（相关调用同步去 `(int)` 强转） |
| 后台视觉全面美化 | `freeadmin.css` 新增「视觉升级层 v2」：全新设计令牌与四套主题配色；侧栏深色渐变 + 胶囊菜单；顶栏渐变；玻璃感页头；胶囊标签页；卡片 / 统计卡圆角多层阴影；按钮渐变与悬浮动效；表格与表头现代化；表单聚焦光晕；弹窗 / 分页圆角；顶部菜单选中下划线统一为主色 |
| 图标与细节修复 | 角色统计卡图标 `layui-icon-userface` 不存在改为 `layui-icon-group`；新增站点 `favicon.svg` 并在全部模板挂载，控制台资源 404 清零；操作列宽度调整（管理员 500 / 菜单 240），按钮不再被裁切 |
| 作者信息 | 全部布局模板（side / side_top / mixed / top）、登录页 8 份模板、页面框架与首页模板均加入作者注释、`meta author/contact` 与页面可见署名（侧栏底部 / 登录页页脚）；CSS/JS 文件头注释同步标注作者与邮箱 |
| 兼容与回归 | 四种布局（side / side_top / top / mixed）浏览器实测：菜单渲染正常、作者信息可见、控制台零 JS 报错；PHP 全库语法检查通过；测试后已 drop 临时表、还原 `.env`、清理 `runtime`，交付状态仍为「未安装」 |

> 说明：右下角绿色耗时角标来自 `topthink/think-trace`，仅在 `.env` 的 `APP_DEBUG=true` 时出现，接口文档在线调试需要该开关；生产环境将 `APP_DEBUG` 设为 `false` 即自动消失。
## 十五、界面精修与功能补齐记录（v3）

> 作者：赵建闯　邮箱：ansuxinkf@163.com

本轮针对「控件不够大气、按钮与列表遮挡、标签页数量需可设置、找不到 CRUD 生成入口」完成以下升级：

### 1. 表单控件与按钮视觉升级（freeadmin.css「视觉升级层 v3」）

| 内容 | 升级说明 |
| --- | --- |
| 输入框 / 下拉框 / 文本域 | 统一 40px 高、10px 圆角、浅灰蓝底 `#fbfcff`；聚焦主色边框 + 3px 光晕，视觉更「高档」 |
| 下拉面板 | 12px 圆角浮层、投影加深、选项圆角悬停，选中项主色渐变 + 白字 |
| 日期选择面板 | 圆角浮层与外阴影统一，与下拉风格一致 |
| 按钮体系 | 三级尺寸（38 / 33 / 26px）与圆角（10 / 9 / 7px）；主按钮渐变、悬停上浮提亮 |
| 表格行内按钮 | 改为浅底彩字样式（主色 / 红 / 橙 / 灰各自配色），悬停实底白字，告别花哨色块堆砌 |
| 表格与分页 | 单元格 46px 行高、表头 44px 加字距、分页按钮 32px 圆角，列表更「大气」 |

### 2. 遮挡问题修复

- **操作列按钮被「…」截断**：`fa.table.js` 新增 `estimateOperateWidth`，按各按钮文案与图标自动估算操作列宽度，
  与手填 `operateWidth` 取大者，17 个后台列表页全部免截断（管理员 5 按钮实测 434px 完整显示）；
- **弹窗底部按钮被裁切**：`FA.modal.open` 弹窗由 920×86% 调整为 980×90%；表单页操作栏 `.fa-form-action`
  改为 `position: sticky` 吸底（白底 + 上阴影），长表单滚动时「保存 / 重置」始终可见；
- **操作列压住数据列**：管理员列表 `operateWidth` 由 500 收窄为自适应 434px，固定列占用空间随之减少。

### 3. 标签页数量可手动设置

- 布局设置页（个人中心 → 布局设置）新增「标签页上限」下拉（5 / 8 / 10 / 15 / 20 / 30），保存后立即生效；
- 存储于 `fa_admin_pref.extra` JSON（键 `tab_max`），每管理员独立，范围 1-30，非法值回落系统默认；
- 读取链路：`LayoutService::of()` → `BaseAdminController::render()` 注入布局模板 → `FA_LAYOUT.tab_max`
  → `fa.layout.js` 的 `tabMax` 限流逻辑（超限自动关闭最早标签）。

### 4. CRUD 代码生成可视化入口

- **入口**：系统管理 → 代码生成（`/admin/build/index`，控制器 `app/admin/controller/Build.php`，菜单种子 sort 74）；
- **表清单**：`SHOW TABLE STATUS` 枚举当前库全部表（自动隐藏系统表，可一键显示），展示行数、推导控制器名、
  已生成标记（控制器文件存在即标注）；
- **生成弹窗**：可视化配置目标应用 / 控制器名 / 模块名称 / 分组，勾选分页、导出、批量、导入、API、行内编辑、
  表单 Tab、覆盖等选项，提交后台通过 `console->call('freeadmin:build')` 执行命令；
- **结果展示**：深色终端风格输出窗口直接展示生成文件清单、节点扫描结果与下一步指引；
- 命令行等价：`php think freeadmin:build --table=fa_demo --title=演示`（详见第十四章前文与生成器注释）。

### 5. 已安装环境升级：菜单增量同步

安装种子只在全新安装时执行，已安装环境升级代码后新增菜单不会自动出现，执行一次即可补齐：

```bash
php think freeadmin:menu             # 增量补插 seeds/menu.php 中缺失的菜单，并扫描权限节点
php think freeadmin:menu --dry=1     # 仅预览将新增的条数，不写库
php think freeadmin:menu --nodes=0   # 只同步菜单，不扫描节点
```

- 幂等设计：有 `node_sign` 的菜单按「node_sign + 标题」判重，目录按「父级 + 标题」判重，重复执行不会产生重复菜单；
- 命令自动分配主键，不依赖固定 id；同步后刷新后台页面即可看到新菜单；
- SQL 安装文件 `database/sql/freeadmin.sql` 已同步内置「代码生成」菜单（id 96-98），全新安装无需执行上述命令。

> 回归验证：php -l 全库 193 个文件通过；浏览器实测列表 / 弹窗 / 布局设置 / 代码生成页零 JS 报错；
> 实测生成 crontab_log 七个文件后已清理，存量库菜单同步命令实测「首跑新增 95 条 / 二跑 0 条」幂等，
> 交付状态保持「未安装」。

## 十六、布局重制与登录页焕新记录（v4）

> 作者：赵建闯　邮箱：ansuxinkf@163.com

本轮针对「菜单布局要像主流企业后台」「登录页要简洁大气」完成以下升级：

### 1. side_top 布局重制（顶部一级 + 左侧二级）并设为默认

| 区域 | 重制说明 |
| --- | --- |
| 左侧栏 | 全高深色侧栏：顶部 Logo 区（渐变徽标 + 站点名 + 「ThinkPHP · Layui」副标）、中部二级菜单（圆角块 + 主色实底选中）、底部版本与作者信息 |
| 顶栏 | 白色顶栏（60px）：折叠按钮 + 一级菜单纯文字横排（选中项主色加粗 + 2px 下划线）+ 右侧工具区（主页 / 站内消息 / 刷新 / 全屏 / 深浅配色胶囊 / 布局设置 / 用户下拉） |
| 交互 | `#fa-home-tool` 一键回到控制台；`#fa-theme-toggle` 胶囊即时切换 default/dark 并静默写入 `fa_admin_pref.theme`；折叠时侧栏整体收起 |
| 默认化 | `config/freeadmin.php` 的 `admin.default_layout` 改为 `side_top`；布局设置页「恢复默认」文案与控制台「当前布局」名称同步 |
| 兼容 | 其余三套布局（side / top / mixed）样式与行为不受影响；移动端 ≤1024px 侧栏覆盖内容、`top:0` 全高显示 |

### 2. split 登录页重做（蓝色品牌栏 + 简洁表单）

- 左栏 46%：蓝色渐变（`#3d7bff → #2f6bff → #1d4ed8`）+ 圆点纹理与光圈装饰；左上徽标 + 站点名 + 「THINKPHP · LAYUI」；中部大标题（`m_headline`）、说明（`m_slogan`）与 3 条卖点勾选清单（`m_features`）；左下版本号与版权；
- 右栏：`m_title` / `m_sub` 标题区 + 浅蓝提示条（`m_notice`，默认提示初始账号密码）+ 带前置图标的账号/密码输入框 + 验证码行（按 `login_captcha` 开关输出）+ 记住账号 / 忘记密码 + 蓝色渐变全宽登录按钮 + 页脚版权/ICP/作者；
- 交互契约不变：`POST /admin/login/dologin`（带 `__token__`）、验证码 `GET /admin/login/captcha`、密码明文切换、`localStorage` 记住账号、防重复提交、轻提示；
- 默认文案（`login_material.split`）同步为参考图口径：大标题「让后台管理，更简单一点」+ 三条卖点 + 初始账号提示。

### 3. 全量作者注释

- 对 app / config / database / extend / public 下全部自有 `.php`、`.html`、`.js`、`.css`、`.sql` 文件统一写入作者注释（赵建闯 / ansuxinkf@163.com），幂等脚本按「文件已含邮箱则跳过」执行；
- 本次新增 274 个文件头注释，另有 29 个既有文件（模板 / 样式 / 脚本）原本已带作者信息，复核后未重复写入。

> 回归验证：`zt_` 前缀临时安装后浏览器实测——登录页（无验证码/带验证码两种链路）、side_top 控制台、分组切换、标签页打开、布局设置页均正常且控制台零 JS 报错；`php -l` 全库 195 个 PHP 文件通过；
> 测试后已 drop 临时表（含安装过程产生的 `fa_` 临时表，库恢复 0 表）、还原 `.env`（MD5 一致）、清空 `runtime` 并恢复 `.gitkeep`，交付状态保持「未安装」。

## 十七、顶部导航与标签页细化（v5）

> 作者：赵建闯　邮箱：ansuxinkf@163.com

本轮针对「顶部导航要跟 EasyAdmin8 一致」「控制台只做标签不做菜单」「标签样式可配置」完成以下调整：

### 1. 顶部一级菜单 EasyAdmin8 化（仅 side_top）

- 选中态从「下划线 + 加粗」改为「整块浅蓝底 + 主色蓝字 + 8px 圆角」，高度 40px 在 60px 顶栏内垂直居中；
- 隐藏三项装饰：layui 下拉箭头（`.layui-nav-more`）、底部滑动线（`.layui-nav-bar` 与 `li.layui-this:after`）、下拉面板（`.layui-nav-child` 强制不展示）；点击一级菜单只切换侧栏分组，不再弹出下拉；
- 高亮互斥：`switchGroup()` 切换前先清除其它一级项选中，任何时刻仅一个分组高亮；初始化默认选中第一个一级菜单，后台首页标签激活时保持当前分组高亮（`syncActive()` 对首页地址做特判，不再清空顶部选中）。

### 2. 控制台移出一级菜单，「后台首页」作为固定标签

- `LayoutService::topMenus()` 过滤 `admin/index/console` 节点（按 `node_sign` / URL 双条件判断），侧栏菜单树不受影响；
- 标签栏首位固定标签由「控制台」更名为「后台首页」（`homeTab()`、框架页首帧标签、关闭提示、顶栏主页按钮标题同步）；
- `FA_LAYOUT.home` 仍指向 `admin/index/console`，登录后默认打开的页面不变。

### 3. 标签页外观可在后台设置（每个管理员独立）

- 布局设置页「其它偏好」新增两个开关：**标签页圆角**（圆角胶囊 / 直角）、**标签页图标**（显示 / 隐藏菜单图标）；
- 存储于 `fa_admin_pref.extra`（键 `tab_radius` / `tab_icon`，0/1 两态），系统默认值在 `config/freeadmin.php` 的 `admin.default_tab_radius` / `default_tab_icon`；
- 读取链路：`LayoutService::of()` → `BaseAdminController::render()` 注入四套布局模板的 `FA_LAYOUT.tab_radius` / `tab_icon` → `fa.layout.js` 渲染时给 `#fa-tabs` 加 `fa-tabs-flat`（直角）并在 `tabHtml()` 中控制图标输出；保存后整页刷新立即生效。

> 回归验证：`zt_` 前缀临时安装后浏览器实测——顶部菜单无「控制台」且首项默认高亮、点击第二个分组高亮互斥并切换侧栏、箭头/下拉/下划线均不显示；标签首位为「后台首页」，打开侧栏页面/切换分组/回到首页标签时顶部高亮联动正确；布局设置关闭圆角与图标后保存，`FA_LAYOUT.tab_radius=0/tab_icon=0`、`#fa-tabs.fa-tabs-flat`、标签圆角 0px 且无图标，重新开启后恢复 999px 胶囊 + 图标，全程零 JS 报错；
> 测试后已 drop 临时表（`zt_` 与安装过程产生的 `fa_` 表共 54 张，库恢复 0 表）、还原 `.env`（MD5 一致）、清空 `runtime` 并恢复 `.gitkeep`，临时脚本与截图全部删除，交付状态保持「未安装」。

## 十八、品牌 Logo 与 favicon（v6）

> 作者：赵建闯　邮箱：ansuxinkf@163.com

按提供的品牌图接入系统标识：

### 1. 资源文件

- `public/static/img/logo-mark.png`：从品牌图裁切并去底得到的透明标志（512×512，深蓝 F + 青色代码横条），用于徽标展示；
- `public/static/favicon.png`：64×64 白底圆角站点图标（由标志合成），全部模板 `<link rel="icon">` 由 `favicon.svg` 切换为 `favicon.png`（旧 `favicon.svg` 已删除）。

### 2. 后台布局徽标

- 未配置站点 Logo 时自动回退内置标志：`side_top` 侧栏 34px 白底徽标（图 26px）；`side` / `top` / `mixed` 的 `.fa-logo` 内新增 `.fa-logo-mark` 白底 28px 圆角块（图 24px）；
- 系统设置上传 `site_logo` 后仍优先使用自定义图片（四套布局同步生效）。

### 3. 登录页

- split 风格左栏品牌徽标、移动端徽标改为内置标志（桌面白底 42px 圆角、移动端浅蓝底描边），其余风格维持原有 site_logo 判断。

> 回归验证：`zt_` 前缀临时安装后浏览器实测——登录页徽标 `/static/img/logo-mark.png` 200（512 源图显示 28px）、favicon `/static/favicon.png` 200 且 head 引用正确；side_top 徽标白底 26px；依次切换 side / top / mixed 布局徽标均正常渲染（24px 白底 8px 圆角）并恢复 side_top，`tab_radius/tab_icon` 偏好保留，全程零 JS 报错；
> 测试后已 drop 临时 `zt_` 表、还原 `.env`（MD5 一致）、清空 `runtime` 并恢复 `.gitkeep`，临时脚本与截图全部删除，交付状态保持「未安装」。

## 十九、弹窗列表自适应高度（v7）

> 作者：赵建闯　邮箱：ansuxinkf@163.com

修复 layer 弹窗内列表页表格固定撑满整个弹窗、大片留白且底部分页被遮挡的问题（如「编辑字典类型」弹窗内点「管理字典项」进入的字典项列表）：

### 1. 问题根源

- 原 `fa.table.js` 渲染时统一 `height: 'full-120'`，按 iframe 视口撑满，与数据行数无关；
- layui 2.11.6 的 `table.resize(id)` 不支持传高度参数（仅重排），无法在运行时「只改高度不重新请求」；改高度只能走 `reload`/`reloadData`，会重复请求数据。

### 2. 实现方案（`public/static/js/fa.table.js`）

- 新增 `inDialogFrame()`：以 `window.self !== window.top` 且 `window.name` 前缀 `layui-layer` 识别弹窗 iframe（标签页 iframe 的 name 是 tab id，不受影响）；
- 弹窗内改用 layui 的 **maxHeight 模式**：`dialogMaxHeight()` 在渲染前按容器当前内容高（搜索区、工具栏、内边距）与分页条预留量算出像素上限，layui 会给表格设 `height:auto + max-height` —— 行少时随内容收缩、行多时表体内部滚动，且分页条高度已在内部扣除，永远不会被遮挡；
- `done` 回调尾部执行 `fitDialog()`：先 `table.resize` 触发重排（让翻页/搜索后数据行变化时重新按内容计算），再实测标题栏高度与容器实际渲染高度，用 `layer.getFrameIndex(window.name)` + `layer.style(index, {height})` 将弹窗收缩/还原到贴合内容；
- 标签页等非弹窗场景保持原 `height: 'full-120'` 撑满行为；显式传入 `height`/`maxHeight` 的调用方不受影响。

### 3. 实测结果（1440×900 视口，临时 zt_ 安装）

| 场景 | 修复前 | 修复后 |
| --- | --- | --- |
| 弹窗·2 行 | 弹窗 800px 撑满、大片留白 | 弹窗收缩至 469px，表格自然高 192px，无滚动 |
| 弹窗·20 行/页 | 分页被底边遮挡（pageBottom 780 > 视口 749） | 表格 481px 内部滚动，分页完整可见（672 < 707），无滚动条溢出 |
| 翻页 12 行 | — | 稳定不跳动（内容仍超可视区） |
| 搜索筛到 1 行 | — | 弹窗联动收缩 758 → 469px |
| 标签页列表 | 撑满内容区 | 保持撑满（viewH 673），行为不变 |

> 回归验证：zt_ 前缀临时安装后 puppeteer 实测以上全部场景，零 JS 报错；测试后已 drop 临时 `zt_` 表（27 张，`fa_` 业务表 27 张完好保留）、还原 `.env`（MD5 一致）、停止临时服务端口，临时脚本与截图全部删除。

## 二十、会话失效顶层跳转登录页（v8）

> 作者：赵建闯　邮箱：ansuxinkf@163.com

修复后台标签页（iframe）内会话失效后，登录页被嵌套渲染在标签页里的问题（应整体跳回登录页）：

### 1. 问题根源

- 未登录时 `AdminAuth` 中间件对页面请求统一返回 302 跳登录页；在标签页 iframe 内导航时，登录页就加载进了 iframe，形成「后台框架 + 标签页内嵌登录页」的嵌套画面；
- AJAX 请求（401 JSON）原本已由 `FA.request` → `FA.modal.redirect` 走顶层跳转，不受影响。

### 2. 实现方案（双保险）

- **后端 `app/common/middleware/AdminAuth.php`**：新增 `isFrameNavigation()` 识别 `Sec-Fetch-Dest: iframe` 导航请求，`unauthorized()` 与锁屏拦截在该场景改为返回 200 顶层跳转页（`frameEscape()`：脚本 `window.top.location.replace(loginUrl)`），不再发 302；普通地址栏导航仍保持 302；
- **登录页兜底**：8 个登录/锁屏模板（bigtech/center/corp/cute/lock/split/tech/warm）`<head>` 首行内置脚本——只要页面在 iframe 内被渲染（含旧浏览器缺失 Sec-Fetch-Dest 的场景），立即 `window.top.location.replace(window.location.href)` 在顶层打开，保留 style 等参数。

### 3. 实测结果（puppeteer，临时 zt_ 安装）

| 场景 | 修复前 | 修复后 |
| --- | --- | --- |
| 后台开标签 → 会话失效 → iframe 内导航 | 标签页内嵌套登录页（框架仍在） | 顶层整体跳转 `/admin/login/index`，无任何嵌套 |
| 登录页被嵌进 iframe | iframe 内渲染登录页 | 自动逃逸到顶层，参数（style）保留 |
| 普通地址栏访问受保护页面 | 302 登录页 | 保持 302，行为不变 |
| AJAX 会话失效（401 JSON） | 顶层跳转 | 保持顶层跳转，行为不变 |

> 回归验证：zt_ 前缀临时安装后 curl + puppeteer 实测以上场景（普通导航 302 / iframe 导航 200+顶层跳转脚本 / 顶层 URL 变更为登录页且 frames 仅一份），零 JS 报错；测试后已 drop 临时 `zt_` 表、还原 `.env`（MD5 一致）、停止临时服务，临时脚本与截图全部删除。

## 二十一、用户菜单点击修复与作者信息移除（v9）

> 作者：赵建闯　邮箱：ansuxinkf@163.com

### 1. 右上角用户下拉菜单点击无反应

- **根源**：`fa.layout.js` 中 document 的 `mousedown` 事件无条件移除 `fa-user-on`，菜单为 `display:none` 隐藏；在菜单项上按下鼠标时 mousedown 先隐藏菜单，随后的 click 落不到已被隐藏的元素上，所有菜单项（个人中心/布局设置/修改密码/锁定屏幕/退出登录）均无效；
- **修复**：`mousedown` 仅在点击 `#fa-user` 外部时收起菜单（`closest('#fa-user')` 判断）；新增菜单项 click 后主动收起下拉。

### 2. 移除界面上的作者/邮箱展示

- 四个布局模板（side/side_top/mixed/top）删除用户下拉底部的「赵建闯 · ansuxinkf@163.com」行；
- 侧栏底部（side/side_top）与混合布局图标栏删除「作者：赵建闯」「ansuxinkf@163.com」（mixed 的 ZJC 与 title 属性同步去除），仅保留版本号 v；
- freeadmin.css 同步删除 `.fa-user-about` / `.fa-author` / `.fa-author-mail` 及浅色侧栏配色规则；代码文件头部作者注释保留不动。

### 3. 实测结果（puppeteer，临时 zt_ 安装）

| 场景 | 修复前 | 修复后 |
| --- | --- | --- |
| 真实鼠标点击「个人中心」 | 无反应 | 打开「个人中心」标签页 |
| 真实鼠标点击「修改密码」/「布局设置」 | 无反应 | 对应标签页正常打开 |
| 点击顶栏空白区 | — | 下拉菜单正常收起 |
| 界面作者信息 | 下拉底部与侧栏底部均展示 | 全部移除，body 文本无「赵建闯」「ansuxinkf」，侧栏仅剩版本号 |

> 回归验证：zt_ 前缀临时安装后 puppeteer 实测（真实鼠标事件 click 序列、菜单展开/收起、标签页打开、作者文本断言）全部通过，零 JS 报错；测试后已 drop 临时 `zt_` 表（27 张，`fa_` 27 张完好）、还原 `.env`（MD5 一致）、停止临时服务，临时脚本与截图全部删除。

## 二十二、标签页列表自然撑开且消除滚动条（v10）

> 作者：赵建闯　邮箱：ansuxinkf@163.com

### 1. 标签页内列表页出现右侧纵向滚动条

- **根源**：`fa.table.js` 对非弹窗场景统一使用 `config.height = 'full-120'`（视口高减 120），与实际可用内容区（页头 + 搜索区 + 工具栏 + 分页的占位）不匹配，页面总高溢出 iframe 视口，产生右侧纵向滚动条；
- **修复**：新增 `inFrame()` 识别 iframe 环境，标签页内改为 `maxHeight` 模式（`frameMaxHeight` 按容器 `scrollHeight` 与分页预留量推算可用高度）：**行少时表格随内容自然撑开、行多时表体内部滚动且分页始终可见**，页面不会溢出；顶层独立页保持原 `full-120` 行为，显式传入 `height`/`maxHeight` 的调用方不受影响。

### 2. 视口兜底与自适应同步

- **溢出兜底 `clampOverflow`**：`done` 后检测页面 `scrollHeight - clientHeight`，仍溢出则按溢出量逐轮收缩表格 maxHeight（最多 3 轮 × 120ms），覆盖窗口偏矮、字体/皮肤差异等场景；
- **窗口缩放同步 `syncTableMax`**：记录渲染时视口高与 maxHeight 基准（`frameBase`），resize 防抖后按差值同步（放大恢复、缩小收敛），翻页重建后重新覆盖 layui 重置的内联值；
- **弹窗保持 v7 自适应（回归）**：layer 弹窗 iframe 内仍为 maxHeight + `fitDialog` 贴合内容（标题高 `Math.max(实测, DIALOG_TITLE_H)` 消除 9px 溢出、3 轮延迟校正）。

### 3. 树形表格修复（菜单/部门管理）

- **根源**：layui 2.11.6 树表格是独立模块 `treeTable`（`layui.define(["table"])`），核心 `table.render({tree})` 的 tree 配置不生效——菜单/部门页此前一直按平铺表格渲染（无箭头、无缩进、无法展开）；
- **修复**：`main.js` 的 `layui.use` 追加 `treeTable`；`fa.table.js` 带 `tree` 配置时改走 `treeTable.render`（其内部包装核心 table 的 `parseData`/`done` 完成树渲染）；
- **箭头列映射**：树箭头与缩进只渲染在 `tree.customName.name` 对应列，缺省取 `titleField`，再否则取第一个字段列；`expandAll` 改用官方 `treeTable.expandAll(id, bool)`（级联展开、状态记忆），未加载时退回按箭头点击。

### 4. 标签栏横向滚动条隐藏

- `freeadmin.css` 新增 `.fa-tabs::-webkit-scrollbar { height: 0 }`：标签打开较多横向溢出时不再显示滚动条（仍可滚动，激活标签自动滚入可视区）。

### 5. 实测结果（1440×900 视口，临时 zt_ 安装）

| 场景 | 修复前 | 修复后 |
| --- | --- | --- |
| 标签页·菜单管理（折叠 6 行） | 右侧纵向滚动条 | 无滚动（表格自然高 330px，行少不留白） |
| 标签页·菜单管理（展开 196 行，树表格） | — | 无滚动（表格 maxHeight 608px 内部滚动，箭头/缩进/展开正常） |
| 窗口缩小 1280×680 / 恢复 | — | maxHeight 388 ↔ 608 双向同步，均无滚动条 |
| 标签页·数据字典（5 行） | 右侧纵向滚动条 | 无滚动（自然高 333px） |
| 标签页·权限节点（130 条/20 每页） | 右侧纵向滚动条 | 无滚动（556px 内部滚动，分页底部 706 < 793 完整可见） |
| 弹窗·字典项（2 行） | — | 回归 v7：弹窗收缩 469px、无滚动条 |
| 标签栏·10 个长标题标签 | 显示横向滚动条 | 滚动条隐藏（仍可滚） |

> 回归验证：zt_ 前缀临时安装后 puppeteer 实测以上场景全部通过（iframe 内 `scrollHeight === clientHeight`、行少自然收缩、翻页/展开后保持），零 JS 报错；测试后已 drop 临时 `zt_` 表（27 张，`fa_` 27 张完好）、还原 `.env`（MD5 一致）、停止临时服务，临时脚本与截图全部删除。

## 二十三、白天/黑夜模式（v11）

> 作者：赵建闯　邮箱：ansuxinkf@163.com

### 1. 语义：主题胶囊 = 白天/黑夜

- 顶栏左侧的深浅切换胶囊原先只改外壳配色（顶栏/侧栏/主色），内容区仍是浅色，名不符实；
- 现在语义明确为**白天/黑夜**：`default` = 浅色（白天，默认），`dark` = 深色（黑夜，**全局深色**）；布局设置页「整体主题」选项文案同步为「浅色（白天）/ 深色（黑夜）」，胶囊 `title` 随状态提示「切换到白天模式 / 夜晚模式」；
- 默认主题由 `dark` 调整为 `default`（`config/freeadmin.php` `default_theme`），首次使用即白天。

### 2. 全局深色的覆盖范围

- **外壳**：顶栏、标签栏、面包屑、侧栏（含浅色侧栏在黑夜下自动融合为深色）、用户下拉、消息面板、主题胶囊；
- **内容区（含 iframe 页面）**：页面底色、卡片、表格（表头/斑马纹/悬停/合计行/列设置/单元格编辑）、表单控件（输入框/下拉/复选/单选/开关）、按钮、分页、日期控件、树组件、上传、Markdown、加载遮罩；
- **弹窗**：layer 标题栏/内容区/按钮组，含弹窗内嵌 iframe 页面。

### 3. 实现链路

- `freeadmin.css` 新增暗色层级变量（`--fa-card/--fa-elev/--fa-deep/--fa-hover/--fa-zebra/--fa-divider/--fa-input-border`），文件末尾以 `body.fa-theme-dark` 前缀的覆盖层统一改色；
- 主布局模板与 `page.html` 在 `<body>` 输出 `fa-theme-{theme}` 类，iframe 页面服务端渲染即带主题；切换时 `fa.layout.js` 的 `layout.theme()` 同步已打开的标签页 iframe 与弹窗 iframe，无需刷新；
- 偏好按管理员持久化（`admin_pref` 表），刷新/重登保持。

### 4. 关键问题修复：黑夜表格奇数行白底浅字

- **根源**：layui 的 `.layui-table` 元素自带 `background-color:#fff`（不只表格视图容器），暗色覆盖只改了容器与单元格，奇数行透出 table 白底导致浅字不可读；
- **修复**：`body.fa-theme-dark .layui-table { background-color: var(--fa-card) }`，并同步覆盖单元格编辑、列设置、行展开等伴生控件；正文色由 `#c3ccdd` 提亮至 `#d3dae6` 保证对比度。

### 5. 实测结果（1440×900 视口，临时 zt_ 安装）

| 场景 | 白天（default） | 黑夜（dark） |
| --- | --- | --- |
| 顶层外壳 | 顶栏白、页面底 #f4f6fb | 顶栏/标签栏 #171b24、页面底 #12151c |
| 标签页·菜单管理（iframe） | 卡片/表头浅色 | 卡片 #1a1e28、表头 #1e2330、行深底浅字、分页深色（实时切换，无需刷新） |
| 弹窗·新增菜单（iframe） | 浅色 | 标题栏/内容区/输入框全部深色 |
| 布局设置页 | 浅色 | 卡片/下拉/开关全部深色 |
| 偏好持久化 | 刷新/重登保持 | 刷新/重登保持 |

> 回归验证：puppeteer 断言 36 项全部 PASS、控制台零报错；白天截图确认无回归；测试后已 drop 临时 `zt_` 表（27 张，`fa_` 27 张完好）、还原 `.env`（MD5 一致）、停止临时服务，临时脚本与截图全部删除。

## 二十四、演示模式与标签溢出下拉（v12）

> 作者：赵建闯　邮箱：ansuxinkf@163.com

### 1. 一键演示模式（.env 配置，默认关闭）

```ini
# .env
[APP]
DEMO_MODE = false   # true 开启演示模式：全局禁止增删改，仅可浏览
```

- **语义**：`GET/HEAD/OPTIONS` 浏览请求全部放行；`POST/PUT/DELETE/PATCH` 写请求一律拦截，返回 `{"code":403,"msg":"演示模式已开启：仅可浏览，禁止新增 / 修改 / 删除"}`；修改 `.env` 后刷新生效，无需重启服务；
- **白名单**（`config/freeadmin.php` → `demo.allow`）：登录 / 退出 / 解锁、布局偏好保存（主题与菜单折叠等个人 UI 设置）、消息标记已读——保证演示站能登录、能切主题，但不碰任何业务数据；
- **后端双应用拦截**：`app\common\middleware\DemoGuard` 注册在 admin 应用（登录校验之后、权限校验之前）与 api 应用（Token 鉴权之后）末尾；
- **前端体验**：`FA.request` 对非 GET 请求先行拦截并弹提示（不经后端）；布局模板服务端渲染 `demo` 标记到 `window.FA_LAYOUT`，顶栏工具区显示橙色「演示模式」徽标（悬停提示禁止增删改）。

### 2. 标签溢出下拉：被隐藏的标签一目了然

- **触发**：打开的标签超出可视宽度时，「关闭其他 / 关闭全部」按钮右侧自动出现「⌄ 更多」按钮（未溢出时不出现）；
- **下拉面板**：列出当前被滚动遮挡的标签（带图标与完整标题），点击条目即切换到该页面并收起面板；条目悬停显示 ×，点击只关闭该标签、面板实时刷新；
- **每个标签自带关闭图标**：非首页标签尾部均有 ×（原本已有，本轮回归确认）；点击标签本体切页；
- **操作按钮贴右固定**：标签横向滚动时「关闭其他 / 关闭全部 / 更多」始终贴右可见（`position: sticky`），面板跟随按钮定位、点击外部自动收起；
- **暗色主题适配**：面板、条目、悬停态在黑夜模式下使用暗色变量（卡片底 / 深色悬停）。

### 3. 实测结果（980×720 / 1280×800 视口，临时 zt_ 安装）

| 场景 | 结果 |
| --- | --- |
| 打开 10 个标签（上限） | 「更多」按钮出现，面板列出被遮挡标签 |
| 点击下拉条目 / 条目 × | 切页成功 / 对应标签关闭且面板刷新 |
| 关闭其他 | 仅剩「后台首页 + 当前标签」，「更多」按钮自动隐藏 |
| 演示模式关闭 | 无徽标，写请求正常提交 |
| 演示模式开启 | 顶栏出现徽标；前端拦截写请求并弹提示；绕过前端直接 POST 写接口返回 code 403；GET 浏览 / 布局保存 / 消息已读 / 重新登录均正常 |

> 回归验证：puppeteer 断言 20 项全部 PASS；测试后已 drop 临时 `zt_` 表（27 张，`fa_` 27 张完好）、还原 `.env`（MD5 一致）、停止临时服务，临时脚本与截图全部删除。