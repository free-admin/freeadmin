/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 角色管理页面脚本
 | 覆盖动作：index（列表）、add（新增）、edit（编辑）、auth（权限分配）
 | 后端契约（动作名逐字匹配）：
 |   GET  /admin/role/index      分页列表（name/status）
 |   POST /admin/role/add        pid/name/remark/sort/status/data_scope/dept_ids[]
 |   POST /admin/role/edit       id + 同上
 |   POST /admin/role/delete     ids[]
 |   POST /admin/role/status     ids[] + status
 |   GET  /admin/role/auth?id=   权限分配页（window.FA_AUTH 注入节点树与已选节点）
 |   POST /admin/role/auth       id + node_ids（逗号分隔字符串或数组）
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request', 'fa.tree'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/role';

    /* ---------------------------- 列表 ---------------------------- */

    function renderList() {
        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '角色',
            pk: 'id',
            titleField: 'name',
            cols: [
                {type: 'checkbox'},
                {field: 'id', title: 'ID', width: 80},
                {field: 'name', title: '角色名称', minWidth: 160},
                {
                    field: 'pid_name', title: '上级角色', width: 140, templet: function (row) {
                        return row.pid_name
                            ? FA.util.escape(row.pid_name)
                            : '<span class="layui-word-aux">顶级角色</span>';
                    }
                },
                {field: 'node_count', title: '权限节点', width: 100, align: 'center'},
                {field: 'admin_count', title: '管理员', width: 90, align: 'center'},
                {field: 'data_scope_text', title: '数据权限', width: 130},
                {field: 'remark', title: '备注', minWidth: 160, cut: 30},
                {field: 'sort', title: '排序', width: 80, align: 'center'},
                {
                    field: 'status', title: '状态', width: 100, align: 'center',
                    switch: true, options: {1: '启用', 0: '禁用'}
                },
                {field: 'create_text', title: '创建时间', width: 170}
            ],
            operate: ['auth', 'edit', 'delete'],
            operateWidth: 220,
            ops: {
                auth: function (ctx) {
                    FA.modal.open(base + '/auth?id=' + ctx.id, '权限分配 - ' + ctx.row.name);
                }
            }
        });
    }

    /* ---------------------------- 权限分配 ---------------------------- */

    function renderAuth() {
        var $ = FA.$;
        var conf = window.FA_AUTH || {nodes: [], checked: [], roleId: 0};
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

        // 切换应用：重新进入本页，由后端按 app 过滤节点树
        FA.layui.form.on('select(fa-app-filter)', function (data) {
            window.location.href = FA.url(FA.append(conf.treeUrl || (base + '/auth'), {
                id: conf.roleId,
                app: data.value || ''
            }));
        });

        FA.form.submit({
            elem: '#fa-auth-form',
            filter: 'fa-auth-submit',
            url: conf.treeUrl || (base + '/auth'),
            confirm: '将覆盖该角色的全部权限设置，确认保存？',
            before: function (field) {
                // 以树当前勾选结果为准，避免隐藏域与视图不同步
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

    /* ---------------------------- 表单：数据权限 ---------------------------- */

    /**
     * 数据范围切换：选中“自定义部门”时显示部门多选，并回显已选部门
     * @returns {void}
     */
    function scopeForm() {
        var $ = FA.$;
        var select = $('#fa-form select[name="data_scope"]');
        if (!select.length) {
            return;
        }
        var box = $('#fa-dept-scope');

        function toggle() {
            if (String(select.val()) === '4') {
                box.show();
            } else {
                box.hide();
            }
        }

        // 编辑页回显已选部门
        var json = $('#fa-dept-ids');
        if (json.length) {
            var ids = [];
            try {
                ids = JSON.parse(json.val() || '[]');
            } catch (e) {
                ids = [];
            }
            if (ids.length) {
                $('#fa-form').find('input[name="dept_ids[]"]').each(function () {
                    var el = $(this);
                    if (ids.indexOf(parseInt(el.val(), 10)) >= 0) {
                        el.prop('checked', true);
                    }
                });
                FA.form.render('#fa-form', 'checkbox');
            }
        }

        FA.layui.form.on('select(fa-data-scope)', toggle);
        toggle();
    }

    /* ---------------------------- 入口 ---------------------------- */

    var action = FA.config.action;

    if (action === 'add') {
        scopeForm();
        FA.form.submit({url: base + '/add'});
    } else if (action === 'edit') {
        scopeForm();
        FA.form.submit({url: base + '/edit'});
    } else if (action === 'auth') {
        renderAuth();
    } else {
        renderList();
    }

    return {base: base};
});
