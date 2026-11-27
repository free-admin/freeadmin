/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 区域数据页面脚本
 | 覆盖动作：index（列表）、add/edit（共用表单）、import（CSV 导入）
 | 后端契约：
 |   GET  /admin/region/index      分页列表（keyword/level）
 |   POST /admin/region/add        pid/name/code/sort/status
 |   POST /admin/region/edit       id + 同上
 |   POST /admin/region/delete     单个 id
 |   POST /admin/region/import     file（CSV）+ truncate（0/1）
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/region';

    /** 树形表格展开状态 */
    var expanded = false;

    function renderList() {
        FA.table.tool('addChild', {
            text: '下级',
            className: 'layui-btn-primary',
            icon: 'layui-icon-add-circle',
            auth: FA.config.app + '/region/add'
        });

        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '区域',
            pk: 'id',
            titleField: 'name',
            page: false,
            tree: {},
            cols: [
                {field: 'name', title: '区域名称', minWidth: 260},
                {field: 'code', title: '行政区划编码', width: 150},
                {field: 'level_text', title: '层级', width: 90, align: 'center'},
                {field: 'sort', title: '排序', width: 80, align: 'center'},
                {field: 'status', title: '状态', width: 90, options: {1: '启用', 0: '禁用'}, tag: true,
                    colors: {1: 'layui-bg-green', 0: 'layui-bg-gray'}},
                {field: 'create_text', title: '创建时间', width: 170}
            ],
            operate: ['addChild', 'edit', 'delete'],
            operateWidth: 200,
            ops: {
                addChild: function (ctx) {
                    FA.modal.open(base + '/add?pid=' + ctx.id, '新增下级 - ' + ctx.row.name);
                },
                delete: function (ctx) {
                    FA.modal.confirm('确认删除区域【' + ctx.row.name + '】？存在下级时将无法删除。', function () {
                        FA.request.post(base + '/delete', {id: ctx.id}, function (data, res) {
                            FA.modal.success(res.msg || '已删除', function () {
                                FA.table.reload(null, 1);
                            });
                        });
                    });
                },
                expand: function () {
                    // 搜索后会自动展开，这里按 DOM 实际状态判断：存在折叠节点就全部展开，否则全部收起
                    var hasCollapsed = FA.$('.layui-table-view .layui-table-tree-flexIcon .layui-icon-triangle-r').length > 0;
                    expanded = hasCollapsed;
                    FA.table.expandAll(expanded);
                }
            }
        });
    }

    /**
     * 导入页：提交 CSV
     * @returns {void}
     */
    function renderImport() {
        var $ = FA.$;
        var btn = $('#fa-import-submit');
        if (!btn.length) {
            return;
        }
        btn.on('click', function () {
            var form = $('#fa-import-form')[0];
            var fileInput = form.querySelector('input[type="file"]');
            if (!fileInput.files || !fileInput.files.length) {
                FA.modal.error('请选择要导入的 CSV 文件');
                return;
            }
            var fd = new FormData();
            fd.append('file', fileInput.files[0]);
            fd.append('truncate', $('#fa-import-form input[name="truncate"]').prop('checked') ? '1' : '0');
            fd.append('__token__', FA.config.csrf);
            var load = FA.modal.loading('正在导入，请稍候...');
            $.ajax({
                url: FA.url(base + '/import'),
                type: 'POST',
                data: fd,
                processData: false,
                contentType: false,
                dataType: 'json',
                headers: {'X-CSRF-TOKEN': FA.config.csrf},
                success: function (res) {
                    load();
                    if (res && res.code === 0) {
                        FA.modal.success(res.msg || '导入完成', function () {
                            FA.modal.close();
                        });
                        return;
                    }
                    var msg = (res && res.msg) || '导入失败';
                    var data = (res && res.data) || {};
                    if (data.errors && data.errors.length) {
                        msg += '：' + data.errors.slice(0, 5).join('；');
                    }
                    FA.modal.error(msg);
                },
                error: function () {
                    load();
                    FA.modal.error('导入请求失败，请检查网络或文件格式');
                }
            });
        });
    }

    var action = FA.config.action;
    if (action === 'add' || action === 'edit') {
        FA.form.submit({url: base + '/' + action});
    } else if (action === 'import') {
        renderImport();
    } else {
        renderList();
    }

    return {base: base};
});