/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 邮件管理页面脚本
 | 覆盖动作：log（发送记录）、send_test（测试发送）
 | 后端契约：
 |   GET  /admin/mail/log          分页列表（to_addr/subject/scene/status/时间范围）
 |   GET|POST /admin/mail/send_test  测试发送（to/subject/content/scene）
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/mail';

    /**
     * 键值表格 HTML
     * @param {Array} pairs [[value, label]]
     * @returns {string}
     */
    function infoTable(pairs) {
        var html = '<table class="layui-table fa-info-table"><tbody>';
        pairs.forEach(function (pair) {
            var value = pair[0];
            if (value === null || value === undefined || value === '') {
                value = '-';
            }
            html += '<tr><th>' + FA.util.escape(pair[1]) + '</th><td>' + FA.util.escape(value) + '</td></tr>';
        });
        return html + '</tbody></table>';
    }

    function renderList() {
        FA.table.render({
            elem: '#table',
            url: base + '/log',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '邮件',
            pk: 'id',
            cols: [
                {field: 'id', title: 'ID', width: 70},
                {field: 'to_addr', title: '收件人', width: 200, cut: 28},
                {field: 'subject', title: '主题', minWidth: 220, cut: 40},
                {field: 'scene', title: '场景', width: 130, cut: 16},
                {
                    field: 'status', title: '状态', width: 90, align: 'center',
                    options: {1: '成功', 0: '失败'}, tag: true,
                    colors: {1: 'layui-bg-green', 0: 'layui-bg-red'}
                },
                {field: 'error', title: '失败原因', minWidth: 180, cut: 32},
                {field: 'admin_name', title: '操作人', width: 110},
                {field: 'create_time', title: '发送时间', width: 170, time: true}
            ],
            operate: ['detail'],
            operateWidth: 90,
            ops: {
                test: function () {
                    FA.modal.open(base + '/send_test', '邮件测试', {
                        area: ['640px', '80%']
                    });
                },
                detail: function (ctx) {
                    var row = ctx.row;
                    var html = infoTable([
                        [row.to_addr, '收件人'],
                        [row.subject, '主题'],
                        [row.scene, '场景'],
                        [row.status_text || (Number(row.status) === 1 ? '成功' : '失败'), '状态'],
                        [row.error, '失败原因'],
                        [row.admin_name, '操作人'],
                        [row.create_text, '发送时间']
                    ]);
                    if (row.content_summary) {
                        html += '<fieldset class="layui-elem-field layui-field-title"><legend>邮件内容</legend></fieldset>'
                            + '<pre class="fa-code-block" style="white-space:pre-wrap;">' + FA.util.escape(row.content_summary) + '</pre>';
                    }
                    FA.modal.page('邮件记录 #' + row.id, html, {area: ['720px', '80%']});
                }
            }
        });
    }

    if (FA.config.action === 'send_test') {
        FA.form.submit({url: base + '/send_test'});
    } else {
        renderList();
    }

    return {base: base};
});