/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 客户端会员页面脚本
 | 覆盖动作：index（列表）、edit（编辑）、tokens（登录令牌）
 | 后端契约：
 |   GET  /admin/member/index       分页列表（keyword/status）
 |   POST /admin/member/edit        保存资料（password 留空不修改）
 |   POST /admin/member/status      ids[]/status（禁用会失效令牌）
 |   POST /admin/member/reset_pwd   id/password（重置后令牌失效）
 |   POST /admin/member/delete      ids[]
 |   GET  /admin/member/tokens      令牌列表（user_id，AJAX 返回分页数据）
 |   POST /admin/member/revoke      ids[]（强制下线）
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/member';

    /**
     * 会员列表
     * @returns {void}
     */
    function renderList() {
        FA.table.tool('reset_pwd', {text: '重置密码', className: 'layui-btn-warm', icon: 'layui-icon-key'});
        FA.table.tool('tokens', {text: '令牌', className: 'layui-btn-primary', icon: 'layui-icon-vercode'});

        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '会员',
            pk: 'id',
            titleField: 'username',
            cols: [
                {type: 'checkbox', fixed: 'left'},
                {field: 'id', title: 'ID', width: 70},
                {field: 'avatar', title: '头像', width: 70, align: 'center', image: true},
                {field: 'username', title: '用户名', minWidth: 140},
                {field: 'nickname', title: '昵称', minWidth: 120, cut: 14},
                {field: 'mobile', title: '手机号', width: 130},
                {field: 'gender_text', title: '性别', width: 70, align: 'center'},
                {field: 'social_text', title: '社交绑定', minWidth: 180, cut: 22},
                {
                    field: 'status', title: '状态', width: 95, align: 'center',
                    switch: true, options: {1: '启用', 0: '禁用'}
                },
                {field: 'last_login_text', title: '最后登录', width: 165},
                {field: 'create_text', title: '注册时间', width: 165}
            ],
            operate: ['edit', 'reset_pwd', 'tokens', 'delete'],
            operateWidth: 280,
            ops: {
                reset_pwd: function (ctx) {
                    FA.modal.prompt({
                        title: '重置密码 - ' + (ctx.row.nickname || ctx.row.username),
                        fields: [{
                            name: 'password',
                            label: '新密码',
                            type: 'password',
                            placeholder: '6-64 位'
                        }],
                        onSubmit: function (data, close) {
                            var password = String(data.password || '');
                            if (password.length < 6 || password.length > 64) {
                                FA.modal.msg('密码长度需为 6-64 位', {icon: 2});
                                return;
                            }
                            FA.request.post(base + '/reset_pwd', {id: ctx.id, password: password}, function (resData, res) {
                                close();
                                FA.modal.success(res.msg || '密码已重置', function () {
                                    FA.table.reload();
                                });
                            });
                        }
                    });
                },
                tokens: function (ctx) {
                    FA.modal.open(base + '/tokens?user_id=' + ctx.id, '登录令牌 - ' + (ctx.row.nickname || ctx.row.username), {
                        area: ['980px', '82%']
                    });
                }
            }
        });
    }

    /**
     * 令牌列表
     * @returns {void}
     */
    function renderTokens() {
        FA.table.tool('revoke', {text: '下线', className: 'layui-btn-danger', icon: 'layui-icon-unlink'});
        var userId = String(FA.$('#tokens-user-id').val() || '');

        FA.table.render({
            elem: '#table',
            url: base + '/tokens?user_id=' + encodeURIComponent(userId),
            toolbar: '#toolbar',
            title: '令牌',
            pk: 'id',
            titleField: 'id',
            cols: [
                {type: 'checkbox', fixed: 'left'},
                {field: 'id', title: 'ID', width: 70},
                {field: 'platform_text', title: '登录端', width: 90, align: 'center'},
                {field: 'token', title: '访问令牌', minWidth: 260, cut: 36},
                {
                    field: 'status_text', title: '状态', width: 85, align: 'center', tag: true,
                    options: {'有效': '有效', '已失效': '已失效'},
                    colors: {'有效': 'layui-bg-green', '已失效': 'layui-bg-gray'}
                },
                {field: 'expire_text', title: '过期时间', width: 165},
                {
                    field: 'expired', title: '是否过期', width: 95, align: 'center', tag: true,
                    options: {1: '已过期', 0: '未过期'},
                    colors: {1: 'layui-bg-orange', 0: 'layui-bg-green'}
                },
                {field: 'refresh_expire_text', title: '刷新令牌有效期', width: 175},
                {field: 'ip', title: '签发IP', width: 130},
                {field: 'create_text', title: '签发时间', width: 165}
            ],
            operate: ['revoke'],
            operateWidth: 120,
            ops: {
                revoke: function (ctx) {
                    FA.modal.confirm('确认下线该令牌？客户端需要重新登录。', function () {
                        FA.request.post(base + '/revoke', {ids: [ctx.id]}, function (resData, res) {
                            FA.modal.success(res.msg || '已下线', function () {
                                FA.table.reload();
                            });
                        });
                    });
                }
            }
        });
    }

    var action = FA.config.action;
    if (action === 'edit') {
        FA.form.submit({url: base + '/edit'});
    } else if (action === 'tokens') {
        renderTokens();
    } else {
        renderList();
    }

    return {base: base};
});