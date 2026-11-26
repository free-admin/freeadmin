<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 初始化数据：字典类型 + 字典项（fa_dict_type / fa_dict_item）
// | items 由安装命令解析为 fa_dict_item，并按 type_id + value 幂等写入
// +----------------------------------------------------------------------

declare(strict_types=1);

return [
    [
        'name'   => '通用状态',
        'code'   => 'status',
        'remark' => '框架内置：列表开关、标签渲染通用字典',
        'status' => 1,
        'items'  => [
            ['label' => '启用', 'value' => '1', 'css_class' => 'layui-bg-green', 'sort' => 10, 'status' => 1],
            ['label' => '禁用', 'value' => '0', 'css_class' => 'layui-bg-gray', 'sort' => 20, 'status' => 1],
        ],
    ],
    [
        'name'   => '是/否',
        'code'   => 'yesno',
        'remark' => '布尔型展示字典',
        'status' => 1,
        'items'  => [
            ['label' => '是', 'value' => '1', 'css_class' => 'layui-bg-blue', 'sort' => 10, 'status' => 1],
            ['label' => '否', 'value' => '0', 'css_class' => 'layui-bg-gray', 'sort' => 20, 'status' => 1],
        ],
    ],
    [
        'name'   => '菜单类型',
        'code'   => 'menu_type',
        'remark' => '菜单管理页类型列标签',
        'status' => 1,
        'items'  => [
            ['label' => '目录', 'value' => '0', 'css_class' => 'layui-bg-orange', 'sort' => 10, 'status' => 1],
            ['label' => '菜单', 'value' => '1', 'css_class' => 'layui-bg-green', 'sort' => 20, 'status' => 1],
            ['label' => '按钮', 'value' => '2', 'css_class' => 'layui-bg-blue', 'sort' => 30, 'status' => 1],
        ],
    ],
    [
        'name'   => '接口加密方式',
        'code'   => 'api_encrypt',
        'remark' => '接口日志页展示是否加密',
        'status' => 1,
        'items'  => [
            ['label' => '明文', 'value' => '0', 'css_class' => 'layui-bg-gray', 'sort' => 10, 'status' => 1],
            ['label' => '加密', 'value' => '1', 'css_class' => 'layui-bg-red', 'sort' => 20, 'status' => 1],
        ],
    ],
    [
        'name'   => '演示字典',
        'code'   => 'demo_flag',
        'remark' => 'CRUD 生成器与字典组件联调用，可自行删除',
        'status' => 1,
        'items'  => [
            ['label' => '默认', 'value' => 'default', 'css_class' => 'layui-bg-blue', 'sort' => 10, 'status' => 1],
            ['label' => '推荐', 'value' => 'recommend', 'css_class' => 'layui-bg-green', 'sort' => 20, 'status' => 1],
            ['label' => '禁用', 'value' => 'ban', 'css_class' => 'layui-bg-gray', 'sort' => 30, 'status' => 1],
        ],
    ],
];
