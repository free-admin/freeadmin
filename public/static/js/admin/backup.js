/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 数据备份页面脚本
 | 覆盖动作：index（备份列表）
 | 后端契约：
 |   GET  /admin/backup/index     分页列表（keyword）
 |   POST /admin/backup/create    创建备份（remark 可选）
 |   GET  /admin/backup/download  下载文件（id）
 |   POST /admin/backup/restore   还原备份（id）
 |   POST /admin/backup/delete    ids[]
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/backup';

    function renderList() {
        FA.table.tool('download', {
            text: '下载',
            className: 'layui-btn-primary',
            icon: 'layui-icon-download-circle',
            auth: FA.config.app + '/backup/download',
            handler: function (row) {
                window.open(FA.url(base + '/download?id=' + row.id), '_blank');
            }
        });
        FA.table.tool('restore', {
            text: '还原',
            className: 'layui-btn-warm',
            icon: 'layui-icon-refresh',
            auth: FA.config.app + '/backup/restore',
            handler: function (row) {
                FA.modal.confirm(
                    '还原将使用备份「' + row.filename + '」覆盖当前数据库中的同名表，操作无法撤销，确定继续？',
                    function () {
                        FA.request.post(base + '/restore', {id: row.id}, function (data, res) {
                            FA.modal.success(res.msg || '还原完成', function () {
                                FA.table.reload(null, 1);
                            });
                        }, {loadingText: '正在还原，请勿关闭页面…'});
                    }
                );
            }
        });

        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '数据备份',
            pk: 'id',
            titleField: 'filename',
            cols: [
                {type: 'checkbox', fixed: 'left'},
                {field: 'id', title: 'ID', width: 70},
                {field: 'filename', title: '备份文件', minWidth: 260, cut: 46},
                {field: 'size_text', title: '大小', width: 100, align: 'center'},
                {
                    field: 'tables', title: '表数量', width: 90, align: 'center',
                    templet: function (row) {
                        return Number(row.tables) > 0 ? FA.util.escape(row.tables) : '<span class="layui-word-aux">-</span>';
                    }
                },
                {field: 'admin_name', title: '操作人', width: 120},
                {field: 'remark', title: '备注', minWidth: 140, cut: 20},
                {field: 'create_text', title: '备份时间', width: 170}
            ],
            operate: ['download', 'restore', 'delete'],
            operateWidth: 240,
            ops: {
                create: function () {
                    FA.modal.confirm('立即创建一份完整数据库备份？', function () {
                        FA.request.post(base + '/create', {}, function (data, res) {
                            FA.modal.success(res.msg || '备份完成', function () {
                                FA.table.reload(null, 1);
                            });
                        }, {loadingText: '正在备份，请勿关闭页面…'});
                    });
                },
                delete: function (ctx) {
                    var ids = (ctx.ids && ctx.ids.length) ? ctx.ids : (ctx.id ? [ctx.id] : []);
                    if (ids.length === 0) {
                        FA.modal.msg('请先勾选要删除的备份', {icon: 0});
                        return;
                    }
                    FA.modal.confirm('删除后备份文件将一并移除且无法恢复，确认删除 ' + ids.length + ' 个备份？', function () {
                        FA.request.post(base + '/delete', {ids: ids}, function (data, res) {
                            FA.modal.success(res.msg || '已删除', function () {
                                FA.table.reload(null, 1);
                            });
                        });
                    });
                }
            }
        });
    }

    renderList();

    return {base: base};
});