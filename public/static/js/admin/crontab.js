/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 定时任务页面脚本
 | 覆盖动作：index（任务列表）、add/edit（表单）、logs（执行日志）
 | 后端契约：
 |   GET  /admin/crontab/index    分页列表（keyword/status）
 |   POST /admin/crontab/add      新增
 |   POST /admin/crontab/edit     编辑
 |   POST /admin/crontab/delete   ids[]
 |   POST /admin/crontab/status   id/status（FA.table 状态开关自动调用）
 |   POST /admin/crontab/run      id（立即执行）
 |   GET  /admin/crontab/logs     执行日志（id 可选，缺省为全部）
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/crontab';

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
        FA.table.tool('run', {
            text: '执行',
            className: 'layui-btn-warm',
            icon: 'layui-icon-play',
            auth: FA.config.app + '/crontab/run',
            handler: function (row) {
                FA.modal.confirm('立即执行任务「' + row.name + '」？', function () {
                    FA.request.post(base + '/run', {id: row.id}, function (data, res) {
                        FA.modal.success(res.msg || '执行完成', function () {
                            FA.table.reload(null, 1);
                        });
                    }, {loading: true});
                });
            }
        });
        FA.table.tool('logs', {
            text: '日志',
            className: 'layui-btn-primary',
            icon: 'layui-icon-log',
            auth: FA.config.app + '/crontab/logs',
            handler: function (row) {
                FA.modal.open(base + '/logs?id=' + row.id, '执行日志 - ' + row.name, {
                    area: ['900px', '80%']
                });
            }
        });

        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '定时任务',
            pk: 'id',
            titleField: 'name',
            cols: [
                {type: 'checkbox', fixed: 'left'},
                {field: 'id', title: 'ID', width: 70},
                {field: 'name', title: '任务名称', width: 160, cut: 20},
                {field: 'task', title: '执行目标', minWidth: 240, cut: 40},
                {field: 'cron', title: 'cron 表达式', width: 140},
                {
                    field: 'status', title: '状态', width: 100, align: 'center',
                    switch: true, options: {1: '启用', 0: '停用'}
                },
                {field: 'run_count', title: '执行次数', width: 100, align: 'center'},
                {field: 'fail_count', title: '失败次数', width: 100, align: 'center'},
                {field: 'last_text', title: '上次执行', width: 170},
                {field: 'next_text', title: '下次执行', width: 170},
                {field: 'remark', title: '备注', minWidth: 140, cut: 20}
            ],
            operate: ['edit', 'run', 'logs', 'delete'],
            operateWidth: 300,
            ops: {
                add: function () {
                    FA.modal.open(base + '/add', '新增任务');
                },
                logs: function () {
                    FA.modal.open(base + '/logs', '执行日志', {
                        area: ['900px', '80%']
                    });
                }
            }
        });
    }

    function renderLogs() {
        FA.table.render({
            elem: '#table',
            url: base + '/logs',
            searchForm: '#search-form',
            title: '执行日志',
            pk: 'id',
            cols: [
                {field: 'id', title: 'ID', width: 70},
                {field: 'task_name', title: '任务', width: 180, cut: 24},
                {
                    field: 'status', title: '结果', width: 90, align: 'center',
                    options: {1: '成功', 0: '失败'}, tag: true,
                    colors: {1: 'layui-bg-green', 0: 'layui-bg-red'}
                },
                {field: 'duration', title: '耗时', width: 100, align: 'center', templet: function (row) {
                    return FA.util.escape((Number(row.duration) || 0) + ' ms');
                }},
                {field: 'output_text', title: '输出摘要', minWidth: 260, cut: 50},
                {field: 'start_text', title: '开始时间', width: 170}
            ],
            operate: ['detail'],
            operateWidth: 90,
            ops: {
                detail: function (ctx) {
                    var row = ctx.row;
                    FA.modal.page('执行日志 #' + row.id, infoTable([
                        [row.task_name, '任务'],
                        [row.status_text, '结果'],
                        [row.duration + ' ms', '耗时'],
                        [row.start_text, '开始时间'],
                        [FA.util.datetime(row.end_time), '结束时间']
                    ]) + '<fieldset class="layui-elem-field layui-field-title"><legend>执行输出</legend></fieldset>'
                        + '<pre class="fa-code-block" style="white-space:pre-wrap;">'
                        + FA.util.escape(row.output || '无输出') + '</pre>', {area: ['760px', '80%']});
                }
            }
        });
    }

    var action = FA.config.action;
    if (action === 'add' || action === 'edit') {
        FA.form.submit({url: base + '/' + action});
    } else if (action === 'logs') {
        renderLogs();
    } else {
        renderList();
    }

    return {base: base};
});