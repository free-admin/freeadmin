/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 管理员管理页面脚本
 | 覆盖动作：index（列表）、add（新增）、edit（编辑）、reset_pwd（重置密码）、log（登录日志）
 | 后端契约：
 |   GET  /admin/admin/index      列表数据
 |   POST /admin/admin/add        新增
 |   POST /admin/admin/edit       编辑
 |   POST /admin/admin/delete     删除（ids[]）
 |   POST /admin/admin/status     状态（ids[]、status）
 |   POST /admin/admin/unlock     解锁（ids[]）
 |   POST /admin/admin/kick       强制下线（ids[]）
 |   GET  /admin/admin/reset_pwd  重置密码页　POST 同地址提交 id+password
 |   GET  /admin/admin/log        登录日志数据
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/admin';

    // 行内“重置密码”按钮：打开弹层页，表单由 reset 动作渲染
    FA.table.tool('reset', {
        text: '重置密码',
        className: 'layui-btn-warm',
        icon: 'layui-icon-key',
        auth: FA.config.app + '/admin/reset_pwd',
        handler: function (row) {
            FA.modal.open(base + '/reset_pwd?id=' + row.id, '重置密码 - ' + row.username, {area: ['560px', '360px']});
        }
    });

    // 行内“强制下线”按钮：清空登录令牌，目标账号下次请求即失效
    FA.table.tool('kick', {
        text: '强制下线',
        className: 'layui-btn-danger',
        icon: 'layui-icon-logout',
        auth: FA.config.app + '/admin/kick',
        handler: function (row) {
            FA.modal.confirm('确认强制下线账号【' + row.username + '】？该账号当前会话将立即失效。', function () {
                FA.request.post(base + '/kick', {ids: [row.id]}, function (data, res) {
                    FA.modal.success(res.msg || '已下线', function () {
                        FA.table.reload(null, 1);
                    });
                });
            });
        }
    });

    /* ---------------------------- 列表页 ---------------------------- */

    function renderList() {
        FA.table.render({
            elem: '#table',
            url: base + '/index',
            title: '管理员',
            toolbar: '#toolbar',
            searchForm: '#search-form',
            pk: 'id',
            titleField: 'username',
            statusAuth: FA.config.app + '/admin/status',
            cols: [
                {type: 'checkbox', fixed: 'left'},
                {field: 'id', title: 'ID', width: 70, sort: true},
                {field: 'username', title: '登录账号', width: 130, sort: true},
                {field: 'nickname', title: '昵称', width: 130},
                {field: 'avatar', title: '头像', width: 80, image: true},
                {field: 'mobile', title: '手机号', width: 120},
                {field: 'email', title: '邮箱', width: 170, cut: 22},
                {field: 'role_names', title: '所属角色', width: 150, cut: 16},
                {field: 'dept_name', title: '所属部门', width: 120},
                {field: 'is_super_text', title: '账号类型', width: 100},
                {field: 'status', title: '状态', width: 90, switch: true, options: {1: '启用', 0: '禁用'}},
                {field: 'lock_text', title: '登录锁定', width: 170},
                {field: 'last_login_text', title: '最后登录', width: 160, sort: true},
                {field: 'create_time', title: '创建时间', width: 160, time: true, sort: true}
            ],
            operate: ['edit', 'reset', 'unlock', 'kick', 'delete'],
            operateWidth: 420,
            ops: {
                batchKick: function (ctx) {
                    var ids = ctx.ids || [];
                    if (ids.length === 0) {
                        FA.modal.msg('请先勾选要下线的账号', {icon: 0});
                        return;
                    }
                    FA.modal.confirm('确认强制下线选中的 ' + ids.length + ' 个账号？其当前会话将立即失效。', function () {
                        FA.request.batch(base + '/kick', ids, {}, function () {
                            FA.table.reload(null, 1);
                        });
                    });
                }
            }
        });
    }

    /* ---------------------------- 登录日志页 ---------------------------- */

    function renderLoginLog() {
        FA.table.render({
            elem: '#table',
            url: base + '/log',
            title: '登录日志',
            searchForm: '#search-form',
            pk: 'id',
            cols: [
                {field: 'id', title: 'ID', width: 80},
                {field: 'username', title: '登录账号', width: 150},
                {field: 'ip', title: 'IP 地址', width: 150},
                {field: 'status', title: '结果', width: 90, options: {1: '成功', 0: '失败'}, tag: true,
                    colors: {1: 'layui-bg-green', 0: 'layui-bg-red'}},
                {field: 'msg', title: '说明', width: 200, cut: 20},
                {field: 'ua', title: 'User-Agent', minWidth: 220, cut: 60},
                {field: 'create_time', title: '登录时间', width: 170, time: true}
            ]
        });
    }

    /* ---------------------------- 表单页 ---------------------------- */

    /**
     * 勾选已分配角色（编辑页由服务端输出 #fa-role-ids 的 JSON 数组）
     * @returns {void}
     */
    function checkRoles() {
        var $ = FA.$;
        var box = $('#fa-role-ids');
        if (!box.length) {
            return;
        }
        var ids = [];
        try {
            ids = JSON.parse(box.val() || '[]');
        } catch (e) {
            ids = [];
        }
        if (!ids.length) {
            return;
        }
        $('#fa-form').find('input[name="role_ids[]"]').each(function () {
            var el = $(this);
            for (var i = 0; i < ids.length; i++) {
                if (String(ids[i]) === String(el.val())) {
                    el.prop('checked', true);
                    break;
                }
            }
        });
        FA.form.render('#fa-form', 'checkbox');
    }

    /* ---------------------------- 入口 ---------------------------- */

    var action = FA.config.action;

    if (action === 'log') {
        renderLoginLog();
    } else if (action === 'add') {
        FA.form.submit({url: base + '/add'});
    } else if (action === 'edit') {
        checkRoles();
        FA.form.submit({url: base + '/edit'});
    } else if (action === 'reset_pwd') {
        // reset.html 的提交按钮 lay-filter="fa-reset"，两次密码一致性由 FA.form 校验
        FA.form.submit({url: base + '/reset_pwd', filter: 'fa-reset'});
    } else {
        renderList();
    }

    return {base: base};
});
