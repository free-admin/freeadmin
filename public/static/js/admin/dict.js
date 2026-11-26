/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 数据字典页面脚本
 | 覆盖动作：index（字典类型）、item（字典项）、type_add、type_edit、item_add、item_edit
 | 后端契约（动作名逐字匹配路由）：
 |   GET  /admin/dict/index?ajax=1        类型列表（keyword/status）
 |   GET  /admin/dict/item?ajax=1         字典项列表（type_id/keyword）
 |   POST /admin/dict/type_add            新增类型（name/code/remark/status）
 |   POST /admin/dict/type_edit           编辑类型（id + 同上）
 |   POST /admin/dict/type_delete         删除类型（ids[]，连带字典项）
 |   POST /admin/dict/item_add            新增字典项（type_id/label/value/css_class/sort/status）
 |   POST /admin/dict/item_edit           编辑字典项（id + 同上）
 |   POST /admin/dict/item_delete         删除字典项（ids[]）
 |   POST /admin/dict/item_sort           保存排序（items:[{id,sort}]）
 |   GET  /admin/dict/types               类型下拉 [{id,name,code,item_count}]
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request', 'fa.dict'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/dict';

    /**
     * 字典项表单的类型下拉（item_add / item_edit 页面）
     * @returns {void}
     */
    function fillTypeSelect() {
        var $ = FA.$;
        var select = $('#fa-type-select');
        if (!select.length) {
            return;
        }
        var current = $.trim(String($('#fa-type-id').val() || select.val() || ''));
        FA.dict.types(function (list) {
            var html = '';
            (list || []).forEach(function (item) {
                html += '<option value="' + FA.util.escape(item.id) + '"'
                    + (String(item.id) === current ? ' selected' : '') + '>'
                    + FA.util.escape(item.name) + '（' + FA.util.escape(item.code) + '）</option>';
            });
            select.html(html);
            FA.form.render('#fa-form', 'select');
        });
    }

    /* ---------------------------- 字典类型列表 ---------------------------- */

    function renderTypeList() {
        FA.table.tool('edit', {auth: 'admin/dict/type_edit'});
        FA.table.tool('delete', {auth: 'admin/dict/type_delete'});
        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '字典类型',
            pk: 'id',
            titleField: 'name',
            deleteUrl: base + '/type_delete',
            editUrl: base + '/type_edit',
            cols: [
                {field: 'id', title: 'ID', width: 70},
                {field: 'name', title: '字典名称', width: 150},
                {
                    field: 'code', title: '字典标识', width: 180, templet: function (row) {
                        return '<code class="fa-dict-code">' + FA.util.escape(row.code) + '</code>';
                    }
                },
                {field: 'item_count', title: '字典项', width: 90, align: 'center'},
                {
                    field: 'status', title: '状态', width: 90, align: 'center',
                    options: {1: '启用', 0: '禁用'}, tag: true, colors: {1: 'layui-bg-green', 0: 'layui-bg-gray'}
                },
                {field: 'remark', title: '备注', cut: 30},
                {field: 'create_time', title: '创建时间', width: 170, time: true}
            ],
            operate: ['item', 'edit', 'delete'],
            ops: {
                item: function (ctx) {
                    FA.open(base + '/item?type_id=' + ctx.id, '字典项 - ' + ctx.row.name);
                },
                edit: function (ctx) {
                    FA.modal.open(FA.append(base + '/type_edit', {id: ctx.id}), '编辑字典类型 - ' + ctx.row.name);
                },
                delete: function (ctx) {
                    FA.modal.confirm('删除类型将同时删除其下 ' + ctx.row.item_count + ' 个字典项，确认删除【'
                        + ctx.row.name + '】？', function () {
                        FA.request.batch(base + '/type_delete', [ctx.id], {}, function () {
                            FA.dict.clear();
                            FA.table.reload();
                        });
                    });
                },
                batchDelete: function (ctx) {
                    if (!ctx.ids || ctx.ids.length === 0) {
                        FA.modal.msg('请先勾选要删除的字典类型', {icon: 0});
                        return;
                    }
                    FA.modal.confirm('将同时删除所选类型下的全部字典项，确认删除 ' + ctx.ids.length + ' 个类型？', function () {
                        FA.request.batch(base + '/type_delete', ctx.ids, {}, function () {
                            FA.dict.clear();
                            FA.table.reload(null, 1);
                        });
                    });
                }
            }
        });
    }

    /* ---------------------------- 字典项列表 ---------------------------- */

    function renderItemList() {
        var $ = FA.$;
        var typeId = $.trim(String($('#fa-type-id').val() || ''));
        FA.table.tool('edit', {auth: 'admin/dict/item_edit'});
        FA.table.tool('delete', {auth: 'admin/dict/item_delete'});
        FA.table.render({
            elem: '#table',
            url: base + '/item',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '字典项',
            pk: 'id',
            titleField: 'label',
            where: {type_id: typeId},
            deleteUrl: base + '/item_delete',
            editUrl: base + '/item_edit',
            sortUrl: base + '/item_sort',
            cols: [
                {field: 'id', title: 'ID', width: 70},
                {field: 'label', title: '显示文本', width: 180},
                {field: 'value', title: '存储值', width: 180},
                {
                    field: 'css_class', title: '标签样式', width: 170, templet: function (row) {
                        return row.css_class
                            ? '<span class="layui-badge ' + FA.util.escape(row.css_class) + '">' + FA.util.escape(row.label) + '</span>'
                            : '<span class="layui-word-aux">默认</span>';
                    }
                },
                {
                    field: 'status', title: '状态', width: 90, align: 'center',
                    options: {1: '启用', 0: '禁用'}, tag: true, colors: {1: 'layui-bg-green', 0: 'layui-bg-gray'}
                },
                {field: 'sort', title: '排序', width: 90, align: 'center', sortInput: true},
                {field: 'create_time', title: '创建时间', width: 170, time: true}
            ],
            operate: ['edit', 'delete'],
            ops: {
                delete: function (ctx) {
                    FA.modal.confirm('确认删除字典项【' + ctx.row.label + '】？', function () {
                        FA.request.batch(base + '/item_delete', [ctx.id], {}, function () {
                            FA.dict.clear();
                            FA.table.reload();
                        });
                    });
                },
                batchDelete: function (ctx) {
                    if (!ctx.ids || ctx.ids.length === 0) {
                        FA.modal.msg('请先勾选要删除的字典项', {icon: 0});
                        return;
                    }
                    FA.modal.confirm('确认删除选中的 ' + ctx.ids.length + ' 个字典项？', function () {
                        FA.request.batch(base + '/item_delete', ctx.ids, {}, function () {
                            FA.dict.clear();
                            FA.table.reload(null, 1);
                        });
                    });
                }
            }
        });
    }

    /* ---------------------------- 入口 ---------------------------- */

    var action = FA.config.action;

    if (action === 'index') {
        renderTypeList();
    } else if (action === 'item') {
        renderItemList();
    } else if (action === 'type_add') {
        FA.form.submit({url: base + '/type_add', onSuccess: afterDictSave});
    } else if (action === 'type_edit') {
        FA.form.submit({url: base + '/type_edit', onSuccess: afterDictSave});
    } else if (action === 'item_add') {
        fillTypeSelect();
        FA.form.submit({url: base + '/item_add', onSuccess: afterDictSave});
    } else if (action === 'item_edit') {
        fillTypeSelect();
        FA.form.submit({url: base + '/item_edit', onSuccess: afterDictSave});
    }

    /**
     * 字典表单保存成功：清缓存 → 关弹层 → 刷新列表
     * @returns {void}
     */
    function afterDictSave() {
        FA.dict.clear();
        FA.modal.close(true);
    }

    return {base: base};
});
