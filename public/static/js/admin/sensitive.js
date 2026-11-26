/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 敏感词库页面脚本
 | 覆盖动作：index（列表）、add/edit（表单）、import（批量导入）
 | 后端契约：
 |   GET  /admin/sensitive/index   分页列表（keyword/status）
 |   POST /admin/sensitive/add     新增
 |   POST /admin/sensitive/edit    编辑
 |   POST /admin/sensitive/delete  ids[]
 |   POST /admin/sensitive/status  id/status（FA.table 状态开关自动调用）
 |   GET|POST /admin/sensitive/import 批量导入（words 每行一个词）
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/sensitive';

    function renderList() {
        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '敏感词',
            pk: 'id',
            titleField: 'word',
            cols: [
                {type: 'checkbox', fixed: 'left'},
                {field: 'id', title: 'ID', width: 70},
                {field: 'word', title: '敏感词', minWidth: 200, cut: 30},
                {field: 'replace_text', title: '替换为', width: 150, cut: 20},
                {
                    field: 'status', title: '状态', width: 100, align: 'center',
                    switch: true, options: {1: '启用', 0: '停用'}
                },
                {field: 'create_text', title: '创建时间', width: 170}
            ],
            operate: ['edit', 'delete'],
            operateWidth: 170,
            ops: {
                add: function () {
                    FA.modal.open(base + '/add', '新增敏感词');
                },
                import: function () {
                    FA.modal.open(base + '/import', '批量导入敏感词', {
                        area: ['680px', '80%']
                    });
                }
            }
        });
    }

    /**
     * 导入页：选择本地 txt/csv 后读取到文本域（纯前端读取，无需上传接口）
     * @returns {void}
     */
    function bindImport() {
        var file = document.getElementById('import-file');
        var area = document.getElementById('import-words');
        if (!file || !area) {
            return;
        }
        file.addEventListener('change', function () {
            var selected = this.files && this.files[0];
            if (!selected) {
                return;
            }
            if (selected.size > 2 * 1024 * 1024) {
                FA.modal.msg('文件不能超过 2MB', {icon: 2});
                this.value = '';
                return;
            }
            var reader = new FileReader();
            reader.onload = function () {
                area.value = String(reader.result || '');
                FA.modal.msg('已读取 ' + selected.name + '，请确认后提交', {icon: 1});
            };
            reader.onerror = function () {
                FA.modal.msg('文件读取失败，请直接粘贴词条', {icon: 2});
            };
            reader.readAsText(selected, 'UTF-8');
        });
    }

    var action = FA.config.action;
    if (action === 'add' || action === 'edit') {
        FA.form.submit({url: base + '/' + action});
    } else if (action === 'import') {
        bindImport();
        FA.form.submit({url: base + '/import'});
    } else {
        renderList();
    }

    return {base: base};
});