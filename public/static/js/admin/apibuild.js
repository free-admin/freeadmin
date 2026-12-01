/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 +----------------------------------------------------------------------
 | 接口管理页面脚本（按版本生成 API 接口）
 | 后端契约：
 |   GET  /admin/api_build/endpoints  接口清单（业务表 + 已生成版本 + 版本清单）
 |   GET  /admin/api_build/fields     字段配置（含已保存的字段/联查配置）
 |   GET  /admin/api_build/joinTable  联查表字段（多表联查配置）
 |   POST /admin/api_build/generate   执行 freeadmin:build --api-only=1
 | 字段配置与多表联查面板由 admin/gen-shared 提供（与代码生成共用）
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.form', 'fa.modal', 'fa.request', 'admin/gen-shared'], function (FA, Form, Modal, Request, Gen) {
    'use strict';

    var base = '/' + FA.config.app + '/api_build';
    var rows = [];
    var apps = [];
    var apiVersions = [];
    var defaultVersion = '';
    var rendered = false;

    /* ============================ 清单 ============================ */

    /**
     * 已登记版本信息条
     * @returns {string}
     */
    function versionsHtml() {
        if (!apiVersions.length) {
            return '<span class="fa-api-versions-label">已登记版本</span><span class="layui-word-aux">暂无，请先在 config/freeadmin.php 的 api.versions 登记</span>';
        }
        var html = '<span class="fa-api-versions-label">已登记版本</span>';
        apiVersions.forEach(function (item) {
            html += '<span class="fa-api-version-chip' + (item.version === defaultVersion ? ' is-default' : '') + '">'
                + FA.util.escape(item.version) + ' <em>' + FA.util.escape(item.prefix) + '</em>'
                + (item.version === defaultVersion ? ' · 默认' : '') + '</span>';
        });
        return html;
    }

    /**
     * 已生成接口版本标签
     * @param {object} row
     * @returns {string}
     */
    function versionBadges(row) {
        var list = row.api_versions || [];
        if (!list.length) {
            return '<span class="layui-word-aux">未生成</span>';
        }
        return list.map(function (item) {
            return '<span class="layui-badge layui-bg-blue" style="margin-right:4px" title="'
                + FA.util.escape(item.url || item.prefix) + '">' + FA.util.escape(item.version) + '</span>';
        }).join('');
    }

    /**
     * 生效控制器名：优先使用上次生成时保存的自定义控制器名
     * @param {object} row
     * @returns {string}
     */
    function defaultController(row) {
        var saved = row.saved_controllers || [];
        return saved.length ? saved[0] : row.controller;
    }

    /**
     * 渲染接口清单表格（本地数据，一次性加载）
     * @returns {void}
     */
    function renderTable() {
        if (rendered) {
            FA.layui.table.reload('apiTable', {data: rows, page: {curr: 1}});
            return;
        }
        FA.layui.table.render({
            elem: '#apiTable',
            id: 'apiTable',
            data: rows,
            page: {groups: 5, layout: ['count', 'prev', 'page', 'next', 'limit', 'skip'], limits: [10, 20, 50, 100]},
            limit: 20,
            size: 'sm',
            even: true,
            text: {none: '没有可生成接口的数据表'},
            cols: [[
                {field: 'short', title: '数据表', width: 180, templet: function (row) {
                    return '<span style="font-weight:600;color:#2c3444">' + FA.util.escape(row.short) + '</span>';
                }},
                {field: 'comment', title: '说明', minWidth: 200, templet: function (row) {
                    return row.comment ? FA.util.escape(row.comment) : '<span class="layui-word-aux">-</span>';
                }},
                {field: 'controller', title: '接口控制器', width: 190, templet: function (row) {
                    return FA.util.escape(defaultController(row))
                        + (Number(row.generated) === 1 ? ' <span class="layui-badge layui-bg-gray">CRUD</span>' : '');
                }},
                {field: 'api_versions', title: '已生成接口版本', minWidth: 220, templet: function (row) {
                    return versionBadges(row);
                }},
                {title: '操作', width: 210, align: 'center', templet: function (row) {
                    var html = '<a class="layui-btn layui-btn-xs" lay-event="apigen"><i class="layui-icon layui-icon-transfer"></i> 生成接口</a>';
                    if (Number(row.api_generated) === 1) {
                        html += ' <a class="layui-btn layui-btn-xs layui-btn-danger" lay-event="apidelete"><i class="layui-icon layui-icon-delete"></i> 删除</a>';
                    }
                    return html;
                }}
            ]]
        });
        rendered = true;
    }

    /**
     * 拉取接口清单并刷新
     * @param {Function} [done] 回调
     * @returns {void}
     */
    function load(done) {
        FA.request.get(base + '/endpoints', {}, function (data) {
            rows = data.list || [];
            apps = data.apps || [];
            apiVersions = data.api_versions || [];
            defaultVersion = data.default_version || '';
            FA.$('#fa-api-versions').html(versionsHtml());
            renderTable();
            if (done) {
                done();
            }
        });
    }

    /* ============================ 生成弹窗 ============================ */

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
     * 弹窗初始化步骤保护：单步异常不影响其它步骤，也不影响弹窗关闭
     * @param {Function} fn 初始化步骤
     * @returns {void}
     */
    function safeInit(fn) {
        try {
            fn();
        } catch (e) {
            if (window.console && window.console.error) {
                window.console.error('[apibuild] 弹窗初始化失败', e);
            }
            var $status = FA.$('#fa-field-status');
            if ($status.length && $status.text().indexOf('正在读取') >= 0) {
                $status.text('初始化异常：' + ((e && e.message) ? e.message : e));
            }
        }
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
     * 读取字段与联查配置
     * @param {object} row 表信息
     * @param {string} controller 控制器名
     * @returns {void}
     */
    function loadFields(row, controller) {
        var app = FA.$('#fa-api-form select[name="app"]').val() || 'admin';
        Gen.loadFields({url: base + '/fields', table: row.table, app: app, controller: controller || ''}, function (data) {
            Gen.joins.setMainFields(data.fields || []);
            Gen.joins.render(data.joins || {});
        });
    }

    /**
     * 生成接口弹窗（基础参数 + 字段配置 + 多表联查）
     * @param {object} row 表信息
     * @returns {void}
     */
    function openGenerate(row) {
        var $ = FA.$;
        var controller = defaultController(row);
        var defaultTitle = row.comment || controller;
        var html = '<div class="fa-build-dialog">';

        html += '<form class="layui-form fa-build-form-wrap" id="fa-api-form" lay-filter="fa-api-form" onsubmit="return false;">';

        html += '<div class="layui-form-item"><label class="layui-form-label">数据表</label><div class="layui-input-block">'
            + '<input type="text" class="layui-input layui-disabled" value="' + FA.util.escape(row.table) + '" disabled></div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">模型应用</label><div class="layui-input-block"><select name="app">';
        (apps.length ? apps : [{name: 'admin', title: '后台管理（admin）'}]).forEach(function (app) {
            html += '<option value="' + FA.util.escape(app.name) + '">' + FA.util.escape(app.title) + '</option>';
        });
        html += '</select></div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">控制器名</label><div class="layui-input-block">'
            + '<input type="text" name="controller" class="layui-input" value="' + FA.util.escape(controller) + '" placeholder="大驼峰，如 Goods">'
            + '</div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">接口版本</label><div class="layui-input-block">'
            + '<select name="api_version" id="fa-api-version">' + apiVersionOptions() + '</select>'
            + '<div class="fa-tip-inline">默认版本写入 api/controller 顶层；v2+ 写入 api/controller/{版本}，按版本独立授权</div>'
            + '</div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">接口动作</label><div class="layui-input-block">'
            + switchHtml('api_list', '列表', true)
            + switchHtml('api_detail', '详情', true)
            + switchHtml('api_save', '新增', true)
            + switchHtml('api_update', '修改', true)
            + switchHtml('api_remove', '删除', true)
            + '<span class="fa-tip-inline" style="margin-left:8px">至少勾选一项，按勾选生成对应接口</span>'
            + '</div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">模块名称</label><div class="layui-input-block">'
            + '<input type="text" name="title" class="layui-input" value="' + FA.util.escape(defaultTitle) + '" placeholder="权限节点模块名，如 商品"></div></div>';

        html += '<div class="layui-form-item"><label class="layui-form-label">模块分组</label><div class="layui-input-block">'
            + '<input type="text" name="module" class="layui-input" value="接口服务" placeholder="权限节点 module，如 接口服务"></div></div>';

        html += '<div class="layui-form-item fa-build-options"><label class="layui-form-label">生成选项</label><div class="layui-input-block">'
            + switchHtml('force', '覆盖已有接口文件', false)
            + '<span class="fa-tip-inline" style="margin-left:8px">不勾选时：已存在的接口文件跳过，已有模型与验证器不覆盖</span>'
            + '</div></div>';

        html += '</form>';

        // 联查开关工具条（始终可见）；启用后主区域左右分栏，联查配置在左侧独立滚动
        html += '<div class="fa-join-head">'
            + '<label class="fa-join-switch"><input type="checkbox" id="fa-join-enabled"> 启用多表联查</label>'
            + '<span class="fa-field-tip">联查字段只读输出，可参与接口返回、搜索与排序；最多 5 张联查表</span>'
            + '</div>';

        html += '<div class="fa-build-body">';

        html += '<div class="fa-join-panel-wrap">'
            + '<div class="fa-join-panel" id="fa-join-panel">'
            + '<div class="fa-join-rows" id="fa-join-rows"></div>'
            + '<button type="button" class="layui-btn layui-btn-xs layui-btn-normal" id="fa-join-add">+ 添加联查表</button>'
            + '</div></div>';

        html += '<div class="fa-field-panel">'
            + '<div class="fa-field-head"><span class="fa-field-title">字段配置（入参与返回）</span>'
            + '<span class="fa-field-status" id="fa-field-status">正在读取字段…</span></div>'
            + '<div class="fa-field-actions">'
            + '<label class="fa-field-checkall"><input type="checkbox" id="fa-field-check-all"> 全选</label>'
            + '<select class="fa-field-batch" id="fa-field-batch-component"><option value="">批量设置控件…</option>'
            + Gen.componentOptions('')
            + '<option value="__ignore">忽略字段（表单/列表都不显示）</option></select>'
            + '<button type="button" class="layui-btn layui-btn-xs layui-btn-normal" id="fa-field-apply-all">应用到全部</button>'
            + '<button type="button" class="layui-btn layui-btn-xs" id="fa-field-apply-selected">应用到选中</button>'
            + '<button type="button" class="layui-btn layui-btn-xs layui-btn-primary" id="fa-field-ignore-selected">忽略选中</button>'
            + '<span class="fa-field-tip">忽略的字段不生成入参校验，也不出现在接口返回中</span>'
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

        // 结束左右分栏主体
        html += '</div>';

        html += '</div>';

        FA.layui.layer.open({
            type: 1,
            title: '生成接口：' + row.short,
            content: html,
            area: ['92%', '90%'],
            shadeClose: false,
            btn: ['开始生成', '取消'],
            success: function (layero) {
                // layer 在 success 返回后才绑定底部按钮与右上关闭事件，
                // 初始化统一延后并逐步捕获异常：任一步骤失败也不会导致弹窗无法关闭
                window.setTimeout(function () {
                    safeInit(function () {
                        FA.layui.form.render(null, 'fa-api-form');
                    });
                    safeInit(Gen.bindFieldEvents);
                    safeInit(function () {
                        Gen.joins.init({url: base + '/joinTable', tables: rows, mainTable: row.table, mainFields: []});
                    });
                    safeInit(Gen.joins.bind);
                    safeInit(function () {
                        Gen.joins.toggle(false);
                    });
                    safeInit(function () {
                        $(layero).find('#fa-join-enabled').on('change', function () {
                            Gen.joins.toggle(this.checked);
                        });
                    });
                    safeInit(function () {
                        loadFields(row, controller);
                    });
                    // 控制器或模型应用变化时重新读取已保存的字段与联查配置
                    safeInit(function () {
                        $(layero).find('#fa-api-form input[name="controller"], #fa-api-form select[name="app"]').on('change', function () {
                            var ctrl = String($('#fa-api-form input[name="controller"]').val() || '').trim();
                            loadFields(row, ctrl);
                        });
                    });
                }, 0);
            },
            yes: function (layerIndex) {
                var fields = Gen.collectFieldRows();
                if (fields.length === 0) {
                    FA.modal.msg('字段配置尚未加载完成，请稍候再试', {icon: 2});
                    return;
                }
                var error = Gen.validateFieldRows(fields);
                if (error) {
                    FA.modal.msg(error, {icon: 2});
                    return;
                }
                var joinError = Gen.joins.validate();
                if (joinError) {
                    FA.modal.msg(joinError, {icon: 2});
                    return;
                }
                var data = FA.form.values('#fa-api-form');
                data.force = (data.force === '1' || data.force === 1) ? '1' : '0';
                data.api_version = String($('#fa-api-form select[name="api_version"]').val() || '');
                // 接口动作：列表/详情/新增/修改/删除勾选集（至少勾选一项）
                var actions = [];
                [['api_list', 'list'], ['api_detail', 'detail'], ['api_save', 'save'], ['api_update', 'update'], ['api_remove', 'remove']].forEach(function (item) {
                    var value = data[item[0]];
                    if (value === '1' || value === 1) {
                        actions.push(item[1]);
                    }
                });
                if (actions.length === 0) {
                    FA.modal.msg('请至少勾选一项接口动作', {icon: 2});
                    return;
                }
                data.api_actions = actions.join(',');
                data.table = row.table;
                data.fields = JSON.stringify(fields);
                data.joins = JSON.stringify(Gen.joins.collect());
                FA.request.post(base + '/generate', data, function (resData, res) {
                    FA.layui.layer.close(layerIndex);
                    showResult(res.msg || '接口生成完成', resData);
                    load();
                }, {loadingText: '正在生成接口，请稍候…'});
            }
        });
    }

    /**
     * 删除已生成接口（二次确认）：删除该表全部版本的 API 控制器与验证器
     * @param {object} row 表信息
     * @returns {void}
     */
    function openDelete(row) {
        var controller = defaultController(row);
        var versions = (row.api_versions || []).map(function (item) {
            return item.version;
        }).join('、');
        FA.layui.layer.confirm(
            '确定删除数据表 <b>' + FA.util.escape(row.short) + '</b> 已生成的接口吗？<br>'
            + '<span class="layui-word-aux">将删除接口控制器 ' + FA.util.escape(controller)
            + ' 在全部版本（' + FA.util.escape(versions) + '）的 API 控制器与验证器，不影响后台 CRUD 代码，不可恢复</span>',
            {title: '删除接口', btn: ['确认删除', '取消'], icon: 3},
            function (index) {
                FA.layui.layer.close(index);
                FA.request.post(base + '/delete', {app: 'admin', table: row.table, controller: controller}, function () {
                    FA.modal.msg('已删除接口文件', {icon: 1});
                    load();
                }, {loadingText: '正在删除…'});
            }
        );
    }

    /**
     * 生成结果展示（输出 + 访问地址 + 权限节点）
     * @param {string} msg
     * @param {object} data 生成接口返回
     * @returns {void}
     */
    function showResult(msg, data) {
        var lines = [];
        var actionLabels = {list: '列表', detail: '详情', save: '新增', update: '修改', remove: '删除'};
        var actions = (data.api_actions || []).map(function (action) {
            return actionLabels[action] || action;
        });
        lines.push('接口版本：' + FA.util.escape(data.api_version || '') + '（前缀 ' + FA.util.escape(data.prefix || '') + '）');
        lines.push('接口动作：' + FA.util.escape(actions.join('、')));
        lines.push('接口地址：' + FA.util.escape(data.url || ''));
        lines.push('权限节点：' + FA.util.escape(data.sign || ''));
        lines.push('已存在的模型不会被覆盖；需要重新生成接口文件时勾选「覆盖已有接口文件」');
        var html = '<div style="padding:16px 20px">'
            + '<div class="layui-word-aux" style="margin-bottom:10px">' + FA.util.escape(msg) + '</div>'
            + '<pre class="fa-build-output">' + FA.util.escape(data.output || '') + '</pre>'
            + '<div class="fa-tip-inline" style="margin-top:12px">' + lines.join('<br>') + '</div>'
            + '</div>';
        FA.layui.layer.open({
            type: 1,
            title: '接口生成结果',
            content: html,
            area: ['760px', 'auto'],
            maxHeight: 620,
            shadeClose: true
        });
    }

    /* ---------------------------- 入口 ---------------------------- */

    FA.layui.table.on('tool(apiTable)', function (obj) {
        if (obj.event === 'apigen') {
            openGenerate(obj.data);
        }
        if (obj.event === 'apidelete') {
            openDelete(obj.data);
        }
    });

    FA.$('#fa-api-refresh').on('click', function () {
        load(function () {
            FA.modal.msg('接口清单已刷新', {icon: 1});
        });
    });

    load();

    return {base: base, reload: load};
});
