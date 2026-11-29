<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | 独立权限脚手架：应用内页面脚本模板（管理员/部门/角色/主体绑定）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

/**
 * 独立权限页面脚本模板
 * 写入 public/static/js/{app}/{admin,dept,role,bind}.js，
 * 由 BaseAdminController::page() 按模板目录自动引入。
 */
class AppAuthScaffoldJs
{
    /**
     * 管理员管理脚本
     * @param string $app
     * @return string
     */
    public static function admin(string $app): string
    {
        return <<<'JS'
/*
 +----------------------------------------------------------------------
 | 管理员管理页面脚本（独立权限体系，由 php think freeadmin:app 生成）
 | 后端契约：
 |   GET  /{app}/admin/index     分页列表（username/nickname/status/subject_id）
 |   GET  /{app}/admin/add       新增页；POST 同地址
 |   GET  /{app}/admin/edit      编辑页；POST 同地址
 |   POST /{app}/admin/delete    ids[]
 |   POST /{app}/admin/status    ids[] + status
 |   POST /{app}/admin/unlock    ids[]
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/admin';
    var cfg = window.FA_PAGE || {};

    /**
     * 列表
     * @returns {void}
     */
    function renderList() {
        var cols = [
            {type: 'checkbox'},
            {field: 'id', title: 'ID', width: 70},
            {field: 'username', title: '登录账号', minWidth: 130},
            {field: 'nickname', title: '昵称', width: 120},
            {field: 'role_names', title: '角色', minWidth: 160, cut: 30},
            {field: 'dept_name', title: '部门', width: 120}
        ];
        if (cfg.subjectEnabled) {
            cols.push({
                field: 'subject_name', title: cfg.subjectTitle || '主体', width: 150,
                templet: function (row) {
                    return row.subject_name
                        ? FA.util.escape(row.subject_name)
                        : '<span class="layui-word-aux">平台级</span>';
                }
            });
        }
        cols.push({field: 'status', title: '状态', width: 95, switch: true, options: {1: '启用', 0: '禁用'}});
        cols.push({field: 'is_super_text', title: '类型', width: 110, align: 'center'});
        cols.push({field: 'last_login_text', title: '最后登录', width: 170});
        cols.push({field: 'create_text', title: '创建时间', width: 170});

        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '管理员',
            pk: 'id',
            titleField: 'username',
            statusAuth: FA.config.app + '/admin/status',
            cols: cols,
            operate: ['edit', 'delete'],
            operateWidth: 150
        });
    }

    /**
     * 表单（新增/编辑）
     * @returns {void}
     */
    function initForm() {
        var ids = window.FA_ROLE_IDS || [];
        if (ids.length) {
            FA.form.setValues({role_ids: ids});
        }
        FA.form.submit({url: base + '/' + FA.config.action});
    }

    var action = FA.config.action;
    if (action === 'add' || action === 'edit') {
        initForm();
    } else {
        renderList();
    }

    return {base: base};
});
JS;
    }

    /**
     * 部门管理脚本
     * @param string $app
     * @return string
     */
    public static function dept(string $app): string
    {
        return <<<'JS'
/*
 +----------------------------------------------------------------------
 | 部门管理页面脚本（独立权限体系，由 php think freeadmin:app 生成）
 | 后端契约：
 |   GET  /{app}/dept/index     树形数据（keyword/status）
 |   GET  /{app}/dept/add       新增页；POST 同地址（支持 ?pid= 预选上级）
 |   GET  /{app}/dept/edit      编辑页；POST 同地址
 |   POST /{app}/dept/delete    单个 id
 |   POST /{app}/dept/status    ids[] + status
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/dept';
    var cfg = window.FA_PAGE || {};

    /**
     * 列表（树形表格）
     * @returns {void}
     */
    function renderList() {
        FA.table.tool('addChild', {
            text: '子部门',
            className: 'layui-btn-primary',
            icon: 'layui-icon-add-circle',
            auth: FA.config.app + '/dept/add'
        });

        var cols = [
            {field: 'name', title: '部门名称', minWidth: 220},
            {field: 'code', title: '编码', width: 120},
            {field: 'leader', title: '负责人', width: 110},
            {field: 'phone', title: '联系电话', width: 140}
        ];
        if (cfg.subjectEnabled) {
            cols.push({
                field: 'subject_name', title: cfg.subjectTitle || '主体', width: 150,
                templet: function (row) {
                    return row.subject_name
                        ? FA.util.escape(row.subject_name)
                        : '<span class="layui-word-aux">平台级</span>';
                }
            });
        }
        cols.push({field: 'sort', title: '排序', width: 80, align: 'center'});
        cols.push({field: 'status', title: '状态', width: 90, switch: true, options: {1: '启用', 0: '禁用'}});
        cols.push({field: 'create_text', title: '创建时间', width: 170});

        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '部门',
            pk: 'id',
            titleField: 'name',
            page: false,
            tree: {},
            statusAuth: FA.config.app + '/dept/status',
            cols: cols,
            operate: ['addChild', 'edit', 'delete'],
            operateWidth: 200,
            ops: {
                addChild: function (ctx) {
                    FA.modal.open(base + '/add?pid=' + ctx.id, '新增子部门 - ' + ctx.row.name);
                },
                delete: function (ctx) {
                    FA.modal.confirm('确认删除部门【' + ctx.row.name + '】？存在下级或管理员时将无法删除。', function () {
                        FA.request.post(base + '/delete', {id: ctx.id}, function (data, res) {
                            FA.modal.success(res.msg || '已删除', function () {
                                FA.table.reload(null, 1);
                            });
                        });
                    });
                }
            }
        });
    }

    /**
     * 新增时按 URL 参数预选上级部门
     * @returns {void}
     */
    function prefillPid() {
        var pid = FA.util.query('pid');
        if (!pid) {
            return;
        }
        var select = FA.$('#fa-form').find('select[name="pid"]');
        if (select.length && select.find('option[value="' + pid + '"]').length) {
            select.val(pid);
            FA.form.render('#fa-form', 'select');
        }
    }

    var action = FA.config.action;
    if (action === 'add' || action === 'edit') {
        prefillPid();
        FA.form.submit({url: base + '/' + action});
    } else {
        renderList();
    }

    return {base: base};
});
JS;
    }

    /**
     * 角色管理脚本
     * @param string $app
     * @return string
     */
    public static function role(string $app): string
    {
        return <<<'JS'
/*
 +----------------------------------------------------------------------
 | 角色管理页面脚本（独立权限体系，由 php think freeadmin:app 生成）
 | 后端契约：
 |   GET  /{app}/role/index      分页列表（name/status/subject_id）
 |   GET  /{app}/role/add        新增页；POST 同地址
 |   GET  /{app}/role/edit       编辑页；POST 同地址
 |   POST /{app}/role/delete     ids[]
 |   POST /{app}/role/status     ids[] + status
 |   GET  /{app}/role/auth?id=  权限分配页；POST 同地址（node_ids）
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request', 'fa.tree'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/role';
    var cfg = window.FA_PAGE || {};

    /**
     * 列表
     * @returns {void}
     */
    function renderList() {
        var cols = [
            {type: 'checkbox'},
            {field: 'id', title: 'ID', width: 70},
            {field: 'name', title: '角色名称', minWidth: 160},
            {
                field: 'pid_name', title: '上级角色', width: 140, templet: function (row) {
                    return row.pid_name
                        ? FA.util.escape(row.pid_name)
                        : '<span class="layui-word-aux">顶级角色</span>';
                }
            }
        ];
        if (cfg.subjectEnabled) {
            cols.push({
                field: 'subject_name', title: cfg.subjectTitle || '主体', width: 150,
                templet: function (row) {
                    return row.subject_name
                        ? FA.util.escape(row.subject_name)
                        : '<span class="layui-word-aux">平台级</span>';
                }
            });
        }
        cols.push({field: 'node_count', title: '权限节点', width: 100, align: 'center'});
        cols.push({field: 'admin_count', title: '管理员', width: 90, align: 'center'});
        cols.push({field: 'remark', title: '备注', minWidth: 160, cut: 30});
        cols.push({field: 'sort', title: '排序', width: 80, align: 'center'});
        cols.push({field: 'status', title: '状态', width: 95, switch: true, options: {1: '启用', 0: '禁用'}});
        cols.push({field: 'create_text', title: '创建时间', width: 170});

        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '角色',
            pk: 'id',
            titleField: 'name',
            statusAuth: FA.config.app + '/role/status',
            cols: cols,
            operate: ['auth', 'edit', 'delete'],
            operateWidth: 220,
            ops: {
                auth: function (ctx) {
                    FA.modal.open(base + '/auth?id=' + ctx.id, '权限分配 - ' + ctx.row.name);
                }
            }
        });
    }

    /**
     * 权限分配页
     * @returns {void}
     */
    function renderAuth() {
        var $ = FA.$;
        var conf = window.FA_ROLE_AUTH || {nodes: [], checked: [], roleId: 0};
        var box = '#fa-node-tree';

        FA.tree.render({
            elem: box,
            data: conf.nodes || [],
            checked: conf.checked || [],
            spread: true,
            onCheck: function () {
                FA.tree.sync({
                    tree: box,
                    input: '#fa-node-ids',
                    tip: '#fa-check-count',
                    text: '已选 %s 个节点'
                });
            }
        });

        $('#fa-tree-expand').on('click', function () {
            FA.tree.spreadAll(box, true);
        });
        $('#fa-tree-fold').on('click', function () {
            FA.tree.spreadAll(box, false);
        });
        $('#fa-tree-check').on('click', function () {
            FA.tree.setAll(box, true);
        });
        $('#fa-tree-uncheck').on('click', function () {
            FA.tree.setAll(box, false);
            FA.modal.msg('已清空勾选', {icon: 0});
        });

        FA.form.submit({
            elem: '#fa-auth-form',
            filter: 'fa-auth-submit',
            url: conf.treeUrl || (base + '/auth'),
            confirm: '将覆盖该角色的全部权限设置，确认保存？',
            before: function (field) {
                field.node_ids = FA.tree.sync({
                    tree: box,
                    input: '#fa-node-ids',
                    tip: '#fa-check-count',
                    text: '已选 %s 个节点'
                }).join(',');
                return true;
            }
        });
    }

    var action = FA.config.action;
    if (action === 'auth') {
        renderAuth();
    } else if (action === 'add' || action === 'edit') {
        FA.form.submit({url: base + '/' + action});
    } else {
        renderList();
    }

    return {base: base};
});
JS;
    }

    /**
     * 主体绑定脚本（继承权限 + 主体绑定）
     * @param string $app
     * @return string
     */
    public static function bind(string $app): string
    {
        return <<<'JS'
/*
 +----------------------------------------------------------------------
 | 主体绑定页面脚本（继承权限 + 主体绑定，由 php think freeadmin:app 生成）
 | 后端契约：
 |   GET  /{app}/bind/index     分页列表（keyword）
 |   GET  /{app}/bind/add       新增页；POST 同地址
 |   GET  /{app}/bind/edit      编辑页；POST 同地址
 |   POST /{app}/bind/delete    ids[]
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/bind';
    var cfg = window.FA_PAGE || {};

    /**
     * 列表
     * @returns {void}
     */
    function renderList() {
        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '主体绑定',
            pk: 'id',
            titleField: 'admin_name',
            cols: [
                {type: 'checkbox'},
                {field: 'id', title: 'ID', width: 80},
                {field: 'admin_name', title: '管理员', minWidth: 200},
                {field: 'subject_name', title: cfg.subjectTitle || '主体', minWidth: 200},
                {field: 'create_text', title: '绑定时间', width: 170},
                {field: 'update_text', title: '更新时间', width: 170}
            ],
            operate: ['edit', 'delete'],
            operateWidth: 150
        });
    }

    var action = FA.config.action;
    if (action === 'add' || action === 'edit') {
        FA.form.submit({url: base + '/' + action});
    } else {
        renderList();
    }

    return {base: base};
});
JS;
    }
}
