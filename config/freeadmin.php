<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 自定义配置
// | 安全密钥类配置只允许写在 .env / config，禁止写入数据库明文
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    // 框架版本（后台首页展示）
    'version'          => '1.0.0',

    // 在线安装向导
    'install'          => [
        // 是否开启在线安装；已安装后由 runtime/install.lock 拦截，生产环境可置为 false 彻底关闭入口
        'enable'         => true,
        // 安装向导地址（未安装时全局中间件跳转至此）
        'url'            => '/install',
        // 不参与安装拦截的应用（安装向导本身所在的 install 应用必须保留）
        'allow_apps'     => ['install'],
        // 安装锁文件（位于 state_dir 下），存在即视为已安装
        'lock_file'      => 'install.lock',
        // 安装状态文件目录（相对项目根）：必须固定，不能用 runtime_path()（多应用会按应用分子目录）
        'state_dir'      => 'runtime',
        // 是否允许在线安装写入/更新 .env
        'write_env'      => true,
        // ----------------------------------------------------------------
        // 建表方式与重装
        // ----------------------------------------------------------------
        // 建表方式：migrate=执行 database/migrations 迁移（默认）；sql=导入 database/sql/freeadmin.sql
        'mode'           => 'migrate',
        // SQL 脚本目录（相对项目根）与文件名，SQL 模式下使用
        'sql_dir'        => 'database/sql',
        'sql_file'       => 'freeadmin.sql',
        // 建表方式白名单（非法值回退 migrate）
        'mode_list'      => ['migrate', 'sql'],
        // 是否允许在在线安装向导中“清空旧表并重装”
        // 默认 false：清空数据属于破坏性操作，必须由运维显式打开本项，并在页面输入确认串
        'reinstall'      => false,
        // 重装二次确认串（页面需逐字输入一致，后端同样校验）
        'confirm_text'   => 'RESET',
        // 向导页令牌有效期（秒）
        'token_expire'   => 7200,
        // MySQL 最低要求版本（需求文档为 8.0）
        'min_mysql'      => '8.0',
        // MySQL 版本不足时是否强制阻断
        // true：低于 min_mysql 判定为必过项未达标，命令行与在线向导均禁止安装（严格符合需求文档）
        // false（默认）：降级为建议项，仅警告不阻断；框架已验证兼容 MySQL 5.7，
        //                 但 JSON 函数、窗口函数、utf8mb4_0900_ai_ci 等 8.0 特性不可依赖
        'mysql_strict'   => false,
        // 环境检测项：置为 false 可跳过该类检测（不建议关闭扩展检测）
        'check'          => [
            'php'        => true,
            'extension'  => true,
            'directory'  => true,
            'ini'        => true,
            'database'   => true,
        ],
    ],

    // 后台基础设置
    'admin'            => [
        // 后台入口应用名
        'app'              => 'admin',
        // 登录页默认跳转
        'home_url'         => '/admin/index/index',
        // 登录地址
        'login_url'        => '/admin/login/index',
        // 会话空闲自动退出（秒），0 表示不限制
        'session_expire'   => (int) env('session.expire', 7200),
        // 连续登录失败锁定阈值与锁定时长
        'login_fail_limit' => 5,
        'login_lock_time'  => 1800,
        // 批量操作上限
        'batch_limit'      => 100,
        // 默认布局：side_top（顶部一级 + 左侧二级） / side / top / mixed
        'default_layout'   => 'side_top',
        // 默认主题：default（浅色/白天） / dark（深色/黑夜） / blue / green
        'default_theme'    => 'default',
        // 是否默认开启多标签页
        'default_tab_mode' => 1,
        // 最大可同时打开的标签页数量
        'tab_max'          => 10,
        // 标签页默认圆角：1 圆角胶囊 / 0 直角
        'default_tab_radius' => 1,
        // 标签页默认显示菜单图标：1 显示 / 0 隐藏
        'default_tab_icon'   => 1,
        // 支持的布局列表（非法值回退 side）
        'layout_list'      => ['side', 'side_top', 'top', 'mixed'],
        // 支持的主题列表
        'theme_list'       => ['default', 'dark', 'blue', 'green'],

        // ----------------------------------------------------------------
        // 登录页风格（由 .env 的 [ADMIN] LOGIN_STYLE 选择，非法值回退 login_style_default）
        // 每种风格 = 一份独立模板 app/admin/view/login/{style}.html，样式内联在模板内
        // ----------------------------------------------------------------
        // 当前生效的风格（优先级：URL 预览参数 > .env > 本项默认值）
        'login_style'        => (string) env('admin.login_style', 'split'),
        // 默认风格（上面的值不在白名单时使用）
        'login_style_default' => 'split',
        // 风格白名单，新增风格只需在此登记 + 新建 login/{style}.html 模板
        'login_style_list'   => ['split', 'center', 'tech', 'corp', 'warm', 'cute', 'bigtech'],
        // 是否允许 ?style=xxx 临时预览其他风格（生产建议置 false）
        'login_style_preview' => (bool) env('admin.login_style_preview', true),
        // 风格展示信息（名称/布局/说明，供文档与预览使用）
        'login_style_meta'   => [
            'split'   => ['name' => '经典左右', 'layout' => 'split', 'desc' => '品牌插画 + 表单双栏'],
            'center'  => ['name' => '极简居中', 'layout' => 'center', 'desc' => '浅色背景 + 单张卡片'],
            'tech'    => ['name' => '科技风', 'layout' => 'split', 'desc' => '深空网格 + 霓虹细节'],
            'corp'    => ['name' => '企业风', 'layout' => 'split', 'desc' => '商务深蓝 + 衬线标题'],
            'warm'    => ['name' => '温馨风', 'layout' => 'center', 'desc' => '奶油底色 + 暖橙点缀'],
            'cute'    => ['name' => '可爱风', 'layout' => 'center', 'desc' => '马卡龙色 + 吉祥物'],
            'bigtech' => ['name' => '大型科技企业风', 'layout' => 'split', 'desc' => '极光背景 + 玻璃拟态'],
        ],
        // 各风格的公开文案（支持占位符 {site} / {version} / {year}）
        // 约束：只写对外可见的品牌语与安全声明，不写表数量、节点数、检测项等内部实现细节
        'login_material'     => [
            'split'   => [
                'layout'   => 'split',
                'badge'    => '{site}',
                'headline' => '让系统开发，更简单一点',
                'slogan'   => '从账号权限到操作日志，常用能力开箱即用，让团队把时间花在业务本身。',
                'features' => [
                    ['text' => '统一身份认证，登录更安全'],
                    ['text' => '角色化分级授权，职责清晰'],
                    ['text' => '全程操作留痕，问题可追溯'],
                ],
                'title'    => '账号登录',
                'sub'      => '请输入账号与密码，进入管理后台',
                'notice'   => '默认账号 admin · 初始密码 123456，登录后请及时修改',
                'copyright' => '© {year} {site}',
            ],
            'center'  => [
                'layout'   => 'center',
                'headline' => '{site}',
                'slogan'   => '企业级后台管理系统',
                'desc'     => '',
                'features' => [],
                'title'    => '欢迎登录',
                'sub'      => '请使用管理员账号登录',
                'copyright' => '© {year} {site}',
            ],
            'tech'    => [
                'layout'   => 'split',
                'badge'    => 'SECURE ACCESS',
                'headline' => '可信访问，统一入口',
                'slogan'   => '身份核验 · 权限收敛 · 全程留痕',
                'desc'     => '面向运维与安全管理的一体化控制台，登录即进入受控工作区。',
                'features' => [
                    ['text' => '身份核验'],
                    ['text' => '访问控制'],
                    ['text' => '操作审计'],
                    ['text' => '加密传输'],
                ],
                'metrics'  => [],
                'title'    => '账号登录',
                'sub'      => '完成身份核验后继续',
                'copyright' => '© {year} {site}',
            ],
            'corp'    => [
                'layout'   => 'split',
                'badge'    => '统一身份认证',
                'headline' => '企业级管理平台',
                'slogan'   => '规范流程 · 权责清晰 · 数据驱动',
                'desc'     => '面向组织的统一后台入口，提供分级授权与操作留痕，满足内控与合规要求。',
                'features' => [
                    ['text' => '分级授权与职责分离'],
                    ['text' => '操作记录可追溯'],
                    ['text' => '登录异常自动锁定'],
                ],
                'title'    => '员工登录',
                'sub'      => '请使用企业分配的账号登录',
                'notice'   => '账号异常请联系系统管理员处理',
                'copyright' => '© {year} {site}',
            ],
            'warm'    => [
                'layout'   => 'center',
                'headline' => '{site}',
                'slogan'   => '企业级后台管理系统',
                'desc'     => '',
                'features' => [],
                'title'    => '欢迎回来',
                'sub'      => '请使用您的账号登录',
                'copyright' => '© {year} {site}',
            ],
            'cute'    => [
                'layout'   => 'center',
                'headline' => '{site}',
                'slogan'   => '企业级后台管理系统',
                'desc'     => '',
                'features' => [],
                'title'    => '你好呀',
                'sub'      => '登录后开始今天的工作',
                'notice'   => '连续输错密码会临时锁定账号，请留意输入',
                'copyright' => '© {year} {site}',
            ],
            'bigtech' => [
                'layout'   => 'split',
                'badge'    => 'ENTERPRISE PLATFORM',
                'headline' => '构建一站式数字底座',
                'slogan'   => '云、数据、智能三位一体的企业中台',
                'desc'     => '面向多业务线的统一后台，权限、审计与接口安全在同一体系中管控。',
                'features' => [
                    ['text' => '统一权限中心'],
                    ['text' => '全链路操作审计'],
                    ['text' => '开放接口网关'],
                    ['text' => '多应用隔离'],
                ],
                'metrics'  => [],
                'title'    => '账号登录',
                'sub'      => '请使用企业账号登录',
                'copyright' => '© {year} {site}',
            ],
        ],
    ],

    // 演示模式（由 .env 的 [APP] DEMO_MODE 控制，默认关闭）
    // 开启后：GET/HEAD/OPTIONS 浏览请求全部放行，其余写操作（POST/PUT/DELETE/PATCH）一律拦截，
    // 仅 demo.allow 白名单（登录相关 / 个人布局偏好 / 消息已读）可继续提交
    'demo'             => [
        // 是否开启演示模式
        'enable' => (bool) env('app.demo_mode', false),
        // 演示模式下仍允许的写操作（sign：app/controller/action 全小写）
        'allow'  => [
            'admin/login/dologin',
            'admin/login/logout',
            'admin/login/unlock',
            'admin/layout/save',
            'admin/message/read',
            'admin/message/read_all',
        ],
    ],

    // 权限中间件配置
    'permission'       => [
        // 免权限校验白名单（sign：app/controller/action 全小写）
        'allow'            => [
            'admin/login/index',
            'admin/login/captcha',
            'admin/login/dologin',
            'admin/login/logout',
            'admin/login/lock',
            'admin/login/unlock',
            'admin/index/index',
            'admin/index/console',
            'admin/index/changepwd',
            'admin/layout/index',
            'admin/layout/save',
            'admin/layout/config',
            'admin/profile/index',
            'admin/profile/save',
            'admin/profile/password',
            'admin/profile/loginlog',
            'admin/upload/upload',
            'admin/upload/remove',
            'admin/dict/data',
            'admin/node/scan',
        ],
        // 校验结果缓存时间（秒）
        'cache_expire'     => 300,
        // 未注解方法的 sign 记录日志（便于排查待扫描节点）
        'log_unknown_node' => true,
    ],

    // 表单令牌 / 防重复提交
    'form_token'       => [
        // 是否开启
        'enable'           => true,
        // 令牌字段名
        'field'            => '__token__',
        // 同一表单最小提交间隔（秒）
        'duplicate_period' => 3,
    ],

    // 上传配置（本地存储，不含任何第三方对象存储）
    'upload'           => [
        // 单文件大小上限（字节），默认 10MB
        'max_size'         => 10485760,
        // 允许的图片后缀
        'image_ext'        => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'ico'],
        // 允许的普通文件后缀
        'file_ext'         => ['doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'pdf', 'txt', 'csv', 'zip', 'rar', '7x', 'gz', 'mp3', 'mp4', 'wav', 'amr'],
        // 绝对禁止的可执行后缀
        'forbid_ext'       => ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phps', 'phar', 'htaccess', 'asp', 'aspx', 'jsp', 'exe', 'sh', 'py', 'pl', 'cgi'],
        // 图片 MIME 白名单
        'image_mime'       => ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/x-icon', 'image/vnd.microsoft.icon'],
        // 保存目录（相对 public）
        'save_path'        => 'storage/uploads',
        // 访问前缀
        'url_prefix'       => '/storage/uploads',
    ],

    // 操作日志配置
    'log'              => [
        // 是否记录
        'enable'           => true,
        // 记录的方法
        'method'           => ['POST', 'PUT', 'DELETE'],
        // 参数脱敏字段
        'desensitize'      => ['password', 'old_password', 'new_password', 'password_confirm', 'repassword', 'token', 'access_token', 'refresh_token', 'client_secret', 'sign'],
        // 不记录的 sign
        'exclude'          => ['admin/login/dologin', 'admin/login/captcha', 'admin/upload/upload', 'admin/log/index', 'admin/log/detail', 'admin/log/api'],
        // 单表清理阈值（条）
        'keep_days'        => 90,
    ],

    // 缓存键与前缀
    'cache'            => [
        'config'           => 'fa_config_cache',
        'menu'             => 'fa_menu_',
        'node'             => 'fa_node_',
        'dict'             => 'fa_dict_',
        'auth'             => 'fa_auth_',
        // 默认缓存时长
        'expire'           => 3600,
    ],

    // 接口（API）应用配置
    'api'              => [
        // 是否启用 API 应用
        'enable'           => true,
        // 默认版本路由前缀（默认版本的控制器位于 app/api/controller 顶层）
        'prefix'           => '/api/v1',
        // 对外版本清单（版本 => 路由前缀）
        // v1 为默认版本；其余版本的控制器放在 app/api/controller/{版本} 目录，
        // 生成器：php think freeadmin:build ... --api=1 --api-version=v2
        // 访问：/api/v2/{controller}/{action}；权限节点：api/v2/{controller}/{action}
        'versions'         => [
            'v1' => '/api/v1',
            'v2' => '/api/v2',
        ],
        // 允许的跨域来源：* 表示全部；多个用逗号分隔；支持 *.example.com
        'allow_origin'     => env('api.allow_origin', '*'),
        // 是否开启加密（关闭时仅允许白名单接口明文）
        'enable_crypt'     => true,
        // AES-256-CBC 密钥（必须 32 字节）
        'aes_key'          => env('security.aes_key', ''),
        // AES IV（必须 16 字节）
        'aes_iv'           => env('security.aes_iv', ''),
        // HMAC-SHA256 签名密钥
        'sign_secret'      => env('security.sign_secret', ''),
        // Token 有效期（秒）
        'token_expire'     => 7200,
        // refresh_token 有效期（秒）
        'refresh_expire'   => 604800,
        // 时间戳允许的偏差（秒）
        'sign_expire'      => 300,
        // nonce 去重时长（秒）
        'nonce_expire'     => 600,
        // 是否 Token 绑定 IP
        'bind_ip'          => false,
        // 免加解密白名单（默认版本：controller/action；非默认版本：{版本}/controller/action）
        'crypt_whitelist'  => [
            'auth/login',
            'auth/refresh',
            'auth/check',
            'doc/index',
            'doc/data',
            'doc/debug',
            // 微信服务器回调（微信侧无法使用我方 AES 与签名）
            'wechatserver/serve',
        ],
        // 免 Token 白名单
        'auth_whitelist'   => [
            'auth/login',
            'auth/refresh',
            'auth/check',
            'doc/index',
            'doc/data',
            'doc/debug',
            // 客户端登录类接口（报文仍需加密与签名，仅免 Token）
            'clientauth/login',
            'clientauth/register',
            'clientauth/sms_code',
            'clientauth/sms_login',
            'clientauth/wechat_url',
            'clientauth/wechat_login',
            'clientauth/mini_login',
            'clientauth/refresh',
            // 微信服务器回调（微信侧无法携带我方 Token）
            'wechatserver/serve',
        ],
        // 明文调试开关：开启后仅 ip_whitelist 内的来源可以发送明文报文联调
        'debug_plain'      => env('api.debug_plain', true),
        // 允许明文调试 / 在线调试的 IP 白名单（逗号分隔）
        'ip_whitelist'     => env('api.ip_whitelist', '127.0.0.1,::1'),
        // 是否允许接口文档页在线调试（同时要求 APP_DEBUG=true）
        'debug_enable'     => env('api.debug', true),
        // 接口日志开关
        'log_enable'       => true,
        // 默认客户端（安装时写入配置，用于快速联调）
        'clients'          => [
            [
                'client_id'     => 'freeadmin_client',
                'client_secret' => 'freeadmin_secret_123456',
                'remark'        => '默认联调客户端',
            ],
        ],
    ],

    // 加密主密钥（用于配置项敏感值入库前的二次加密）
    'security'         => [
        'master_key'       => env('security.admin_token', ''),
    ],

    // 数据回收站可恢复表白名单（安装后由 CRUD 生成器自动追加）
    'trash'            => [
        // 允许进入回收站的表（不含前缀）
        'tables'           => ['admin', 'role', 'config', 'config_group', 'dict_type', 'dict_item', 'menu', 'auth_node'],
    ],

    // 系统升级（云服务地址与验签密钥均内置在 app\common\library\cloud\Endpoint，禁止新增相关配置项）
    'upgrade'          => [
        // 是否启用系统升级模块
        'enable'             => true,
        // 产品标识（与云服务发布线一致，不得修改）
        'product'            => 'freeadmin_plugin',
        // 默认渠道：stable / beta（站点未开通 beta 时服务端拒绝）
        'channel'            => 'stable',
        // Ed25519 公钥（base64），本机存在 sodium 扩展时优先非对称验签
        'ed25519_public_key' => '',
        // 网络超时（秒）
        'connect_timeout'    => 10,
        'timeout'            => 120,
        // 保留最近升级备份数量
        'keep_backups'       => 5,
    ],

    // 布局缩略图（后台布局设置页展示）
    'layout_preview'   => [
        'side'     => '/static/img/layout_side.png',
        'side_top' => '/static/img/layout_side_top.png',
        'top'      => '/static/img/layout_top.png',
        'mixed'    => '/static/img/layout_mixed.png',
    ],
];
