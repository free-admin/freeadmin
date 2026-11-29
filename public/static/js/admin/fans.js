/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 微信粉丝页面脚本
 | 覆盖动作：index（列表）
 | 后端契约：
 |   GET  /admin/fans/index    分页列表（account_id/keyword/subscribe）
 |   POST /admin/fans/sync     account_id（按公众号同步粉丝）
 |   POST /admin/fans/remark   id/remark（同时同步到微信公众平台）
 |   POST /admin/fans/delete   ids[]
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/fans';

    /**
     * 读取搜索表单中选中的公众号
     * @returns {string}
     */
    function selectedAccount() {
        return String(FA.$('#search-form select[name="account_id"]').val() || '');
    }

    /**
     * 粉丝列表
     * @returns {void}
     */
    function renderList() {
        FA.table.tool('remark', {text: '备注', className: 'layui-btn-primary', icon: 'layui-icon-edit'});
        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '粉丝',
            pk: 'id',
            titleField: 'nickname',
            cols: [
                {type: 'checkbox', fixed: 'left'},
                {field: 'id', title: 'ID', width: 70},
                {field: 'avatar', title: '头像', width: 70, align: 'center', image: true},
                {field: 'nickname', title: '昵称', minWidth: 150, cut: 18},
                {field: 'account_name', title: '公众号', width: 150, cut: 14},
                {field: 'openid', title: 'OpenID', minWidth: 200, cut: 26},
                {field: 'unionid', title: 'UnionID', minWidth: 180, cut: 24},
                {field: 'gender_text', title: '性别', width: 70, align: 'center'},
                {field: 'city', title: '城市', width: 110},
                {
                    field: 'subscribe_text', title: '关注', width: 85, align: 'center', tag: true,
                    options: {'已关注': '已关注', '未关注': '未关注'},
                    colors: {'已关注': 'layui-bg-green', '未关注': 'layui-bg-gray'}
                },
                {field: 'subscribe_time_text', title: '关注时间', width: 165},
                {field: 'user_label', title: '绑定会员', width: 130, cut: 12},
                {field: 'remark', title: '备注', width: 120, cut: 12}
            ],
            operate: ['remark', 'delete'],
            operateWidth: 150,
            ops: {
                sync: function (ctx) {
                    var accountId = selectedAccount();
                    if (accountId === '') {
                        FA.modal.msg('请先在搜索条件中选择要同步的公众号账号', {icon: 0});
                        return;
                    }
                    FA.modal.confirm('将从微信拉取该公众号的粉丝资料并写入本地，确认继续？', function () {
                        FA.request.post(base + '/sync', {account_id: accountId}, function (data, res) {
                            FA.modal.success(res.msg || '同步完成', function () {
                                FA.table.reload(null, 1);
                            });
                        });
                    });
                },
                remark: function (ctx) {
                    FA.modal.prompt({
                        title: '修改备注 - ' + (ctx.row.nickname || ctx.row.openid),
                        fields: [{
                            name: 'remark',
                            label: '备注',
                            value: ctx.row.remark || '',
                            placeholder: '最多 30 字，将同步到微信公众平台'
                        }],
                        onSubmit: function (data, close) {
                            FA.request.post(base + '/remark', {id: ctx.id, remark: data.remark}, function (resData, res) {
                                close();
                                FA.modal.success(res.msg || '备注已保存', function () {
                                    FA.table.reload();
                                });
                            });
                        }
                    });
                }
            }
        });
    }

    if (FA.config.action === 'index') {
        renderList();
    }

    return {base: base};
});