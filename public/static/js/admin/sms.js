/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 短信管理页面脚本
 | 覆盖动作：log（发送记录）、send_test（测试发送）
 | 后端契约：
 |   GET  /admin/sms/log        分页列表（mobile/driver/scene/status/时间范围）
 |   GET|POST /admin/sms/send_test  测试发送（mobile/content/scene/params JSON）
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/sms';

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
            title: '短信',
            pk: 'id',
            cols: [
                {field: 'id', title: 'ID', width: 70},
                {field: 'mobile', title: '手机号', width: 130},
                {field: 'driver_text', title: '驱动', width: 110},
                {field: 'scene', title: '场景/模板', width: 140, cut: 18},
                {field: 'content_summary', title: '内容摘要', minWidth: 220, cut: 40},
                {
                    field: 'status', title: '状态', width: 90, align: 'center',
                    options: {1: '成功', 0: '失败'}, tag: true,
                    colors: {1: 'layui-bg-green', 0: 'layui-bg-red'}
                },
                {field: 'result', title: '网关返回', minWidth: 160, cut: 30},
                {field: 'admin_name', title: '操作人', width: 110},
                {field: 'ip', title: 'IP', width: 130},
                {field: 'create_time', title: '发送时间', width: 170, time: true}
            ],
            operate: ['detail'],
            operateWidth: 90,
            ops: {
                test: function () {
                    FA.modal.open(base + '/send_test', '短信测试', {
                        area: ['640px', '80%']
                    });
                },
                detail: function (ctx) {
                    var row = ctx.row;
                    var params = row.params;
                    try {
                        params = JSON.stringify(params || {}, null, 2);
                    } catch (e) {
                        params = String(params || '');
                    }
                    FA.modal.page('短信记录 #' + row.id, infoTable([
                        [row.mobile, '手机号'],
                        [row.driver_text, '驱动'],
                        [row.scene, '场景/模板'],
                        [row.content, '短信内容'],
                        [params === '{}' ? '无参数' : params, '模板参数'],
                        [row.status_text || (Number(row.status) === 1 ? '成功' : '失败'), '状态'],
                        [row.result, '网关返回'],
                        [row.admin_name, '操作人'],
                        [row.ip, '来源 IP'],
                        [row.create_text, '发送时间']
                    ]), {area: ['720px', '80%']});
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