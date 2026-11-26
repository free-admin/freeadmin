/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 部门管理页面脚本
 | 覆盖动作：index（树形列表）、add/edit（共用表单）
 | 后端契约：
 |   GET  /admin/dept/index         树形数据（keyword/status）
 |   POST /admin/dept/add           pid/name/code/leader/phone/sort/status/remark
 |   POST /admin/dept/edit          id + 同上
 |   POST /admin/dept/delete        单个 id
 |   POST /admin/dept/status        ids[]/status
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/dept';
    var expanded = false;

    function renderList() {
        FA.table.tool('addChild', {
            text: '子部门',
            className: 'layui-btn-primary',
            icon: 'layui-icon-add-circle',
            auth: FA.config.app + '/dept/add'
        });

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
            cols: [
                {field: 'name', title: '部门名称', minWidth: 220},
                {field: 'code', title: '编码', width: 120},
                {field: 'leader', title: '负责人', width: 110},
                {field: 'phone', title: '联系电话', width: 140},
                {field: 'sort', title: '排序', width: 80, align: 'center'},
                {field: 'status', title: '状态', width: 90, switch: true, options: {1: '启用', 0: '禁用'}},
                {field: 'create_text', title: '创建时间', width: 170}
            ],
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
                },
                expand: function () {
                    expanded = !expanded;
                    FA.table.expandAll(expanded);
                }
            }
        });
    }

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