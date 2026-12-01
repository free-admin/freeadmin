/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 +----------------------------------------------------------------------
 | 生成配置共享模块（代码生成 / 接口管理共用）
 | 提供两块界面能力：
 |   1) 字段配置面板：控件/选项字典/表单列表/搜索/必填/唯一/排序
 |   2) 多表联查面板：联查表/方式/关联字段/输出字段（含搜索方式）
 | 两个页面使用同一套 DOM 选择器，同一时间只会打开一个生成弹窗
 +----------------------------------------------------------------------
 */
define(['FA'], function (FA) {
    'use strict';

    /** 支持的控件类型 */
    var COMPONENTS = [
        {value: 'text', label: '单行文本'},
        {value: 'textarea', label: '多行文本'},
        {value: 'editor', label: '编辑器（Markdown）'},
        {value: 'json', label: 'JSON'},
        {value: 'number', label: '数字'},
        {value: 'switch', label: '开关'},
        {value: 'select', label: '下拉选择'},
        {value: 'radio', label: '单选按钮'},
        {value: 'checkbox', label: '多选（逗号分隔）'},
        {value: 'image', label: '单图上传'},
        {value: 'images', label: '多图上传'},
        {value: 'file', label: '文件上传'},
        {value: 'date', label: '日期'},
        {value: 'datetime', label: '日期时间'},
        {value: 'time', label: '时间'}
    ];

    /** 搜索方式 */
    var SEARCHES = [
        {value: 'none', label: '不搜索'},
        {value: 'like', label: '模糊'},
        {value: 'equal', label: '精确'},
        {value: 'range', label: '区间'}
    ];

    /** 联查搜索方式（与 JoinConfigService::SEARCHES 保持一致） */
    var JOIN_SEARCHES = [
        {value: 'none', label: '不搜索'},
        {value: 'like', label: '模糊'},
        {value: 'equal', label: '精确'},
        {value: 'range', label: '区间'}
    ];

    /** 可用数据字典（由 fields 接口返回） */
    var dicts = [];

    /**
     * 生成弹窗样式（字段配置 + 多表联查）
     * 两个页面共用同一套弹窗 DOM，样式随模块注入一次，避免各视图重复维护
     */
    var STYLE = [
        '.fa-build-dialog{display:flex;flex-direction:column;height:100%;min-height:0;background:#fff}',
        '.fa-build-form-wrap{display:flex;flex-wrap:wrap;flex:none;margin:0;padding:16px 24px 6px;border-bottom:1px solid #eef0f4}',
        '.fa-build-form-wrap .layui-form-item{width:33.333%;box-sizing:border-box;padding-right:14px;margin-bottom:10px}',
        '.fa-build-form-wrap .layui-form-label{width:82px;padding:9px 0;text-align:left}',
        '.fa-build-form-wrap .layui-input-block{margin-left:82px}',
        '.fa-build-form-wrap .fa-build-options{width:100%}',
        '.fa-build-form-wrap .fa-build-options .layui-form-checkbox{margin-right:10px}',
        '.fa-field-panel{display:flex;flex-direction:column;flex:1;min-width:0;min-height:0;padding:12px 24px 16px}',
        '.fa-field-head{display:flex;align-items:center;justify-content:space-between;padding:0 0 8px}',
        '.fa-field-title{color:#2c3444;font-weight:600;font-size:13px}',
        '.fa-field-status{color:#9aa3b2;font-size:12px}',
        '.fa-field-actions{display:flex;align-items:center;flex-wrap:wrap;gap:8px;padding-bottom:10px}',
        '.fa-field-actions .layui-btn + .layui-btn{margin-left:0}',
        '.fa-field-checkall{display:inline-flex;align-items:center;gap:4px;color:#5b6880;font-size:12.5px;cursor:pointer}',
        '.fa-field-checkall input{width:15px;height:15px;cursor:pointer}',
        '.fa-field-batch{height:30px;padding:0 8px;border:1px solid #e6e8eb;border-radius:3px;background:#fff;color:#5b6880;font-size:12px;outline:none}',
        '.fa-field-tip{margin-left:auto;color:#9aa3b2;font-size:12px}',
        '.fa-field-scroll{flex:1;min-height:0;overflow:auto;border:1px solid #eef0f4;border-radius:6px}',
        '.fa-field-table{width:100%;min-width:1080px;border-collapse:collapse;table-layout:fixed}',
        '.fa-field-table th{position:sticky;top:0;z-index:2;padding:8px 6px;background:#f7f8fa;color:#5b6880;font-size:12px;font-weight:500;text-align:center;border-bottom:1px solid #eef0f4}',
        '.fa-field-table td{padding:5px 6px;border-bottom:1px solid #f2f4f7;font-size:12px;vertical-align:middle}',
        '.fa-field-table tbody tr:hover{background:#f9fbff}',
        '.fa-field-table .layui-input{height:30px;line-height:30px;font-size:12px}',
        '.fa-field-table select{width:100%;height:30px;padding:0 4px;border:1px solid #e6e8eb;border-radius:3px;background:#fff;color:#5b6880;font-size:12px;outline:none}',
        '.fa-field-table select:disabled{background:#f7f8fa;color:#b6bdc9}',
        '.fa-field-optcell .fa-field-dict{margin-bottom:4px}',
        '.fa-field-optcell .fa-field-options{margin-top:1px}',
        '.fa-field-name{display:block;color:#2c3444;font-weight:600;font-size:12.5px;line-height:18px;word-break:break-all}',
        '.fa-field-type{display:block;color:#9aa3b2;font-size:11.5px;line-height:16px;word-break:break-all}',
        '.fa-field-checkcell,.fa-field-switchcell,.fa-field-sortcell{text-align:center}',
        '.fa-field-checkcell input,.fa-field-switchcell input{width:15px;height:15px;cursor:pointer}',
        '.fa-field-ignored td{opacity:.5}',
        '.fa-field-ignored td.fa-field-checkcell,.fa-field-ignored td.fa-field-sortcell{opacity:1}',
        '.fa-field-move{width:22px;height:22px;margin:0 1px;padding:0;border:1px solid #e6e8eb;border-radius:3px;background:#fff;color:#5b6880;font-size:12px;line-height:20px;cursor:pointer}',
        '.fa-field-move:hover{color:#4e8cff;border-color:#4e8cff}',
        '.fa-field-loading{padding:28px 0;color:#9aa3b2;text-align:center}',
        '.fa-build-body{display:flex;flex:1;min-height:0;align-items:stretch}',
        '.fa-join-head{flex:none;display:flex;align-items:center;flex-wrap:wrap;gap:6px 12px;padding:8px 24px;border-bottom:1px solid #eef0f4;background:#fafbfd}',
        '.fa-join-switch{display:inline-flex;align-items:center;gap:6px;color:#2c3444;font-size:13px;font-weight:600;cursor:pointer}',
        '.fa-join-switch input{width:15px;height:15px;cursor:pointer}',
        '.fa-join-head .fa-field-tip{margin-left:auto}',
        '.fa-join-panel-wrap{display:none;flex:none;flex-direction:column;width:380px;min-width:320px;max-width:42%;min-height:0;padding:12px 16px;border-right:1px solid #eef0f4;background:#fcfdff}',
        '.fa-build-body.is-joins .fa-join-panel-wrap{display:flex}',
        '.fa-join-panel{display:flex;flex-direction:column;flex:1;min-height:0;padding-top:2px}',
        '.fa-join-rows{display:flex;flex-direction:column;gap:10px;margin-bottom:10px;flex:1;min-height:0;overflow:auto}',
        '.fa-join-panel-wrap .fa-join-select{max-width:100%}',
        '.fa-join-card{padding:10px 12px;border:1px solid #e6ebf5;border-radius:8px;background:#fbfcff}',
        '.fa-join-line{display:flex;align-items:center;flex-wrap:wrap;gap:6px}',
        '.fa-join-label{color:#7b8698;font-size:12px}',
        '.fa-join-select{height:30px;max-width:210px;padding:0 6px;border:1px solid #e6e8eb;border-radius:4px;background:#fff;color:#5b6880;font-size:12px;outline:none}',
        '.fa-join-del{margin-left:auto}',
        '.fa-join-fields{margin-top:8px;padding-top:8px;border-top:1px dashed #e6ebf5}',
        '.fa-join-fields-head{display:flex;align-items:center;gap:12px;margin-bottom:6px}',
        '.fa-join-fields-title{color:#2c3444;font-size:12.5px;font-weight:600}',
        '.fa-join-checkall{display:inline-flex;align-items:center;gap:4px;color:#5b6880;font-size:12px;cursor:pointer}',
        '.fa-join-checkall input{width:14px;height:14px;cursor:pointer}',
        '.fa-join-meta{color:#9aa3b2;font-size:12px}',
        '.fa-join-field-list{display:flex;flex-wrap:wrap;gap:6px 10px;max-height:150px;overflow:auto}',
        '.fa-join-field-item{display:inline-flex;align-items:center;gap:4px;padding:2px 6px;border:1px solid #e6ebf5;border-radius:4px;background:#fff;color:#5b6880;font-size:12px;cursor:pointer}',
        '.fa-join-field-item.is-checked{border-color:#9fc0ff;background:#f2f7ff;color:#2c3444}',
        '.fa-join-field-item input{width:14px;height:14px;cursor:pointer}',
        '.fa-join-field-search{height:24px;border:1px solid #e6e8eb;border-radius:3px;background:#fff;color:#5b6880;font-size:11.5px;outline:none}',
        '.fa-join-loading{color:#9aa3b2;font-size:12px;padding:6px 0}'
    ].join('\n');

    /** 注入共享样式（同一页面只注入一次） */
    function injectStyle() {
        if (!FA.$ || document.getElementById('fa-gen-shared-style')) {
            return;
        }
        var style = document.createElement('style');
        style.id = 'fa-gen-shared-style';
        style.type = 'text/css';
        style.appendChild(document.createTextNode(STYLE));
        document.head.appendChild(style);
    }

    injectStyle();

    /* ============================ 字段配置 ============================ */

    function needOptions(component) {
        return ['select', 'radio', 'checkbox'].indexOf(component) >= 0;
    }

    function defaultSearch(component) {
        if (component === 'text' || component === 'textarea') {
            return 'like';
        }
        if (component === 'select' || component === 'radio' || component === 'switch') {
            return 'equal';
        }
        if (component === 'date' || component === 'datetime' || component === 'time') {
            return 'range';
        }
        return 'none';
    }

    function componentOptions(selected) {
        var html = '';
        COMPONENTS.forEach(function (item) {
            html += '<option value="' + item.value + '"' + (item.value === selected ? ' selected' : '') + '>' + item.label + '</option>';
        });
        return html;
    }

    function searchOptions(selected) {
        var html = '';
        SEARCHES.forEach(function (item) {
            html += '<option value="' + item.value + '"' + (item.value === selected ? ' selected' : '') + '>' + item.label + '</option>';
        });
        return html;
    }

    function dictOptions(dictValue) {
        var html = '<option value="custom"' + (dictValue === 'custom' ? ' selected' : '') + '>自定义选项</option>';
        var found = false;
        dicts.forEach(function (item) {
            var value = 'dict:' + item.code;
            if (value === dictValue) {
                found = true;
            }
            html += '<option value="' + FA.util.escape(value) + '"' + (value === dictValue ? ' selected' : '') + '>'
                + '字典 · ' + FA.util.escape(item.name) + '（' + FA.util.escape(item.code) + '）</option>';
        });
        if (dictValue !== 'custom' && !found) {
            html += '<option value="' + FA.util.escape(dictValue) + '" selected>已失效字典（'
                + FA.util.escape(dictValue.replace('dict:', '')) + '）</option>';
        }
        return html;
    }

    function fieldRowHtml(field) {
        var component = field.component || 'text';
        var ignored = Number(field.form) !== 1 && Number(field.list) !== 1;
        var optionText = field.option_text || '';
        if (!optionText && field.dict) {
            optionText = 'dict:' + field.dict;
        } else if (!optionText && field.options && field.options.length) {
            optionText = field.options.map(function (item) {
                return item.value + '=' + item.label;
            }).join(',');
        }
        var useOptions = needOptions(component);
        var isDict = optionText.indexOf('dict:') === 0;
        var customText = isDict ? '' : optionText;

        return '<tr data-field="' + FA.util.escape(field.name) + '"' + (ignored ? ' class="fa-field-ignored"' : '') + '>'
            + '<td class="fa-field-checkcell"><input type="checkbox" class="fa-field-check"></td>'
            + '<td><span class="fa-field-name">' + FA.util.escape(field.name) + '</span>'
            + '<span class="fa-field-type">' + FA.util.escape(field.type || '') + '</span></td>'
            + '<td><input type="text" class="layui-input fa-field-title" value="' + FA.util.escape(field.title || field.comment || field.name) + '"></td>'
            + '<td><select class="fa-field-component">' + componentOptions(component) + '</select></td>'
            + '<td class="fa-field-optcell">'
            + '<select class="fa-field-dict">' + dictOptions(isDict ? optionText : 'custom') + '</select>'
            + '<input type="text" class="layui-input fa-field-options" value="' + FA.util.escape(customText) + '"'
            + (useOptions && !isDict ? '' : ' disabled style="display:none"') + ' placeholder="1=启用,0=禁用"></td>'
            + '<td class="fa-field-switchcell"><input type="checkbox" class="fa-field-form"' + (Number(field.form) === 1 ? ' checked' : '') + '></td>'
            + '<td class="fa-field-switchcell"><input type="checkbox" class="fa-field-list"' + (Number(field.list) === 1 ? ' checked' : '') + '></td>'
            + '<td><select class="fa-field-search">' + searchOptions(field.search || 'none') + '</select></td>'
            + '<td class="fa-field-switchcell"><input type="checkbox" class="fa-field-require"' + (Number(field.require) === 1 ? ' checked' : '') + '></td>'
            + '<td class="fa-field-switchcell"><input type="checkbox" class="fa-field-unique"' + (Number(field.unique) === 1 ? ' checked' : '') + '></td>'
            + '<td class="fa-field-sortcell">'
            + '<button type="button" class="fa-field-move" data-dir="up" title="上移">↑</button>'
            + '<button type="button" class="fa-field-move" data-dir="down" title="下移">↓</button>'
            + '</td></tr>';
    }

    function renderFieldRows(fields) {
        var $ = FA.$;
        if (!fields.length) {
            $('#fa-field-rows').html('<tr><td colspan="11" class="fa-field-loading">该表没有可配置字段</td></tr>');
            return;
        }
        var html = '';
        fields.forEach(function (field) {
            html += fieldRowHtml(field);
        });
        $('#fa-field-rows').html(html);
        $('#fa-field-rows tr[data-field]').each(function () {
            updateFieldRow($(this));
        });
    }

    function updateFieldRow($tr) {
        var component = $tr.find('.fa-field-component').val();
        var useOptions = needOptions(component);
        var $dict = $tr.find('.fa-field-dict');
        var $options = $tr.find('.fa-field-options');
        var dictValue = String($dict.val() || 'custom');
        var isDict = dictValue.indexOf('dict:') === 0;
        $dict.prop('disabled', !useOptions);
        if (!useOptions || isDict) {
            $options.prop('disabled', true).hide();
        } else {
            $options.prop('disabled', false).show();
        }
        var ignored = !$tr.find('.fa-field-form').prop('checked') && !$tr.find('.fa-field-list').prop('checked');
        $tr.toggleClass('fa-field-ignored', ignored);
    }

    /**
     * 读取表字段配置并渲染
     * @param {object} opts {url, table, app, controller}
     * @param {Function} [done] 回调，参数为接口返回数据
     * @returns {void}
     */
    function loadFields(opts, done) {
        var $ = FA.$;
        $('#fa-field-rows').html('<tr><td colspan="11" class="fa-field-loading">正在读取字段…</td></tr>');
        FA.request.get(opts.url, {table: opts.table, app: opts.app || 'admin', controller: opts.controller || ''}, function (data) {
            dicts = data.dicts || [];
            renderFieldRows(data.fields || []);
            $('#fa-field-status').text('共 ' + (data.fields || []).length + ' 个字段；行顺序即表单与列表顺序');
            if (done) {
                done(data);
            }
        }, {
            error: function () {
                $('#fa-field-rows').html('<tr><td colspan="11" class="fa-field-loading">字段读取失败，请关闭弹窗重试</td></tr>');
                $('#fa-field-status').text('读取失败');
            }
        });
    }

    function selectedFieldRows() {
        return FA.$('#fa-field-rows tr[data-field]').filter(function () {
            return FA.$(this).find('.fa-field-check').prop('checked');
        });
    }

    function applyFieldBatch($rows, component) {
        var $ = FA.$;
        if (!component) {
            FA.modal.msg('请先选择要设置的控件类型', {icon: 2});
            return;
        }
        if (!$rows.length) {
            FA.modal.msg('请先勾选要设置的字段', {icon: 2});
            return;
        }
        $rows.each(function () {
            var $tr = $(this);
            if (component === '__ignore') {
                $tr.find('.fa-field-form, .fa-field-list').prop('checked', false);
                $tr.find('.fa-field-search').val('none');
            } else {
                $tr.find('.fa-field-component').val(component);
                $tr.find('.fa-field-search').val(defaultSearch(component));
                if (!$tr.find('.fa-field-form').prop('checked') && !$tr.find('.fa-field-list').prop('checked')) {
                    $tr.find('.fa-field-form').prop('checked', true);
                }
            }
            updateFieldRow($tr);
        });
    }

    function collectFieldRows() {
        var $ = FA.$;
        var list = [];
        $('#fa-field-rows tr[data-field]').each(function (index) {
            var $tr = $(this);
            var dictValue = String($tr.find('.fa-field-dict').val() || 'custom');
            list.push({
                name: String($tr.data('field')),
                title: String($tr.find('.fa-field-title').val() || '').trim(),
                component: $tr.find('.fa-field-component').val(),
                option_text: dictValue.indexOf('dict:') === 0
                    ? dictValue
                    : String($tr.find('.fa-field-options').val() || '').trim(),
                form: $tr.find('.fa-field-form').prop('checked') ? 1 : 0,
                list: $tr.find('.fa-field-list').prop('checked') ? 1 : 0,
                search: $tr.find('.fa-field-search').val(),
                require: $tr.find('.fa-field-require').prop('checked') ? 1 : 0,
                unique: $tr.find('.fa-field-unique').prop('checked') ? 1 : 0,
                sort: index
            });
        });
        return list;
    }

    function validateFieldRows(fields) {
        for (var i = 0; i < fields.length; i++) {
            var field = fields[i];
            if (needOptions(field.component) && field.option_text === '') {
                return '字段「' + field.name + '」使用选择控件，请选择数据字典或填写自定义选项';
            }
            if (field.option_text !== '' && field.option_text.indexOf('dict:') !== 0
                && field.option_text.indexOf('=') < 0 && field.option_text.indexOf(':') < 0
                && field.option_text.indexOf('：') < 0) {
                return '字段「' + field.name + '」选项格式应为 1=启用,0=禁用';
            }
        }
        return '';
    }

    /**
     * 绑定字段配置交互（每次打开弹窗调用一次）
     * @returns {void}
     */
    function bindFieldEvents() {
        var $ = FA.$;
        $('#fa-field-check-all').off('change').on('change', function () {
            $('#fa-field-rows .fa-field-check').prop('checked', this.checked);
        });
        // 注意：必须在同一个 off 之后链式绑定，
        // 否则第二次 off('change') 会把前一个委托监听一并移除，导致控件切换后选项框永不启用
        $('#fa-field-rows').off('change')
            .on('change', '.fa-field-component', function () {
                var $tr = $(this).closest('tr');
                $tr.find('.fa-field-search').val(defaultSearch($(this).val()));
                updateFieldRow($tr);
            })
            .on('change', '.fa-field-dict', function () {
                updateFieldRow($(this).closest('tr'));
            })
            .on('change', '.fa-field-form, .fa-field-list', function () {
                updateFieldRow($(this).closest('tr'));
            });
        $('#fa-field-rows').off('click').on('click', '.fa-field-move', function () {
            var $tr = $(this).closest('tr');
            if ($(this).data('dir') === 'up') {
                $tr.prev('tr[data-field]').before($tr);
            } else {
                $tr.next('tr[data-field]').after($tr);
            }
        });
        $('#fa-field-apply-all').off('click').on('click', function () {
            applyFieldBatch($('#fa-field-rows tr[data-field]'), $('#fa-field-batch-component').val());
        });
        $('#fa-field-apply-selected').off('click').on('click', function () {
            applyFieldBatch(selectedFieldRows(), $('#fa-field-batch-component').val());
        });
        $('#fa-field-ignore-selected').off('click').on('click', function () {
            var $rows = selectedFieldRows();
            if (!$rows.length) {
                FA.modal.msg('请先勾选要忽略的字段', {icon: 2});
                return;
            }
            $rows.each(function () {
                var $tr = $(this);
                $tr.find('.fa-field-form, .fa-field-list').prop('checked', false);
                $tr.find('.fa-field-search').val('none');
                updateFieldRow($tr);
            });
        });
    }

    /* ============================ 多表联查 ============================ */

    var joinState = {
        url: '',
        tables: [],
        mainTable: '',
        mainFields: [],
        max: 5
    };

    function joinDefaultSearch(field) {
        if (Number(field.is_pk) === 1 || Number(field.sensitive) === 1) {
            return 'none';
        }
        var component = field.component || '';
        if (['text', 'textarea', 'editor'].indexOf(component) >= 0) {
            return 'like';
        }
        if (['select', 'radio', 'switch', 'checkbox'].indexOf(component) >= 0) {
            return 'equal';
        }
        if (['date', 'datetime', 'time'].indexOf(component) >= 0) {
            return 'range';
        }
        return 'none';
    }

    function joinSearchOptions(selected) {
        var html = '';
        JOIN_SEARCHES.forEach(function (item) {
            html += '<option value="' + item.value + '"' + (item.value === selected ? ' selected' : '') + '>' + item.label + '</option>';
        });
        return html;
    }

    function joinTableOptions(selected) {
        var html = '<option value="">请选择联查表</option>';
        joinState.tables.forEach(function (row) {
            if (row.table === joinState.mainTable) {
                return;
            }
            html += '<option value="' + FA.util.escape(row.table) + '"' + (row.table === selected ? ' selected' : '') + '>'
                + FA.util.escape(row.short) + (row.comment ? '（' + FA.util.escape(row.comment) + '）' : '')
                + '</option>';
        });
        return html;
    }

    function mainFieldOptions(selected) {
        var html = '<option value="">请选择主表字段</option>';
        joinState.mainFields.forEach(function (field) {
            var name = String(field.name || '');
            if (!name) {
                return;
            }
            html += '<option value="' + FA.util.escape(name) + '"' + (name === selected ? ' selected' : '') + '>'
                + FA.util.escape(name) + (field.title || field.comment ? '（' + FA.util.escape(field.title || field.comment) + '）' : '')
                + '</option>';
        });
        return html;
    }

    function joinFieldOptions(fields, selected) {
        var html = '<option value="">请选择联查字段</option>';
        (fields || []).forEach(function (field) {
            if (Number(field.sensitive) === 1 || field.name === 'delete_time') {
                return;
            }
            html += '<option value="' + FA.util.escape(field.name) + '"' + (field.name === selected ? ' selected' : '') + '>'
                + FA.util.escape(field.name) + (field.title ? '（' + FA.util.escape(field.title) + '）' : '')
                + '</option>';
        });
        return html;
    }

    function joinRowHtml() {
        return '<div class="fa-join-card" data-join-row>'
            + '<div class="fa-join-line">'
            + '<span class="fa-join-label">联查表</span><select class="fa-join-table fa-join-select">' + joinTableOptions('') + '</select>'
            + '<span class="fa-join-label">方式</span><select class="fa-join-type fa-join-select"><option value="left">LEFT JOIN</option><option value="inner">INNER JOIN</option></select>'
            + '<span class="fa-join-label">主表字段</span><select class="fa-join-main fa-join-select"></select>'
            + '<span class="fa-join-label">联查字段</span><select class="fa-join-field fa-join-select"></select>'
            + '<button type="button" class="layui-btn layui-btn-xs layui-btn-danger fa-join-del">删除</button>'
            + '</div>'
            + '<div class="fa-join-fields">'
            + '<div class="fa-join-fields-head"><span class="fa-join-fields-title">输出字段（只读）</span>'
            + '<label class="fa-join-checkall"><input type="checkbox" class="fa-join-checkall-input"> 全选</label>'
            + '<span class="fa-join-meta"></span></div>'
            + '<div class="fa-join-field-list"><span class="fa-join-loading">请选择联查表</span></div>'
            + '</div></div>';
    }

    /**
     * 初始化联查面板
     * @param {object} opts {url, tables, mainTable, mainFields}
     * @returns {void}
     */
    function initJoins(opts) {
        joinState.url = opts.url || '';
        joinState.tables = opts.tables || [];
        joinState.mainTable = opts.mainTable || '';
        joinState.mainFields = opts.mainFields || [];
        joinState.max = Number(opts.max) || 5;
        FA.$('#fa-join-rows').empty();
        updateJoinAddState();
    }

    function setMainFields(fields) {
        joinState.mainFields = fields || [];
        FA.$('#fa-join-rows .fa-join-main').each(function () {
            var $select = FA.$(this);
            $select.empty().append(mainFieldOptions($select.data('selected') || ''));
        });
    }

    function updateJoinAddState() {
        var count = FA.$('#fa-join-rows .fa-join-card').length;
        FA.$('#fa-join-add').prop('disabled', count >= joinState.max)
            .toggleClass('layui-btn-disabled', count >= joinState.max);
    }

    function renderJoinMeta($card, data, saved) {
        var fields = data.fields || [];
        var $main = $card.find('.fa-join-main');
        var selectedMain = saved && saved.main_field ? saved.main_field : (data.guess_main_field || '');
        $main.html(mainFieldOptions(selectedMain));
        $main.data('selected', selectedMain);

        var $joinField = $card.find('.fa-join-field');
        var selectedJoin = saved && saved.join_field ? saved.join_field : (data.pk || '');
        $joinField.html(joinFieldOptions(fields, selectedJoin));

        var savedMap = {};
        if (saved && saved.fields && saved.fields.length) {
            saved.fields.forEach(function (item) {
                savedMap[item.name] = item.search || 'none';
            });
        } else {
            (data.default_fields || []).forEach(function (name) {
                savedMap[name] = '';
            });
        }
        var html = '';
        fields.forEach(function (field) {
            if (Number(field.sensitive) === 1 || field.name === 'delete_time') {
                return;
            }
            var checked = Object.prototype.hasOwnProperty.call(savedMap, field.name);
            var search = checked ? (savedMap[field.name] || joinDefaultSearch(field)) : joinDefaultSearch(field);
            html += '<label class="fa-join-field-item' + (checked ? ' is-checked' : '') + '" data-name="' + FA.util.escape(field.name) + '">'
                + '<input type="checkbox" class="fa-join-field-check"' + (checked ? ' checked' : '') + '>'
                + '<span class="fa-join-field-name">' + FA.util.escape(field.title || field.name) + '</span>'
                + '<select class="fa-join-field-search"' + (checked ? '' : ' disabled') + '>' + joinSearchOptions(search) + '</select>'
                + '</label>';
        });
        $card.find('.fa-join-field-list').html(html || '<span class="fa-join-loading">该表没有可输出字段</span>');
        $card.find('.fa-join-meta').text((data.comment || data.short || '') + ' · 主键 ' + (data.pk || 'id'));

        // 联查方式与表格字段（保存值优先）
        $card.find('.fa-join-type').val(saved && saved.type === 'inner' ? 'inner' : 'left');
        $card.find('.fa-join-table').val(data.table || (saved && saved.table) || '');
        syncJoinCheckAll($card);
    }

    function syncJoinCheckAll($card) {
        var $items = $card.find('.fa-join-field-check');
        var $checked = $card.find('.fa-join-field-check:checked');
        var $all = $card.find('.fa-join-checkall-input');
        $all.prop('checked', $items.length > 0 && $checked.length === $items.length)
            .prop('disabled', $items.length === 0);
    }

    function loadJoinMeta($card, table, saved) {
        if (!table) {
            $card.find('.fa-join-main').html(mainFieldOptions(''));
            $card.find('.fa-join-field').html('<option value="">请选择联查字段</option>');
            $card.find('.fa-join-field-list').html('<span class="fa-join-loading">请选择联查表</span>');
            $card.find('.fa-join-meta').text('');
            return;
        }
        $card.find('.fa-join-field-list').html('<span class="fa-join-loading">正在读取联查字段…</span>');
        FA.request.get(joinState.url, {table: table, main: joinState.mainTable}, function (data) {
            renderJoinMeta($card, data, saved || null);
        }, {
            error: function () {
                $card.find('.fa-join-field-list').html('<span class="fa-join-loading">联查字段读取失败</span>');
            }
        });
    }

    /**
     * 渲染联查配置（配置来自 fields 接口的 joins 回填）
     * @param {object} config {enabled:0|1, tables:[{table,type,main_field,join_field,fields:[{name,search}]}]}
     * @returns {void}
     */
    function renderJoins(config) {
        var $ = FA.$;
        var tables = config && config.tables ? config.tables : [];
        // 回填启用状态：有保存的联查表时自动展开面板
        toggleJoins(tables.length > 0 && (config.enabled === true || Number(config.enabled) === 1));
        var $rows = $('#fa-join-rows').empty();
        tables.forEach(function (row) {
            var $card = $(joinRowHtml());
            $rows.append($card);
            $card.data('saved', row);
            loadJoinMeta($card, row.table || '', row);
        });
        updateJoinAddState();
    }

    function toggleJoins(enabled) {
        FA.$('#fa-join-enabled').prop('checked', !!enabled);
        FA.$('#fa-join-panel').toggle(!!enabled);
        // 启用后主区域切换为左右分栏：左侧联查配置独立滚动，不再挤压右侧字段区高度
        FA.$('.fa-build-body').toggleClass('is-joins', !!enabled);
    }

    /**
     * 收集联查配置
     * @returns {object} {enabled:0|1,tables:[...]}
     */
    function collectJoins() {
        var $ = FA.$;
        var enabled = $('#fa-join-enabled').prop('checked');
        var tables = [];
        if (enabled) {
            $('#fa-join-rows .fa-join-card').each(function () {
                var $card = $(this);
                var table = String($card.find('.fa-join-table').val() || '');
                if (table === '') {
                    return;
                }
                var fields = [];
                $card.find('.fa-join-field-item').each(function () {
                    var $item = $(this);
                    if ($item.find('.fa-join-field-check').prop('checked')) {
                        fields.push({
                            name: String($item.data('name')),
                            search: $item.find('.fa-join-field-search').val() || 'none'
                        });
                    }
                });
                tables.push({
                    table: table,
                    type: $card.find('.fa-join-type').val() === 'inner' ? 'inner' : 'left',
                    main_field: String($card.find('.fa-join-main').val() || ''),
                    join_field: String($card.find('.fa-join-field').val() || ''),
                    fields: fields
                });
            });
        }
        return {enabled: enabled ? 1 : 0, tables: tables};
    }

    /**
     * 校验联查配置
     * @returns {string} 错误文案，空串表示通过
     */
    function validateJoins() {
        var $ = FA.$;
        if (!$('#fa-join-enabled').prop('checked')) {
            return '';
        }
        var $cards = $('#fa-join-rows .fa-join-card');
        if (!$cards.length) {
            return '已启用多表联查，请添加至少一张联查表';
        }
        if ($cards.length > joinState.max) {
            return '最多支持 ' + joinState.max + ' 张联查表';
        }
        var error = '';
        $cards.each(function (index) {
            var $card = $(this);
            var table = String($card.find('.fa-join-table').val() || '');
            if (table === '') {
                error = '第 ' + (index + 1) + ' 张联查表未选择';
                return false;
            }
            if (!$card.find('.fa-join-main').val()) {
                error = '联查表 ' + table + ' 未选择主表关联字段';
                return false;
            }
            if (!$card.find('.fa-join-field').val()) {
                error = '联查表 ' + table + ' 未选择联查字段';
                return false;
            }
            if (!$card.find('.fa-join-field-check:checked').length) {
                error = '联查表 ' + table + ' 至少选择一个输出字段';
                return false;
            }
        });
        return error;
    }

    /**
     * 绑定联查面板交互（每次打开弹窗调用一次）
     * @returns {void}
     */
    function bindJoins() {
        var $ = FA.$;
        $('#fa-join-add').off('click.genjoin').on('click.genjoin', function () {
            var $rows = $('#fa-join-rows');
            if ($rows.find('.fa-join-card').length >= joinState.max) {
                FA.modal.msg('最多支持 ' + joinState.max + ' 张联查表', {icon: 2});
                return;
            }
            $rows.append(joinRowHtml());
            updateJoinAddState();
        });
        $('#fa-join-rows').off('.genjoin')
            .on('change.genjoin', '.fa-join-table', function () {
                var $card = $(this).closest('.fa-join-card');
                $card.data('saved', null);
                loadJoinMeta($card, String($(this).val() || ''), null);
            })
            .on('change.genjoin', '.fa-join-field-check', function () {
                var $item = $(this).closest('.fa-join-field-item');
                $item.toggleClass('is-checked', this.checked);
                $item.find('.fa-join-field-search').prop('disabled', !this.checked);
                syncJoinCheckAll($(this).closest('.fa-join-card'));
            })
            .on('change.genjoin', '.fa-join-checkall-input', function () {
                var checked = this.checked;
                var $card = $(this).closest('.fa-join-card');
                $card.find('.fa-join-field-check').prop('checked', checked).trigger('change');
            })
            .on('click.genjoin', '.fa-join-del', function () {
                $(this).closest('.fa-join-card').remove();
                updateJoinAddState();
            });
    }

    return {
        COMPONENTS: COMPONENTS,
        SEARCHES: SEARCHES,
        needOptions: needOptions,
        defaultSearch: defaultSearch,
        componentOptions: componentOptions,
        searchOptions: searchOptions,
        dictOptions: dictOptions,
        fieldRowHtml: fieldRowHtml,
        renderFieldRows: renderFieldRows,
        updateFieldRow: updateFieldRow,
        loadFields: loadFields,
        selectedFieldRows: selectedFieldRows,
        applyFieldBatch: applyFieldBatch,
        collectFieldRows: collectFieldRows,
        validateFieldRows: validateFieldRows,
        bindFieldEvents: bindFieldEvents,
        joins: {
            init: initJoins,
            setMainFields: setMainFields,
            render: renderJoins,
            toggle: toggleJoins,
            collect: collectJoins,
            validate: validateJoins,
            bind: bindJoins
        }
    };
});
