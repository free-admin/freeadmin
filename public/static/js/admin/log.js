/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 日志管理页面脚本
 | 覆盖动作：index（操作日志，page_action=index）、api（接口日志，page_action=api）
 | 后端契约：
 |   GET  /admin/log/index        操作日志数据（admin_name/app/module/keyword/code/时间范围）
 |   GET  /admin/log/detail       日志详情（id）
 |   GET  /admin/log/export       导出 CSV（沿用当前查询条件）
 |   POST /admin/log/clear        清理操作日志（days，0=全部）
 |   GET  /admin/log/api          接口日志数据（client_id/api/is_encrypt/code/时间范围）
 |   POST /admin/log/apiClear     清理接口日志（days，0=全部）　注意：URL 与动作名逐字一致
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/log';

    /** 操作日志详情字段 */
    var LOG_FIELDS = [
        ['id', 'ID'],
        ['admin_name', '操作人'],
        ['app', '应用'],
        ['module', '模块'],
        ['title', '操作名称'],
        ['node_title', '节点'],
        ['url', '请求地址'],
        ['method', '请求方式'],
        ['ip', '操作 IP'],
        ['code', '业务码'],
        ['msg', '提示信息'],
        ['create_text', '操作时间']
    ];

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

    /**
     * 参数块（JSON 高亮成纯文本）
     * @param {*} params
     * @returns {string}
     */
    function paramsBlock(params) {
        var text = '';
        try {
            text = JSON.stringify(params || {}, null, 2);
        } catch (e) {
            text = String(params || '');
        }
        if (!text || text === '{}' || text === '[]') {
            text = '无参数';
        }
        return '<fieldset class="layui-elem-field layui-field-title"><legend>请求参数</legend></fieldset>'
            + '<pre class="fa-code-block">' + FA.util.escape(text) + '</pre>';
    }

    /* ---------------------------- 操作日志 ---------------------------- */

    function renderLogIndex() {
        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '操作日志',
            pk: 'id',
            cols: [
                {field: 'id', title: 'ID', width: 80},
                {field: 'admin_name', title: '操作人', width: 120},
                {field: 'app', title: '应用', width: 90, align: 'center'},
                {field: 'module', title: '模块', width: 110, cut: 14},
                {field: 'title', title: '操作名称', width: 150, cut: 16},
                {field: 'url', title: '请求地址', minWidth: 220, cut: 40},
                {field: 'method', title: '方式', width: 80, align: 'center'},
                {field: 'ip', title: 'IP', width: 130},
                {
                    field: 'code', title: '结果', width: 90, align: 'center', templet: function (row) {
                        return Number(row.code) === 0
                            ? '<span class="layui-badge layui-bg-green">成功</span>'
                            : '<span class="layui-badge" title="' + FA.util.escape(row.msg) + '">失败 '
                            + FA.util.escape(row.code) + '</span>';
                    }
                },
                {
                    field: 'duration', title: '耗时', width: 90, align: 'center', templet: function (row) {
                        return FA.util.escape((row.duration === undefined || row.duration === null ? 0 : row.duration) + ' ms');
                    }
                },
                {field: 'create_time', title: '操作时间', width: 170, time: true}
            ],
            operate: ['detail'],
            operateWidth: 90,
            ops: {
                detail: function (ctx) {
                    FA.request.get(base + '/detail', {id: ctx.id}, function (data) {
                        var pairs = LOG_FIELDS.map(function (item) {
                            return [data[item[0]], item[1]];
                        });
                        FA.modal.page('日志详情 #' + ctx.id, infoTable(pairs) + paramsBlock(data.params), {
                            area: ['760px', '80%']
                        });
                    });
                },
                clear: function () {
                    FA.modal.prompt({
                        title: '清理操作日志',
                        fields: [{
                            name: 'days', label: '清理范围', type: 'number', value: 30,
                            placeholder: '清理多少天之前的日志，填 0 表示清空全部'
                        }],
                        onSubmit: function (data, close) {
                            var days = Number(data.days) || 0;
                            FA.modal.confirm(days > 0 ? '确认清理 ' + days + ' 天之前的操作日志？'
                                : '将清空全部操作日志，确认继续？', function () {
                                FA.request.post(base + '/clear', {days: days}, function (resData, res) {
                                    close();
                                    FA.modal.success(res.msg || '清理完成', function () {
                                        FA.table.reload(null, 1);
                                    });
                                });
                            });
                        }
                    });
                }
            }
        });
    }

    /* ---------------------------- 接口日志 ---------------------------- */

    function renderApiLog() {
        FA.table.render({
            elem: '#table',
            url: base + '/api',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '接口日志',
            pk: 'id',
            cols: [
                {field: 'id', title: 'ID', width: 80},
                {field: 'client_id', title: '客户端', width: 140, cut: 16},
                {field: 'api', title: '接口地址', minWidth: 220, cut: 36},
                {field: 'method', title: '方式', width: 80, align: 'center'},
                {field: 'ip', title: '来源 IP', width: 130},
                {
                    field: 'is_encrypt', title: '传输', width: 90, align: 'center',
                    options: {1: '加密', 0: '明文'}, tag: true, colors: {1: 'layui-bg-blue', 0: 'layui-bg-gray'}
                },
                {
                    field: 'code', title: '返回码', width: 100, align: 'center', templet: function (row) {
                        return Number(row.code) === 0
                            ? '<span class="layui-badge layui-bg-green">0</span>'
                            : '<span class="layui-badge">' + FA.util.escape(row.code) + '</span>';
                    }
                },
                {field: 'msg', title: '提示', width: 160, cut: 18},
                {
                    field: 'duration', title: '耗时', width: 90, align: 'center', templet: function (row) {
                        return FA.util.escape((row.duration === undefined || row.duration === null ? 0 : row.duration) + ' ms');
                    }
                },
                {field: 'create_time', title: '请求时间', width: 170, time: true}
            ],
            operate: ['detail'],
            operateWidth: 90,
            ops: {
                detail: function (ctx) {
                    var row = ctx.row;
                    FA.modal.page('接口日志 #' + row.id, infoTable([
                        [row.client_id, '客户端标识'],
                        [row.api, '接口地址'],
                        [row.method, '请求方式'],
                        [row.ip, '来源 IP'],
                        [row.encrypt_text, '传输模式'],
                        [row.code, '返回码'],
                        [row.msg, '提示信息'],
                        [(row.duration === undefined || row.duration === null ? 0 : row.duration) + ' ms', '耗时'],
                        [row.create_text, '请求时间']
                    ]) + paramsBlock(row.params), {area: ['760px', '80%']});
                },
                apiClear: function () {
                    FA.modal.prompt({
                        title: '清理接口日志',
                        fields: [{
                            name: 'days', label: '清理范围', type: 'number', value: 30,
                            placeholder: '清理多少天之前的接口日志，填 0 表示清空全部'
                        }],
                        onSubmit: function (data, close) {
                            var days = Number(data.days) || 0;
                            FA.modal.confirm(days > 0 ? '确认清理 ' + days + ' 天之前的接口日志？'
                                : '将清空全部接口日志，确认继续？', function () {
                                FA.request.post(base + '/apiClear', {days: days}, function (resData, res) {
                                    close();
                                    FA.modal.success(res.msg || '清理完成', function () {
                                        FA.table.reload(null, 1);
                                    });
                                });
                            });
                        }
                    });
                }
            }
        });
    }

    /* ---------------------------- 入口 ---------------------------- */

    var action = FA.config.action;

    if (action === 'api') {
        renderApiLog();
    } else {
        renderLogIndex();
    }

    return {base: base};
});
