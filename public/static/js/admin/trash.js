/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 数据回收站页面脚本
 | 覆盖动作：index（列表），detail / restore / delete / clear 为 AJAX 接口
 | 后端契约（动作名逐字匹配）：
 |   GET  /admin/trash/index       分页列表（table_name/app/is_restored/keyword）
 |   GET  /admin/trash/detail?id=  快照详情 → {table_name,pk,admin_name,data,create_text}
 |   POST /admin/trash/restore     仅接受单个 id
 |   POST /admin/trash/delete      ids[]（彻底删除快照）
 |   POST /admin/trash/clear       table_name
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/trash';

    /**
     * 逐条还原（后端只接受单个 id，不能使用 ids 批量参数）
     * @param {Array} ids
     * @returns {void}
     */
    function restoreEach(ids) {
        var load = FA.modal.loading('正在还原 ' + ids.length + ' 条数据...');
        var i = 0;
        var ok = 0;
        var failed = [];

        /**
         * 处理下一条
         * @returns {void}
         */
        function next() {
            if (i >= ids.length) {
                load();
                if (failed.length === 0) {
                    FA.modal.success('已还原 ' + ok + ' 条数据', function () {
                        FA.table.reload();
                    });
                    return;
                }
                FA.modal.msg('成功 ' + ok + ' 条，失败 ' + failed.length + ' 条（主键：' + failed.join('、') + '）', {
                    icon: 0,
                    time: 3000
                });
                FA.table.reload();
                return;
            }
            var id = ids[i];
            i++;
            FA.request.post(base + '/restore', {id: id}, function () {
                ok++;
                next();
            }, {
                silent: true,
                loading: false,
                error: function () {
                    failed.push(id);
                    next();
                }
            });
        }

        next();
    }

    /**
     * 快照 JSON 展示块
     * @param {*} data
     * @returns {string}
     */
    function snapshotBlock(data) {
        var text = '';
        try {
            text = JSON.stringify(data || {}, null, 2);
        } catch (e) {
            text = String(data || '');
        }
        if (!text || text === '{}') {
            text = '无快照数据';
        }
        return '<fieldset class="layui-elem-field layui-field-title"><legend>删除前数据快照</legend></fieldset>'
            + '<pre class="fa-code-block">' + FA.util.escape(text) + '</pre>';
    }

    /* ---------------------------- 列表 ---------------------------- */

    function renderList() {
        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '回收记录',
            pk: 'id',
            titleField: 'summary',
            // 彻底删除接口名为 delete，覆盖内置动作推导出的 /destroy
            destroyUrl: base + '/delete',
            cols: [
                {type: 'checkbox'},
                {field: 'id', title: 'ID', width: 80},
                {field: 'table_name', title: '数据表', width: 140},
                {field: 'pk', title: '原主键', width: 100, align: 'center'},
                {field: 'summary', title: '数据摘要', minWidth: 240, cut: 40},
                {field: 'app', title: '来源应用', width: 100, align: 'center'},
                {field: 'admin_name', title: '操作人', width: 120},
                {
                    field: 'is_restored', title: '状态', width: 100, align: 'center',
                    options: {1: '已还原', 0: '待还原'}, tag: true,
                    colors: {1: 'layui-bg-green', 0: 'layui-bg-orange'}
                },
                {field: 'create_text', title: '删除时间', width: 170}
            ],
            operate: ['detail', 'restore', 'destroy'],
            operateWidth: 230,
            ops: {
                detail: function (ctx) {
                    FA.request.get(base + '/detail', {id: ctx.id}, function (data) {
                        FA.modal.page('回收记录 #' + ctx.id, '<table class="layui-table fa-info-table"><tbody>'
                            + '<tr><th>数据表</th><td>' + FA.util.escape(data.table_name) + '</td></tr>'
                            + '<tr><th>原主键</th><td>' + FA.util.escape(data.pk) + '</td></tr>'
                            + '<tr><th>操作人</th><td>' + FA.util.escape(data.admin_name) + '</td></tr>'
                            + '<tr><th>删除时间</th><td>' + FA.util.escape(data.create_text) + '</td></tr>'
                            + '</tbody></table>' + snapshotBlock(data.data), {area: ['760px', '80%']});
                    });
                },
                restore: function (ctx) {
                    FA.modal.confirm('将把该条数据还原回【' + ctx.row.table_name + '】，确认继续？', function () {
                        restoreEach([ctx.id]);
                    });
                },
                batchRestore: function (ctx) {
                    var ids = ctx.ids && ctx.ids.length ? ctx.ids : null;
                    if (!ids) {
                        FA.modal.msg('请先勾选要还原的数据', {icon: 0});
                        return;
                    }
                    FA.modal.confirm('确认还原选中的 ' + ids.length + ' 条数据？已还原的记录不会重复插入。', function () {
                        restoreEach(ids);
                    });
                },
                clearTable: function () {
                    var $ = FA.$;
                    var options = [];
                    $('#search-form').find('select[name="table_name"] option').each(function () {
                        var el = $(this);
                        if (el.val() !== '') {
                            options.push({value: el.val(), label: el.text()});
                        }
                    });
                    if (!options.length) {
                        FA.modal.msg('当前没有可清理的数据表', {icon: 0});
                        return;
                    }
                    FA.modal.prompt({
                        title: '清空指定数据表的回收记录',
                        area: '440px',
                        ok: '清空',
                        fields: [{name: 'table_name', label: '数据表', type: 'select', options: options}],
                        onSubmit: function (data, close) {
                            FA.modal.confirm('将删除【' + data.table_name + '】的全部回收记录，被删除的业务数据将无法再恢复，确认继续？', function () {
                                FA.request.post(base + '/clear', {table_name: data.table_name}, function (resData, res) {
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

    renderList();

    return {base: base};
});
