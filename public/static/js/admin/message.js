/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 站内消息页面脚本
 | 覆盖动作：index（收件箱/发件箱）、send（发送）、detail（详情）
 | 后端契约：
 |   GET  /admin/message/index     分页列表（box/keyword/type/is_read）
 |   POST /admin/message/send      title/content/type/link/receiver_ids[]/send_all/send_self
 |   GET  /admin/message/detail    详情（自动标记已读）
 |   POST /admin/message/read      ids[]
 |   POST /admin/message/read_all  全部已读
 |   POST /admin/message/delete    ids[]
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request', 'fa.markdown'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/message';

    function renderList() {
        FA.table.tool('read', {
            text: '标记已读',
            className: 'layui-btn-warm',
            icon: 'layui-icon-ok-circle',
            auth: FA.config.app + '/message/read',
            handler: function (row) {
                FA.request.post(base + '/read', {ids: [row.id]}, function (data, res) {
                    FA.modal.msg(res.msg || '已标记为已读', {icon: 1});
                    FA.table.reload(null, 1);
                });
            }
        });

        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '消息',
            pk: 'id',
            titleField: 'title',
            cols: [
                {type: 'checkbox', fixed: 'left'},
                {field: 'id', title: 'ID', width: 70},
                {field: 'title', title: '标题', minWidth: 200, cut: 30},
                {field: 'sender_name', title: '发送人', width: 110},
                {field: 'receiver_name', title: '接收人', width: 110},
                {field: 'type_text', title: '类型', width: 100},
                {field: 'summary', title: '摘要', minWidth: 200, cut: 40},
                {
                    field: 'is_read', title: '状态', width: 90, align: 'center',
                    options: {1: '已读', 0: '未读'}, tag: true,
                    colors: {1: 'layui-bg-gray', 0: 'layui-bg-orange'}
                },
                {field: 'create_text', title: '发送时间', width: 170}
            ],
            operate: ['detail', 'read', 'delete'],
            operateWidth: 220,
            ops: {
                send: function () {
                    FA.modal.open(base + '/send', '发送消息');
                },
                readAll: function () {
                    FA.modal.confirm('确认将全部未读消息标记为已读？', function () {
                        FA.request.post(base + '/read_all', {}, function (data, res) {
                            FA.modal.success(res.msg || '已全部标记为已读', function () {
                                FA.table.reload(null, 1);
                            });
                        });
                    });
                },
                detail: function (ctx) {
                    FA.modal.open(base + '/detail?id=' + ctx.id, '消息详情', {
                        area: ['760px', '80%'],
                        end: function () {
                            FA.table.reload(null, 1);
                        }
                    });
                }
            }
        });
    }

    /**
     * 发送页：全部/指定接收人切换
     * @returns {void}
     */
    function receiverToggle() {
        var $ = FA.$;
        var box = $('#fa-receivers');
        if (!box.length) {
            return;
        }
        FA.layui.form.on('switch(fa-send-all)', function (data) {
            box.toggle(!data.elem.checked);
        });
    }

    var action = FA.config.action;
    if (action === 'send') {
        receiverToggle();
        FA.form.submit({url: base + '/send'});
    } else if (action === 'detail') {
        // 详情由服务端渲染
    } else {
        renderList();
    }

    return {base: base};
});