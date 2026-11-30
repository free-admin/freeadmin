/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 代码生成页面脚本（应用管理 + 可视化 CRUD 生成器）
 | 后端契约：
 |   GET  /admin/build/apps         应用清单（内置应用 + 生成应用）
 |   POST /admin/build/appGenerate  生成应用（调用 freeadmin:app）
 |   POST /admin/build/appDelete    删除生成应用（含应用专属表，业务数据表保留）
 |   GET  /admin/build/tables       数据表清单（含推导控制器名与已生成标记）
 |   POST /admin/build/generate     执行 freeadmin:build 命令（参数同命令选项）
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/build';
    var apps = [];
    var appRows = [];
    var allRows = [];
    var apiVersions = [];
    var appRendered = false;
    var isSuper = Number(FA.config.isSuper) === 1;

    /* ============================ 应用管理 ============================ */

    /**
     * 渲染应用列表（本地数据，一次性加载）
     * @returns {void}
     */
    function renderApps() {
        // 首次渲染后改用 reload，避免重复初始化同一表格实例
        if (appRendered) {
            FA.layui.table.reload('appTable', {data: appRows, page: false});
            return;
        }
        FA.layui.table.render({
            elem: '#appTable',
            id: 'appTable',
            data: appRows,
            page: false,
            size: 'sm',
            even: true,
            text: {none: '暂无应用'},
            // 名称类列不设固定宽，由 layui 把容器剩余宽度分给两列；数值列保持紧凑固定宽
            cols: [[
                {field: 'name', title: '应用名', minWidth: 130, templet: function (row) {
                    return '<span style="font-weight:600;color:#2c3444">' + FA.util.escape(row.name) + '</span>';
                }},
                {field: 'title', title: '应用名称', minWidth: 150, templet: function (row) {
                    return FA.util.escape(row.title || row.name);
                }},
                {field: 'type', title: '类型', width: 110, align: 'center', templet: function (row) {
                    var cls = 'layui-bg-gray';
                    if (row.type === 'admin') {
                        cls = 'layui-bg-blue';
                    } else if (row.type === 'front') {
                        cls = 'layui-bg-green';
                    } else if (row.type === 'manual') {
                        cls = 'layui-bg-orange';
                    }
                    return '<span class="layui-badge ' + cls + '">'
                        + FA.util.escape(row.type_text || '') + '</span>';
                }},
                {field: 'controllers', title: '控制器', width: 80, align: 'center'},
                {field: 'modules', title: 'CRUD 模块', width: 110, align: 'center'},
                {field: 'api_files', title: 'API 文件', width: 100, align: 'center'},
                {field: 'nodes', title: '权限节点', width: 100, align: 'center'},
                {field: 'menus', title: '菜单', width: 70, align: 'center'},
                {field: 'created_at', title: '创建时间', width: 160, templet: function (row) {
                    return row.created_at ? FA.util.escape(row.created_at) : '<span class="layui-word-aux">-</span>';
                }},
                {title: '操作', width: 140, align: 'center', templet: function (row) {
                    if (Number(row.deletable) !== 1) {
                        return '<span class="layui-word-aux">不可删除</span>';
                    }
                    if (!isSuper) {
                        return '<span class="layui-word-aux">仅超管可删</span>';
                    }
                    return '<a class="layui-btn layui-btn-xs layui-btn-danger" lay-event="app-delete">'
                        + '<i class="layui-icon layui-icon-delete"></i> 删除</a>';
                }}
            ]]
        });
        appRendered = true;
    }

    /**
     * 拉取应用清单并刷新
     * @param {Function} [done] 回调
     * @returns {void}
     */
    function loadApps(done) {
        FA.request.get(base + '/apps', {}, function (data) {
            appRows = data.list || [];
            isSuper = Number(data.is_super) === 1;
            renderApps();
            if (done) {
                done();
            }
        });
    }

    /**
     * 主体表下拉选项（取自数据表清单，排除内置应用与系统表）
     * @returns {string}
     */
    function subjectOptions() {
        if (!allRows.length) {
            return '<option value="">暂无可选数据表，请先创建业务表</option>';
        }
        var html = '';
        allRows.forEach(function (row) {
            html += '<option value="' + FA.util.escape(row.table) + '">'
                + FA.util.escape(row.short)
                + (row.comment ? '（' + FA.util.escape(row.comment) + '）' : '')
                + '</option>';
        });
        return html;
    }

    /**
     * 应用类型联动：前台应用不生成菜单、不绑定主体、不独立权限
     * @param {object} layero 弹层元素
     * @param {boolean} isFront 是否前台应用
     * @returns {void}
     */
    function applyAppType(layero, isFront) {
        var $ = FA.$;
        $(layero).find('#fa-app-menu-item').toggle(!isFront);
        $(layero).find('#fa-app-auth-item').toggle(!isFront);
        $(layero).find('#fa-app-subject-item').toggle(!isFront);
        $(layero).find('#fa-app-type-tip').text(isFront
            ? '前台应用：生成登录界面与单页首页，不生成左侧菜单、主体绑定与独立权限'
            : '后台应用：生成左侧菜单、登录界面、权限节点与默认角色');
        if (isFront) {
            $(layero).find('#fa-app-subject-fields').hide();
            $(layero).find('#fa-app-form input[name="subject"]').prop('checked', false);
            $(layero).find('#fa-app-form input[name="auth"][value="inherit"]').prop('checked', true);
            FA.layui.form.render('checkbox', 'fa-app-form');
            FA.layui.form.render('radio', 'fa-app-form');
        }
    }

    /**
     * 生成应用弹窗
     * @returns {number} layer index
     */
    function openAppGenerate() {
        var $ = FA.$;
        var html = '<form class="layui-form fa-modal-form" id="fa-app-form" lay-filter="fa-app-form" style="padding:20px 24px 4px" onsubmit="return false;">';

        html += '<div class="layui-form-item"><label class="layui-form-label">应用类型</label><div class="layui-input-block">'
            + '<input type="radio" name="type" value="admin" title="后台应用" lay-filter="fa-app-type" checked>'
            + '<input type="radio" name="type" value="front" title="前台应用" lay-filter="fa-app-type">'
            + '<div class="fa-tip-inline" id="fa-app-type-tip">后台应用：生成左侧菜单、登录界面、权限节点与默认角色</div>'
            + '</div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">应用名</label><div class="layui-input-block">'
            + '<input type="text" name="name" class="layui-input" placeholder="小写字母开头，如 shop" autocomplete="off">'
            + '<div class="fa-tip-inline">对应目录 app/{应用名}，仅允许小写字母、数字与下划线</div></div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">应用名称</label><div class="layui-input-block">'
            + '<input type="text" name="title" class="layui-input" placeholder="如 商城" autocomplete="off"></div></div>';

        html += '<div class="layui-form-item" id="fa-app-menu-item"><label class="layui-form-label">默认菜单</label><div class="layui-input-block">'
            + '<input type="checkbox" name="menu" value="1" lay-skin="primary" title="生成后自动创建左侧菜单" checked></div></div>';

        html += '<div class="layui-form-item" id="fa-app-auth-item"><label class="layui-form-label">权限体系</label><div class="layui-input-block">'
            + '<input type="radio" name="auth" value="inherit" title="继承总后台" lay-filter="fa-app-auth" checked>'
            + '<input type="radio" name="auth" value="independent" title="独立权限" lay-filter="fa-app-auth">'
            + '<div class="fa-tip-inline" id="fa-app-auth-tip">继承：与总后台共用管理员、角色、部门、菜单等权限相关的表</div>'
            + '</div></div>';

        html += '<div class="layui-form-item" id="fa-app-subject-item"><label class="layui-form-label">绑定主体表</label><div class="layui-input-block">'
            + '<input type="checkbox" name="subject" value="1" lay-skin="switch" lay-text="绑定|不绑定" lay-filter="fa-app-subject">'
            + '<div class="fa-tip-inline">主体是应用的核心实体（如机构/企业/门店），绑定后管理员与业务数据按主体隔离</div>'
            + '</div></div>';

        html += '<div id="fa-app-subject-fields" style="display:none">'
            + '<div class="layui-form-item"><label class="layui-form-label">主体表</label><div class="layui-input-block">'
            + '<select name="subject_table">' + subjectOptions() + '</select>'
            + '<div class="fa-tip-inline">选择一张业务表作为应用主体（仅列出业务表）</div></div></div>'
            + '<div class="layui-form-item"><label class="layui-form-label">主体名称</label><div class="layui-input-block">'
            + '<input type="text" name="subject_title" class="layui-input" value="主体" placeholder="如 机构 / 企业 / 门店"></div></div>'
            + '<div class="layui-form-item"><label class="layui-form-label">主键字段</label><div class="layui-input-block">'
            + '<input type="text" name="subject_pk" class="layui-input" value="id" placeholder="主体表主键字段，默认 id"></div></div>'
            + '</div>';

        html += '<div class="layui-form-item"><div class="layui-input-block" style="margin-left:110px">'
            + '<span class="layui-word-aux">独立权限：新建本应用专属管理员/部门/角色表，在应用内维护；菜单与权限节点由总后台统一管理</span>'
            + '</div></div>';

        html += '</form>';

        var index = FA.layui.layer.open({
            type: 1,
            title: '生成应用',
            content: html,
            area: ['680px', 'auto'],
            maxHeight: 680,
            shadeClose: false,
            btn: ['开始生成', '取消'],
            success: function (layero) {
                FA.layui.form.render(null, 'fa-app-form');
                $(layero).find('#fa-app-form input[name="name"]').trigger('focus');
                // 类型切换：前台应用不生成菜单、不绑定主体、不独立权限
                FA.layui.form.on('radio(fa-app-type)', function (data) {
                    applyAppType(layero, data.value === 'front');
                });
                // 权限体系切换：独立权限新建应用专属权限表
                FA.layui.form.on('radio(fa-app-auth)', function (data) {
                    $(layero).find('#fa-app-auth-tip').text(data.value === 'independent'
                        ? '独立：新建本应用专属管理员/部门/角色表，在应用内维护；菜单与权限节点由总后台统一管理'
                        : '继承：与总后台共用管理员、角色、部门、菜单等权限相关的表');
                });
                // 主体绑定开关：展开主体表/主体名称/主键字段
                FA.layui.form.on('switch(fa-app-subject)', function (data) {
                    $(layero).find('#fa-app-subject-fields').toggle(data.elem.checked);
                });
            },
            yes: function (layerIndex) {
                var data = FA.form.values('#fa-app-form');
                data.type = data.type === 'front' ? 'front' : 'admin';
                data.menu = (data.type === 'admin' && data.menu === '1') ? '1' : '0';
                data.auth = (data.type === 'admin' && data.auth === 'independent') ? 'independent' : 'inherit';
                data.subject = (data.type === 'admin' && data.subject === '1') ? '1' : '0';
                data.subject_table = data.subject === '1' ? (data.subject_table || '') : '';
                data.subject_pk = data.subject === '1' ? (data.subject_pk || 'id') : 'id';
                data.subject_title = data.subject === '1' ? (data.subject_title || '主体') : '主体';
                if (!data.name) {
                    FA.modal.msg('请输入应用名', {icon: 2});
                    return;
                }
                if (data.subject === '1' && !data.subject_table) {
                    FA.modal.msg('请选择主体表', {icon: 2});
                    return;
                }
                FA.request.post(base + '/appGenerate', data, function (resData, res) {
                    FA.layui.layer.close(layerIndex);
                    showAppResult(res.msg || '应用创建成功', resData);
                    loadApps();
                    // 目标应用下拉同步刷新
                    loadTables();
                }, {loadingText: '正在创建应用，请稍候…'});
            }
        });
        return index;
    }

    /**
     * 应用生成结果
     * @param {string} msg
     * @param {object} data
     * @returns {void}
     */
    function showAppResult(msg, data) {
        var name = data.name || '';
        var isFront = data.type === 'front';
        var lines = [];
        lines.push('访问地址：/' + FA.util.escape(name) + '/index/index');
        lines.push('登录地址：/' + FA.util.escape(name) + '/login/index'
            + (data.auth === 'independent' ? '（使用应用独立管理员账号，初始密码见上方输出）' : '（使用总后台管理员账号）'));
        if (!isFront) {
            lines.push('已创建本应用左侧菜单（刷新后台可见）与默认角色');
        }
        if (Number(data.subject) === 1) {
            lines.push('已绑定主体表 ' + FA.util.escape(data.subject_table || '') + '，业务数据按 subject_id 自动隔离');
        }
        if (data.auth === 'independent') {
            lines.push('独立权限：已创建 ' + FA.util.escape(name) + '_admin / _dept / _role 等表，管理员/部门/角色在应用内维护');
            lines.push('菜单与权限节点由总后台统一管理：菜单管理选择应用「' + FA.util.escape(name) + '」，权限节点在节点管理中维护');
        }
        var html = '<div style="padding:16px 20px">'
            + '<div class="layui-word-aux" style="margin-bottom:10px">' + FA.util.escape(msg)
            + '（' + FA.util.escape(data.type_text || '') + '）</div>'
            + '<pre class="fa-build-output">' + FA.util.escape(data.output || '') + '</pre>'
            + '<div class="fa-tip-inline" style="margin-top:12px">'
            + lines.join('<br>') + '<br>删除该应用可在上方应用列表点击「删除」'
            + '</div></div>';
        FA.layui.layer.open({
            type: 1,
            title: '应用创建结果',
            content: html,
            area: ['760px', 'auto'],
            maxHeight: 620,
            shadeClose: true
        });
    }

    /**
     * 删除应用弹窗（要求输入应用名二次确认）
     * @param {object} row
     * @returns {void}
     */
    function openAppDelete(row) {
        var $ = FA.$;
        var name = row.name;
        var html = '<div style="padding:20px 24px">'
            + '<div class="layui-elem-quote layui-quote-nm" style="margin-bottom:16px">'
            + '将删除应用 <b>' + FA.util.escape(name) + '</b> 的代码、静态脚本、关联菜单、权限节点，'
            + '以及创建应用时生成的数据表（权限/菜单/主体关联）；'
            + '<b>业务数据表不会删除</b>。'
            + '</div>'
            + '<form class="layui-form" id="fa-app-delete-form" onsubmit="return false;">'
            + '<div class="layui-form-item"><label class="layui-form-label">确认应用名</label><div class="layui-input-block">'
            + '<input type="text" name="confirm" class="layui-input" autocomplete="off" placeholder="请输入 '
            + FA.util.escape(name) + ' 确认删除"></div></div></form></div>';

        FA.layui.layer.open({
            type: 1,
            title: '删除应用：' + name,
            content: html,
            area: ['560px', 'auto'],
            shadeClose: false,
            btn: ['确认删除', '取消'],
            yes: function (index) {
                var confirm = ($('#fa-app-delete-form input[name="confirm"]').val() || '').trim();
                if (confirm !== name) {
                    FA.modal.msg('请输入正确的应用名确认删除', {icon: 2});
                    return;
                }
                FA.request.post(base + '/appDelete', {name: name, confirm: confirm}, function (resData, res) {
                    FA.layui.layer.close(index);
                    FA.modal.success(res.msg || '应用已删除', function () {
                        loadApps();
                        loadTables();
                    });
                }, {loadingText: '正在删除应用，请稍候…'});
            }
        });
    }

    /* ============================ 字段配置 ============================ */

    /** 可用数据字典（由 fields 接口返回） */
    var dicts = [];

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

    /**
     * 是否需要选项配置
     * @param {string} component
     * @returns {boolean}
     */
    function needOptions(component) {
        return ['select', 'radio', 'checkbox'].indexOf(component) >= 0;
    }

    /**
     * 控件对应的默认搜索方式
     * @param {string} component
     * @returns {string}
     */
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

    /**
     * 控件下拉选项
     * @param {string} selected
     * @returns {string}
     */
    function componentOptions(selected) {
        var html = '';
        COMPONENTS.forEach(function (item) {
            html += '<option value="' + item.value + '"' + (item.value === selected ? ' selected' : '') + '>' + item.label + '</option>';
        });
        return html;
    }

    /**
     * 搜索方式下拉选项
     * @param {string} selected
     * @returns {string}
     */
    function searchOptions(selected) {
        var html = '';
        SEARCHES.forEach(function (item) {
            html += '<option value="' + item.value + '"' + (item.value === selected ? ' selected' : '') + '>' + item.label + '</option>';
        });
        return html;
    }

    /**
     * 选项/字典下拉：自定义选项 + 数据字典
     * @param {string} dictValue 当前值：custom 或 dict:code
     * @returns {string}
     */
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
        // 已保存但字典已被删除/禁用的，保留下拉值避免回填丢失
        if (dictValue !== 'custom' && !found) {
            html += '<option value="' + FA.util.escape(dictValue) + '" selected>已失效字典（'
                + FA.util.escape(dictValue.replace('dict:', '')) + '）</option>';
        }
        return html;
    }

    /**
     * 单行字段配置
     * @param {object} field
     * @returns {string}
     */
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

    /**
     * 渲染字段行
     * @param {Array} fields
     * @returns {void}
     */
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

    /**
     * 同步行状态（选项输入启用、忽略样式）
     * @param {jQuery} $tr
     * @returns {void}
     */
    function updateFieldRow($tr) {
        var component = $tr.find('.fa-field-component').val();
        var useOptions = needOptions(component);
        var $dict = $tr.find('.fa-field-dict');
        var $options = $tr.find('.fa-field-options');
        var dictValue = String($dict.val() || 'custom');
        var isDict = dictValue.indexOf('dict:') === 0;
        $dict.prop('disabled', !useOptions);
        if (!useOptions || isDict) {
            // 非选择控件或已选字典时，自定义选项输入框禁用并隐藏
            $options.prop('disabled', true).hide();
        } else {
            $options.prop('disabled', false).show();
        }
        var ignored = !$tr.find('.fa-field-form').prop('checked') && !$tr.find('.fa-field-list').prop('checked');
        $tr.toggleClass('fa-field-ignored', ignored);
    }

    /**
     * 上级 ID 字段下拉（排除主键与系统字段）
     * @param {Array} fields 字段清单
     * @param {string} [selected] 已保存的上级字段
     * @returns {void}
     */
    function renderTreePid(fields, selected) {
        var $ = FA.$;
        var select = $('#fa-tree-pid');
        if (!select.length) {
            return;
        }
        var options = ['<option value="">请选择上级字段</option>'];
        var usable = 0;
        var guess = '';
        (fields || []).forEach(function (field) {
            var name = String(field.name || '');
            if (!name || Number(field.is_pk) === 1 || Number(field.is_system) === 1) {
                return;
            }
            usable++;
            var title = field.title || field.comment || '';
            options.push('<option value="' + FA.util.escape(name) + '">' + FA.util.escape(name)
                + (title ? '（' + FA.util.escape(title) + '）' : '') + '</option>');
            if (guess === '' && ['pid', 'parent_id', 'parentid', 'father_id', 'up_id'].indexOf(name) >= 0) {
                guess = name;
            }
        });
        select.html(usable ? options.join('') : '<option value="">无可选字段</option>');
        var value = String(selected || '');
        if (!value || !select.find('option[value="' + value + '"]').length) {
            value = guess;
        }
        select.val(value);
        FA.form.render('#fa-build-form', 'select');
    }

    /**
     * 回填树状配置（保存过的树状开关与上级字段）
     * @param {object} data fields 接口返回
     * @returns {void}
     */
    function applyTreeConfig(data) {
        var $ = FA.$;
        var tree = Number(data.tree) === 1;
        $('#fa-build-form input[name="tree"]').prop('checked', tree);
        $('#fa-tree-pid-item').toggle(tree);
        renderTreePid(data.fields || [], data.tree_pid || '');
        FA.layui.form.render('checkbox', 'fa-build-form');
    }

    /**
     * 读取表字段配置
     * @param {object} row 表信息
     * @param {string} controller 控制器名
     * @returns {void}
     */
    function loadFieldRows(row, controller) {
        var $ = FA.$;
        var app = $('#fa-build-form select[name="app"]').val() || 'admin';
        $('#fa-field-rows').html('<tr><td colspan="11" class="fa-field-loading">正在读取字段…</td></tr>');
        FA.request.get(base + '/fields', {table: row.table, app: app, controller: controller || ''}, function (data) {
            dicts = data.dicts || [];
            renderFieldRows(data.fields || []);
            applyTreeConfig(data);
            $('#fa-field-status').text('共 ' + (data.fields || []).length + ' 个字段；行顺序即表单与列表顺序');
        }, {
            error: function () {
                $('#fa-field-rows').html('<tr><td colspan="11" class="fa-field-loading">字段读取失败，请关闭弹窗重试</td></tr>');
                $('#fa-field-status').text('读取失败');
            }
        });
    }

    /**
     * 已勾选的字段行
     * @returns {jQuery}
     */
    function selectedFieldRows() {
        return FA.$('#fa-field-rows tr[data-field]').filter(function () {
            return FA.$(this).find('.fa-field-check').prop('checked');
        });
    }

    /**
     * 批量应用控件类型
     * @param {jQuery} $rows
     * @param {string} component
     * @returns {void}
     */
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

    /**
     * 收集字段配置
     * @returns {Array}
     */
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

    /**
     * 提交前校验字段配置
     * @param {Array} fields
     * @returns {string} 错误文案，空串表示通过
     */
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
     * 绑定字段配置交互
     * @returns {void}
     */
    function bindFieldEvents() {
        var $ = FA.$;
        $('#fa-field-check-all').off('change').on('change', function () {
            $('#fa-field-rows .fa-field-check').prop('checked', this.checked);
        });
        // 注意：这里必须在同一个 off 之后链式绑定，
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

    /* ============================ 数据表 CRUD ============================ */

    /**
     * 渲染表格（本地数据，一次性加载；后端已过滤系统表，仅含业务表）
     * @returns {void}
     */
    function renderTable() {
        FA.layui.table.render({
            elem: '#table',
            id: 'buildTable',
            data: allRows,
            page: {groups: 5, layout: ['count', 'prev', 'page', 'next', 'limit', 'skip'], limits: [10, 20, 50, 100]},
            limit: 20,
            size: 'sm',
            even: true,
            text: {none: '没有可生成的数据表'},
            cols: [[
                {field: 'short', title: '数据表', width: 200, templet: function (row) {
                    return '<span style="font-weight:600;color:#2c3444">' + FA.util.escape(row.short) + '</span>';
                }},
                {field: 'comment', title: '说明', minWidth: 200, templet: function (row) {
                    return row.comment ? FA.util.escape(row.comment) : '<span class="layui-word-aux">-</span>';
                }},
                {field: 'rows', title: '行数', width: 90, align: 'center'},
                {field: 'controller', title: '控制器', width: 180, templet: function (row) {
                    return FA.util.escape(row.controller)
                        + (Number(row.generated) === 1 ? ' <span class="layui-badge layui-bg-blue">已生成</span>' : '');
                }},
                {field: 'table', title: '实际表名', width: 200, templet: function (row) {
                    return '<span class="layui-word-aux">' + FA.util.escape(row.table) + '</span>';
                }},
                {title: '操作', width: 170, align: 'center', templet: function () {
                    return '<a class="layui-btn layui-btn-xs" lay-event="build"><i class="layui-icon layui-icon-code-circle"></i> 生成 CRUD</a>';
                }}
            ]]
        });
    }

    /**
     * 拉取表清单并刷新
     * @param {Function} [done] 回调
     * @returns {void}
     */
    function loadTables(done) {
        FA.request.get(base + '/tables', {}, function (data) {
            allRows = data.list || [];
            apps = data.apps || [];
            apiVersions = data.api_versions || [];
            renderTable();
            if (done) {
                done();
            }
        });
    }

    /**
     * 开关输入项 HTML
     * @param {string} name
     * @param {string} title
     * @param {boolean} checked
     * @param {string} [filter] lay-filter（需要监听切换时传入）
     * @returns {string}
     */
    function switchHtml(name, title, checked, filter) {
        return '<input type="checkbox" name="' + name + '" value="1" lay-skin="primary" title="' + title + '"'
            + (filter ? ' lay-filter="' + filter + '"' : '')
            + (checked ? ' checked' : '') + '>';
    }

    /**
     * API 版本下拉选项（默认版本标注并选中）
     * @returns {string}
     */
    function apiVersionOptions() {
        var list = apiVersions.length ? apiVersions : [{version: 'v1', prefix: '/api/v1', default: 1}];
        var html = '';
        list.forEach(function (item) {
            html += '<option value="' + FA.util.escape(item.version) + '"' + (Number(item.default) === 1 ? ' selected' : '') + '>'
                + FA.util.escape(item.version) + '（' + FA.util.escape(item.prefix) + '）'
                + (Number(item.default) === 1 ? ' - 默认' : '') + '</option>';
        });
        return html;
    }

    /**
     * 生成 CRUD 弹窗（基础参数 + 字段配置）
     * @param {object} row 表信息
     * @returns {void}
     */
    function openGenerate(row) {
        var $ = FA.$;
        var defaultTitle = row.comment || row.controller;
        var html = '<div class="fa-build-dialog">';

        html += '<form class="layui-form fa-build-form-wrap" id="fa-build-form" lay-filter="fa-build-form" onsubmit="return false;">';

        html += '<div class="layui-form-item"><label class="layui-form-label">数据表</label><div class="layui-input-block">'
            + '<input type="text" class="layui-input layui-disabled" value="' + FA.util.escape(row.table) + '" disabled></div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">目标应用</label><div class="layui-input-block"><select name="app">';
        (apps.length ? apps : [{name: 'admin', title: '后台管理（admin）'}]).forEach(function (app) {
            html += '<option value="' + FA.util.escape(app.name) + '">' + FA.util.escape(app.title) + '</option>';
        });
        html += '</select></div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">控制器名</label><div class="layui-input-block">'
            + '<input type="text" name="controller" class="layui-input" value="' + FA.util.escape(row.controller) + '" placeholder="大驼峰，如 Goods">'
            + '</div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">模块名称</label><div class="layui-input-block">'
            + '<input type="text" name="title" class="layui-input" value="' + FA.util.escape(defaultTitle) + '" placeholder="权限节点模块名，如 演示">'
            + '</div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">模块分组</label><div class="layui-input-block">'
            + '<input type="text" name="module" class="layui-input" value="' + FA.util.escape(row.short) + '" placeholder="权限节点 module，如 内容管理">'
            + '</div></div>';

        html += '<div class="layui-form-item fa-build-options"><label class="layui-form-label">功能选项</label><div class="layui-input-block">'
            + switchHtml('page', '列表分页', true)
            + switchHtml('export', 'Excel 导出', true)
            + switchHtml('batch', '批量操作', true)
            + switchHtml('import', 'Excel 导入', false)
            + switchHtml('api', 'API 接口', false, 'fa-api-switch')
            + switchHtml('inline', '行内编辑', false)
            + switchHtml('tab', '表单 Tab 分组', false)
            + switchHtml('tree', '树状数据', false, 'fa-tree-switch')
            + switchHtml('force', '覆盖已有文件', false)
            + '</div></div>';

        html += '<div class="layui-form-item" id="fa-api-version-item" style="display:none"><label class="layui-form-label">API 版本</label><div class="layui-input-block">'
            + '<select name="api_version" id="fa-api-version">' + apiVersionOptions() + '</select>'
            + '<div class="fa-tip-inline">默认版本控制器写入 api/controller 顶层（访问 /api/v1/...），v2+ 写入 api/controller/{版本} 子目录（访问 /api/v2/...），权限节点按版本独立授权</div>'
            + '</div></div>';

        html += '<div class="layui-form-item" id="fa-tree-pid-item" style="display:none"><label class="layui-form-label">上级字段</label><div class="layui-input-block">'
            + '<select name="tree_pid" id="fa-tree-pid"></select>'
            + '<div class="fa-tip-inline">树状数据（如分类/部门）：列表树形展示、表单上级下拉、删除前校验子级</div>'
            + '</div></div>';

        html += '</form>';

        html += '<div class="fa-field-panel">'
            + '<div class="fa-field-head"><span class="fa-field-title">字段配置</span>'
            + '<span class="fa-field-status" id="fa-field-status">正在读取字段…</span></div>'
            + '<div class="fa-field-actions">'
            + '<label class="fa-field-checkall"><input type="checkbox" id="fa-field-check-all"> 全选</label>'
            + '<select class="fa-field-batch" id="fa-field-batch-component"><option value="">批量设置控件…</option>'
            + componentOptions('')
            + '<option value="__ignore">忽略字段（表单/列表都不显示）</option></select>'
            + '<button type="button" class="layui-btn layui-btn-xs layui-btn-normal" id="fa-field-apply-all">应用到全部</button>'
            + '<button type="button" class="layui-btn layui-btn-xs" id="fa-field-apply-selected">应用到选中</button>'
            + '<button type="button" class="layui-btn layui-btn-xs layui-btn-primary" id="fa-field-ignore-selected">忽略选中</button>'
            + '<span class="fa-field-tip">表单与列表均取消勾选即忽略该字段；行顺序即表单与列表顺序</span>'
            + '</div>'
            + '<div class="fa-field-scroll"><table class="fa-field-table">'
            + '<thead><tr>'
            + '<th style="width:36px"></th>'
            + '<th style="width:170px">字段 / 类型</th>'
            + '<th style="width:150px">标题</th>'
            + '<th style="width:132px">控件</th>'
            + '<th style="width:240px">选项 / 字典</th>'
            + '<th style="width:52px">表单</th>'
            + '<th style="width:52px">列表</th>'
            + '<th style="width:92px">搜索</th>'
            + '<th style="width:52px">必填</th>'
            + '<th style="width:52px">唯一</th>'
            + '<th style="width:84px">排序</th>'
            + '</tr></thead>'
            + '<tbody id="fa-field-rows"><tr><td colspan="11" class="fa-field-loading">正在读取字段…</td></tr></tbody>'
            + '</table></div>'
            + '</div>';

        html += '</div>';

        var index = FA.layui.layer.open({
            type: 1,
            title: '生成 CRUD：' + row.short,
            content: html,
            area: ['92%', '90%'],
            shadeClose: false,
            btn: ['开始生成', '取消'],
            success: function (layero) {
                FA.layui.form.render(null, 'fa-build-form');
                bindFieldEvents();
                loadFieldRows(row, row.controller);
                // 树状开关：展开上级字段下拉
                FA.layui.form.on('checkbox(fa-tree-switch)', function (data) {
                    $(layero).find('#fa-tree-pid-item').toggle(data.elem.checked);
                });
                // API 开关：展开版本下拉
                FA.layui.form.on('checkbox(fa-api-switch)', function (data) {
                    $(layero).find('#fa-api-version-item').toggle(data.elem.checked);
                });
                // 控制器或目标应用变化时重新读取已保存的字段配置
                $(layero).find('#fa-build-form input[name="controller"], #fa-build-form select[name="app"]').on('change', function () {
                    var controller = String($('#fa-build-form input[name="controller"]').val() || '').trim();
                    loadFieldRows(row, controller);
                });
            },
            yes: function (layerIndex) {
                var fields = collectFieldRows();
                if (fields.length === 0) {
                    FA.modal.msg('字段配置尚未加载完成，请稍候再试', {icon: 2});
                    return;
                }
                var error = validateFieldRows(fields);
                if (error) {
                    FA.modal.msg(error, {icon: 2});
                    return;
                }
                var data = FA.form.values('#fa-build-form');
                data.tree = (data.tree === '1' || data.tree === 1) ? '1' : '0';
                data.tree_pid = data.tree === '1' ? String($('#fa-tree-pid').val() || '') : '';
                if (data.tree === '1' && !data.tree_pid) {
                    FA.modal.msg('请选择树状数据的上级 ID 字段', {icon: 2});
                    return;
                }
                data.api = (data.api === '1' || data.api === 1) ? '1' : '0';
                if (data.api === '0') {
                    data.api_version = '';
                }
                data.table = row.table;
                data.fields = JSON.stringify(fields);
                FA.request.post(base + '/generate', data, function (resData, res) {
                    FA.layui.layer.close(layerIndex);
                    showResult(res.msg || '生成完成', resData.output || '');
                    loadTables();
                }, {loadingText: '正在生成，请稍候…'});
            }
        });
        return index;
    }

    /**
     * 生成结果展示
     * @param {string} msg
     * @param {string} output 命令输出
     * @returns {void}
     */
    function showResult(msg, output) {
        var html = '<div style="padding:16px 20px">'
            + '<div class="layui-word-aux" style="margin-bottom:10px">' + FA.util.escape(msg) + '</div>'
            + '<pre class="fa-build-output">' + FA.util.escape(output) + '</pre>'
            + '<div class="fa-tip-inline" style="margin-top:12px">下一步：到「菜单管理」新增菜单绑定节点 admin/{控制器}/index，再到「角色管理」授权即可访问</div>'
            + '</div>';
        FA.layui.layer.open({
            type: 1,
            title: '生成结果',
            content: html,
            area: ['760px', 'auto'],
            maxHeight: 620,
            shadeClose: true
        });
    }

    /* ---------------------------- 入口 ---------------------------- */

    FA.layui.table.on('tool(appTable)', function (obj) {
        if (obj.event === 'app-delete') {
            openAppDelete(obj.data);
        }
    });

    FA.layui.table.on('tool(table)', function (obj) {
        if (obj.event === 'build') {
            openGenerate(obj.data);
        }
    });

    FA.$('#fa-app-generate').on('click', openAppGenerate);

    FA.$('#fa-app-refresh').on('click', function () {
        loadApps(function () {
            FA.modal.msg('应用列表已刷新', {icon: 1});
        });
    });

    FA.$('#fa-build-refresh').on('click', function () {
        loadTables(function () {
            FA.modal.msg('表清单已刷新', {icon: 1});
        });
    });

    loadApps();
    loadTables();

    return {base: base, reload: loadTables, reloadApps: loadApps};
});