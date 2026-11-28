/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 系统配置页面脚本
 | 覆盖动作：index（分组配置表单）、group（分组管理）、add（新增配置项）、edit（编辑配置项）
 | 后端契约：
 |   POST /admin/config/save        保存当前分组配置（含隐藏域 group）
 |   GET  /admin/config/group       ajax=分组列表　非 ajax=分组管理页
 |   POST /admin/config/group       op=save（name/code/icon/sort，可选 id）| op=delete（id）
 |   POST /admin/config/add         新增配置项
 |   POST /admin/config/edit        编辑配置项
 |   POST /admin/index/clear        清理配置/节点/字典/菜单缓存
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/config';

    /**
     * 分组表单字段（新增与编辑复用）
     * @param {object} [row]
     * @returns {Array}
     */
    function groupFields(row) {
        row = row || {};
        return [
            {name: 'name', label: '分组名称', value: row.name || '', placeholder: '如：基础设置'},
            {name: 'code', label: '分组标识', value: row.code || '', placeholder: '字母、数字与下划线'},
            {name: 'icon', label: '分组图标', value: row.icon || '', placeholder: 'layui-icon-set'},
            {name: 'sort', label: '排序', type: 'number', value: row.sort === undefined ? 0 : row.sort}
        ];
    }

    /**
     * 下拉类型时显示“选项数据”输入框
     * @returns {void}
     */
    function bindTypeToggle() {
        var $ = FA.$;
        var box = $('#fa-options-item');
        if (!box.length) {
            return;
        }
        /**
         * 根据当前类型切换可见性
         * @param {string} value
         * @returns {void}
         */
        function toggle(value) {
            box.toggle(value === 'select' || value === 'radio');
        }
        toggle($('#fa-form').find('select[name="type"]').val());
        FA.layui.form.on('select(fa-type)', function (data) {
            toggle(data.value);
        });
    }

    /* ---------------------------- 分组配置页 ---------------------------- */

    /**
     * 驱动条件显示：带 data-show-when（控制字段:值1,值2）的配置项
     * 只展示当前选中驱动对应的厂商参数，切换驱动即时刷新
     * @returns {void}
     */
    function bindDriverVisibility() {
        var $ = FA.$;
        var form = $('#fa-form');
        var items = form.find('[data-show-when]');
        if (!items.length) {
            return;
        }
        /**
         * 读取控制字段的当前值（单选/多选取选中项，其余取原生值）
         * @param {string} name
         * @returns {string}
         */
        function currentValue(name) {
            var ctrl = form.find('[name="' + name + '"]');
            if (!ctrl.length) {
                return '';
            }
            if (ctrl.filter('[type="radio"],[type="checkbox"]').length) {
                return String(ctrl.filter(':checked').val() || '');
            }
            return String(ctrl.val() || '');
        }
        /**
         * 按当前控制字段值刷新显隐
         * @returns {void}
         */
        function refresh() {
            items.each(function () {
                var el = $(this);
                var rule = String(el.attr('data-show-when') || '').split(':');
                var show = rule.length === 2
                    ? rule[1].split(',').indexOf(currentValue(rule[0])) !== -1
                    : true;
                el.toggle(show);
            });
        }
        refresh();
        // layui 渲染后的下拉/单选事件（通用 + 显式 filter 双保险）
        FA.layui.form.on('select', function () {
            refresh();
        });
        FA.layui.form.on('select(fa-config-select)', function () {
            refresh();
        });
        FA.layui.form.on('radio', function () {
            refresh();
        });
        FA.layui.form.on('radio(fa-config-radio)', function () {
            refresh();
        });
        // 原生 change 兜底（脚本先于表单渲染执行时也能生效）
        form.on('change', 'select,input[type="radio"]', function () {
            refresh();
        });
        // 下拉面板/单选框为 layui 渲染元素，文档级点击兜底
        $(document).on('click', '.layui-form-select dd, .layui-form-radio', function () {
            window.setTimeout(refresh, 0);
        });
    }

    function renderConfigIndex() {
        var $ = FA.$;
        bindDriverVisibility();
        FA.form.submit({url: base + '/save', close: false, reload: true});
        $('#fa-clear-cache').on('click', function () {
            var sign = FA.config.app + '/index/clear';
            if (!FA.auth.has(sign)) {
                FA.auth.deny(sign);
                return;
            }
            FA.modal.confirm('将清理配置、节点、字典与菜单缓存，确认继续？', function () {
                FA.request.post('/' + FA.config.app + '/index/clear', {}, function (data, res) {
                    FA.modal.success(res.msg || '缓存已清理');
                });
            });
        });
    }

    /* ---------------------------- 分组管理页 ---------------------------- */

    function renderGroupList() {
        FA.table.render({
            elem: '#table',
            url: base + '/group',
            title: '配置分组',
            toolbar: '#toolbar',
            pk: 'id',
            titleField: 'name',
            page: false,
            cols: [
                {field: 'id', title: 'ID', width: 70},
                {field: 'name', title: '分组名称', width: 160},
                {field: 'code', title: '分组标识', width: 160},
                {
                    field: 'icon', title: '图标', width: 80, align: 'center', templet: function (row) {
                        return row.icon
                            ? '<i class="layui-icon ' + FA.util.escape(row.icon) + '"></i>'
                            : '<span class="layui-word-aux">-</span>';
                    }
                },
                {field: 'config_count', title: '配置项', width: 90, align: 'center'},
                {field: 'sort', title: '排序', width: 80, align: 'center'},
                {field: 'create_time', title: '创建时间', width: 170, time: true}
            ],
            operate: ['edit', 'delete'],
            ops: {
                addGroup: function () {
                    FA.modal.prompt({
                        title: '新增分组',
                        fields: groupFields(),
                        onSubmit: function (data, close) {
                            FA.request.post(base + '/group', data, function () {
                                close();
                                FA.modal.success('分组已创建', function () {
                                    FA.table.reload(null, 1);
                                });
                            });
                        }
                    });
                },
                edit: function (ctx) {
                    FA.modal.prompt({
                        title: '编辑分组 - ' + ctx.row.name,
                        fields: groupFields(ctx.row),
                        onSubmit: function (data, close) {
                            data.id = ctx.id;
                            FA.request.post(base + '/group', data, function () {
                                close();
                                FA.modal.success('保存成功', function () {
                                    FA.table.reload(null, FA.table.options().curr || 1);
                                });
                            });
                        }
                    });
                },
                delete: function (ctx) {
                    FA.modal.confirm('删除分组前请先清空该分组下的配置项，确认删除【' + ctx.row.name + '】？', function () {
                        FA.request.post(base + '/group', {op: 'delete', id: ctx.id}, function (data, res) {
                            FA.modal.success(res.msg || '已删除', function () {
                                FA.table.reload();
                            });
                        });
                    });
                }
            }
        });
    }

    /* ---------------------------- 入口 ---------------------------- */

    var action = FA.config.action;

    if (action === 'group') {
        renderGroupList();
    } else if (action === 'add') {
        bindTypeToggle();
        FA.form.submit({url: base + '/add'});
    } else if (action === 'edit') {
        bindTypeToggle();
        FA.form.submit({url: base + '/edit'});
    } else {
        renderConfigIndex();
    }

    return {base: base};
});
