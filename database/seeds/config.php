<?php
// +----------------------------------------------------------------------
// | FreeAdmin 初始化数据：配置项（fa_config）
// | group_code 由安装命令解析为 group_id；code 全局唯一
// | 安全说明：api.aes_key / api.sign_secret 仅作占位，真实密钥保存在 .env，
// |           如需后台维护，保存时会用主密钥加密（值前缀 enc:）后入库
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    // -------------------- 站点设置 --------------------
    [
        'group_code' => 'site',
        'code'       => 'site_name',
        'title'      => '站点名称',
        'type'       => 'text',
        'value'      => 'FreeAdmin',
        'options'    => '',
        'tip'        => '显示在登录页与后台顶部',
        'sort'       => 10,
    ],
    [
        'group_code' => 'site',
        'code'       => 'site_logo',
        'title'      => '站点 Logo',
        'type'       => 'image',
        'value'      => '',
        'options'    => '',
        'tip'        => '建议尺寸 120x32，留空显示文字',
        'sort'       => 20,
    ],
    [
        'group_code' => 'site',
        'code'       => 'site_copyright',
        'title'      => '版权信息',
        'type'       => 'text',
        'value'      => 'Copyright © FreeAdmin',
        'options'    => '',
        'tip'        => '后台底部展示',
        'sort'       => 30,
    ],
    // -------------------- 系统参数 --------------------
    [
        'group_code' => 'system',
        'code'       => 'page_size',
        'title'      => '列表默认每页条数',
        'type'       => 'number',
        'value'      => '20',
        'options'    => '',
        'tip'        => '表格接口未传 limit 时使用',
        'sort'       => 10,
    ],
    [
        'group_code' => 'system',
        'code'       => 'login_captcha',
        'title'      => '登录验证码',
        'type'       => 'switch',
        'value'      => '1',
        'options'    => '',
        'tip'        => '1=开启图形验证码',
        'sort'       => 20,
    ],
    [
        'group_code' => 'system',
        'code'       => 'demo_switch',
        'title'      => '演示开关',
        'type'       => 'switch',
        'value'      => '0',
        'options'    => '',
        'tip'        => '配置项类型示例，可自行删除',
        'sort'       => 90,
    ],
    [
        'group_code' => 'system',
        'code'       => 'demo_select',
        'title'      => '演示下拉',
        'type'       => 'select',
        'value'      => 'layui',
        'options'    => '["layui","bootstrap","element"]',
        'tip'        => '配置项类型示例，可自行删除',
        'sort'       => 100,
    ],
    // -------------------- 上传设置 --------------------
    [
        'group_code' => 'upload',
        'code'       => 'upload_max_size',
        'title'      => '单文件大小上限(KB)',
        'type'       => 'number',
        'value'      => '10240',
        'options'    => '',
        'tip'        => '0 表示使用 config/freeadmin.php 中的默认值',
        'sort'       => 10,
    ],
    [
        'group_code' => 'upload',
        'code'       => 'upload_allow_ext',
        'title'      => '允许上传后缀',
        'type'       => 'textarea',
        'value'      => 'jpg,jpeg,png,gif,webp,bmp,ico,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,zip,rar,7z,mp3,mp4',
        'options'    => '',
        'tip'        => '英文逗号分隔，可执行后缀永久禁止',
        'sort'       => 20,
    ],
    // -------------------- 接口设置 --------------------
    [
        'group_code' => 'api',
        'code'       => 'api.aes_key',
        'title'      => 'AES-256 密钥',
        'type'       => 'text',
        'value'      => '',
        'options'    => '',
        'tip'        => '必须 32 字节；留空则读取 .env 的 SECURITY.AES_KEY，后台保存将加密入库',
        'sort'       => 10,
    ],
    [
        'group_code' => 'api',
        'code'       => 'api.sign_secret',
        'title'      => '签名密钥',
        'type'       => 'text',
        'value'      => '',
        'options'    => '',
        'tip'        => 'HMAC-SHA256 密钥；留空则读取 .env 的 SECURITY.SIGN_SECRET',
        'sort'       => 20,
    ],
    [
        'group_code' => 'api',
        'code'       => 'api_clients',
        'title'      => 'API 客户端',
        'type'       => 'textarea',
        'value'      => '[{"client_id":"freeadmin_client","client_secret":"freeadmin_secret_123456","remark":"默认联调客户端"}]',
        'options'    => '',
        'tip'        => 'JSON 数组，与 config/freeadmin.php 的 api.clients 合并生效',
        'sort'       => 30,
    ],
];
