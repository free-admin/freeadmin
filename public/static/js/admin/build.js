/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 代码生成页面脚本（应用管理 + 可视化 CRUD 生成器）
 | 后端契约：
 |   GET  /admin/build/apps         应用清单（内置应用 + 生成应用）
 |   POST /admin/build/appGenerate  生成应用（调用 freeadmin:app）
 |   POST /admin/build/appDelete    删除生成应用（不删除数据库表）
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
    var appRendered = false;
    var showSystem = false;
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
            cols: [[
                {field: 'name', title: '应用名', width: 130, templet: function (row) {
                    return '<span style="font-weight:600;color:#2c3444">' + FA.util.escape(row.name) + '</span>';
                }},
                {field: 'title', title: '应用名称', width: 150, templet: function (row) {
                    return FA.util.escape(row.title || row.name);
                }},
                {field: 'builtin', title: '类型', width: 110, align: 'center', templet: function (row) {
                    if (Number(row.builtin) === 1) {
                        return '<span class="layui-badge layui-bg-gray">系统内置</span>';
                    }
                    if (Number(row.generated) === 1) {
                        return '<span class="layui-badge layui-bg-blue">生成应用</span>';
                    }
                    return '<span class="layui-badge layui-bg-orange">手工应用</span>';
                }},
                {field: 'controllers', title: '控制器', width: 80, align: 'center'},
                {field: 'modules', title: 'CRUD 模块', width: 95, align: 'center'},
                {field: 'api_files', title: 'API 文件', width: 85, align: 'center'},
                {field: 'nodes', title: '权限节点', width: 85, align: 'center'},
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
     * 生成应用弹窗
     * @returns {number} layer index
     */
    function openAppGenerate() {
        var $ = FA.$;
        var html = '<form class="layui-form fa-modal-form" id="fa-app-form" lay-filter="fa-app-form" style="padding:20px 24px 4px" onsubmit="return false;">';

        html += '<div class="layui-form-item"><label class="layui-form-label">应用名</label><div class="layui-input-block">'
            + '<input type="text" name="name" class="layui-input" placeholder="小写字母开头，如 shop" autocomplete="off">'
            + '<div class="fa-tip-inline">对应目录 app/{应用名}，仅允许小写字母、数字与下划线</div></div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">应用名称</label><div class="layui-input-block">'
            + '<input type="text" name="title" class="layui-input" placeholder="如 商城" autocomplete="off"></div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">默认菜单</label><div class="layui-input-block">'
            + '<input type="checkbox" name="menu" value="1" lay-skin="primary" title="生成后自动创建左侧菜单" checked></div></div>';

        html += '<div class="layui-form-item"><div class="layui-input-block" style="margin-left:110px">'
            + '<span class="layui-word-aux">生成应用骨架、默认控制器、视图、布局与权限节点，不会修改数据库表</span>'
            + '</div></div>';

        html += '</form>';

        var index = FA.layui.layer.open({
            type: 1,
            title: '生成应用',
            content: html,
            area: ['620px', '420px'],
            shadeClose: false,
            btn: ['开始生成', '取消'],
            success: function (layero) {
                FA.layui.form.render(null, 'fa-app-form');
                $(layero).find('#fa-app-form input[name="name"]').trigger('focus');
            },
            yes: function (layerIndex) {
                var data = FA.form.values('#fa-app-form');
                data.menu = data.menu === '1' ? '1' : '0';
                if (!data.name) {
                    FA.modal.msg('请输入应用名', {icon: 2});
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
        var html = '<div style="padding:16px 20px">'
            + '<div class="layui-word-aux" style="margin-bottom:10px">' + FA.util.escape(msg) + '</div>'
            + '<pre class="fa-build-output">' + FA.util.escape(data.output || '') + '</pre>'
            + '<div class="fa-tip-inline" style="margin-top:12px">'
            + '访问地址：/' + FA.util.escape(name) + '/index/index；刷新后台页面即可在左侧菜单看到新应用；'
            + '删除该应用可在上方应用列表点击「删除」'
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
            + '将删除应用 <b>' + FA.util.escape(name) + '</b> 的代码、静态脚本、关联菜单与权限节点；'
            + '<b>数据库表与业务数据不会删除</b>。'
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

    /* ============================ 数据表 CRUD ============================ */

    /**
     * 过滤后的数据（默认隐藏系统表）
     * @returns {Array}
     */
    function visibleRows() {
        if (showSystem) {
            return allRows;
        }
        return allRows.filter(function (row) {
            return Number(row.system) !== 1;
        });
    }

    /**
     * 渲染表格（本地数据，一次性加载）
     * @returns {void}
     */
    function renderTable() {
        FA.layui.table.render({
            elem: '#table',
            id: 'buildTable' + (showSystem ? 'All' : 'Biz'),
            data: visibleRows(),
            page: {groups: 5, layout: ['count', 'prev', 'page', 'next', 'limit', 'skip'], limits: [10, 20, 50, 100]},
            limit: 20,
            size: 'sm',
            even: true,
            text: {none: '没有可生成的数据表'},
            cols: [[
                {field: 'short', title: '数据表', width: 200, templet: function (row) {
                    return '<span style="font-weight:600;color:#2c3444">' + FA.util.escape(row.short) + '</span>'
                        + (Number(row.system) === 1 ? ' <span class="layui-badge layui-bg-gray">系统</span>' : '');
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
     * @returns {string}
     */
    function switchHtml(name, title, checked) {
        return '<input type="checkbox" name="' + name + '" value="1" lay-skin="primary" title="' + title + '"'
            + (checked ? ' checked' : '') + '>';
    }

    /**
     * 生成 CRUD 弹窗
     * @param {object} row 表信息
     * @returns {void}
     */
    function openGenerate(row) {
        var $ = FA.$;
        var defaultTitle = row.comment || row.controller;
        var html = '<form class="layui-form fa-modal-form" id="fa-build-form" lay-filter="fa-build-form" style="padding:20px 24px 4px" onsubmit="return false;">';

        html += '<div class="layui-form-item"><label class="layui-form-label">数据表</label><div class="layui-input-block">'
            + '<input type="text" class="layui-input layui-disabled" value="' + FA.util.escape(row.table) + '" disabled></div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">目标应用</label><div class="layui-input-block"><select name="app">';
        (apps.length ? apps : [{name: 'admin', title: '后台管理（admin）'}]).forEach(function (app) {
            html += '<option value="' + FA.util.escape(app.name) + '">' + FA.util.escape(app.title) + '</option>';
        });
        html += '</select></div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">控制器名</label><div class="layui-input-block">'
            + '<input type="text" name="controller" class="layui-input" value="' + FA.util.escape(row.controller) + '" placeholder="大驼峰，如 Goods">'
            + '<div class="fa-tip-inline">生成后访问 /admin/{控制器}/index，默认按表名推导</div></div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">模块名称</label><div class="layui-input-block">'
            + '<input type="text" name="title" class="layui-input" value="' + FA.util.escape(defaultTitle) + '" placeholder="权限节点模块名，如 演示">'
            + '</div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">模块分组</label><div class="layui-input-block">'
            + '<input type="text" name="module" class="layui-input" value="' + FA.util.escape(row.short) + '" placeholder="权限节点 module，如 内容管理">'
            + '</div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">功能选项</label><div class="layui-input-block">'
            + switchHtml('page', '列表分页', true)
            + switchHtml('export', 'Excel 导出', true)
            + switchHtml('batch', '批量操作', true)
            + switchHtml('import', 'Excel 导入', false)
            + switchHtml('api', 'API 接口', false)
            + switchHtml('inline', '行内编辑', false)
            + switchHtml('tab', '表单 Tab 分组', false)
            + switchHtml('force', '覆盖已有文件', false)
            + '</div></div>';

        html += '</form>';

        var index = FA.layui.layer.open({
            type: 1,
            title: '生成 CRUD：' + row.short,
            content: html,
            area: ['660px', '620px'],
            shadeClose: false,
            btn: ['开始生成', '取消'],
            success: function (layero) {
                FA.layui.form.render(null, 'fa-build-form');
                $(layero).find('#fa-build-form input[name="controller"]').trigger('focus');
            },
            yes: function (layerIndex) {
                var data = FA.form.values('#fa-build-form');
                data.table = row.table;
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

    FA.$('#fa-build-toggle-system').on('click', function () {
        showSystem = !showSystem;
        FA.$(this).toggleClass('layui-btn-primary', !showSystem);
        renderTable();
    });

    loadApps();
    loadTables();

    return {base: base, reload: loadTables, reloadApps: loadApps};
});