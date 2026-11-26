<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 初始化数据：配置分组（fa_config_group）
// | 由 php think freeadmin:install 读取，按 code 幂等写入
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    [
        'name' => '站点设置',
        'code' => 'site',
        'icon' => 'layui-icon-home',
        'sort' => 10,
    ],
    [
        'name' => '系统参数',
        'code' => 'system',
        'icon' => 'layui-icon-set',
        'sort' => 20,
    ],
    [
        'name' => '上传设置',
        'code' => 'upload',
        'icon' => 'layui-icon-upload-drag',
        'sort' => 30,
    ],
    [
        'name' => '接口设置',
        'code' => 'api',
        'icon' => 'layui-icon-transfer',
        'sort' => 40,
    ],
    [
        'name' => '安全设置',
        'code' => 'safe',
        'icon' => 'layui-icon-vercode',
        'sort' => 50,
    ],
    [
        'name' => '短信设置',
        'code' => 'sms',
        'icon' => 'layui-icon-cellphone',
        'sort' => 60,
    ],
    [
        'name' => '邮件设置',
        'code' => 'mail',
        'icon' => 'layui-icon-email',
        'sort' => 70,
    ],
    [
        'name' => '存储设置',
        'code' => 'storage',
        'icon' => 'layui-icon-cloud',
        'sort' => 80,
    ],
];
