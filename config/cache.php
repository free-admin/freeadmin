<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 缓存配置（默认文件缓存，可切换 Redis）
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    // 默认缓存驱动
    'default' => env('cache.driver', 'file'),

    // 缓存连接方式配置
    'stores'  => [
        'file' => [
            // 驱动
            'type'       => 'File',
            // 缓存保存目录
            'path'       => '',
            // 缓存前缀
            'prefix'     => 'fa_',
            // 缓存有效期 0 表示永久缓存
            'expire'     => 0,
            // 缓存标签前缀
            'tag_prefix' => 'tag:',
            // 序列化机制
            'serialize'  => [],
        ],
        // 如需 Redis：在 .env 设置 CACHE_DRIVER=redis 并填写下列参数
        'redis' => [
            'type'       => 'redis',
            'host'       => env('cache.redis_host', '127.0.0.1'),
            'port'       => (int) env('cache.redis_port', 6379),
            'password'   => env('cache.redis_password', ''),
            'select'     => (int) env('cache.redis_select', 0),
            'timeout'    => 0,
            'expire'     => 0,
            'persistent' => false,
            'prefix'     => 'fa_',
            'tag_prefix' => 'tag:',
            'serialize'  => [],
        ],
    ],
];
