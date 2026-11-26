<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 视图配置
// | 约束：view_path 留空 => 模板解析到【当前应用目录/view】
// |       严禁使用根目录公共 view 目录、严禁跨应用引用视图
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    // 模板引擎类型使用 Think（ThinkPHP 官方 think-template）
    'type'          => 'Think',
    // 自动模板规则：1 = 控制器/操作 小写下划线；2 = action_name
    'auto_rule'     => 1,
    // 模板目录名（留空表示使用 应用目录/view，绝不使用公共目录）
    'view_base'     => '',
    'view_path'     => '',
    // 模板后缀名
    'view_suffix'   => 'html',
    // 模板文件名分隔符
    'view_depr'     => DIRECTORY_SEPARATOR,
    // 模板引擎普通标签开始标记
    'tpl_begin'     => '{',
    // 模板引擎普通标签结束标记
    'tpl_end'       => '}',
    // 标签库标签开始标记
    'taglib_begin'  => '{',
    // 标签库标签结束标记
    'taglib_end'    => '}',
    // 预先加载的标签库（true = 自动检测内置 cx 标签库）
    'taglib_load'   => true,
    // 内置标签库
    'taglib_build_in' => 'cx',
    // 是否开启模板编译缓存
    'tpl_cache'     => env('app_debug', false) ? false : true,
    // 默认输出过滤：置空，视图内一律显式写 |htmlentities 转义、|raw 输出原始内容
    // （think-template 的默认值是 htmlentities，若不置空会与显式过滤器叠加造成二次转义）
    'default_filter' => '',
    // 模板内禁止使用的函数
    'tpl_deny_func_list' => 'echo,exit,setcookie,header',
];
