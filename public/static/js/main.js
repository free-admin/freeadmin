/*
 +----------------------------------------------------------------------
 | FreeAdmin 前端入口（RequireJS data-main）
 | 加载顺序：/static/layui/layui.js（全局） → /static/requirejs/require.js → 本文件
 | 职责：
 |   1) 配置 RequireJS 模块路径（全部位于 /static/js 下，按应用目录区分页面脚本）
 |   2) 先取 Layui 内置模块（jquery/layer/form/table/treeTable/laydate/tree/upload），再装载 FA 工具集
 |   3) 后台框架页装载 FA.layout 并初始化；独立页面额外加载 window.FA_CONFIG.page_script
 | 约定：页面脚本名 = {app}/{controller}，物理路径 public/static/js/{app}/{controller}.js
 +----------------------------------------------------------------------
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
(function (window) {
    'use strict';

    var layui = window.layui;
    var PAGE  = window.FA_CONFIG || null;   // 独立页面外壳注入（view/public/page.html）
    var LAY   = window.FA_LAYOUT || null;   // 布局模板注入（view/layout/*.html）

    // 缺少 layui 或 requirejs 时直接退出，避免整页报错
    if (!layui || typeof window.requirejs !== 'function') {
        return;
    }

    var jsBase = (PAGE && PAGE.js_base) ? PAGE.js_base : '/static/js';
    // 页面脚本版本号（后端按文件修改时间生成），避免浏览器缓存旧脚本
    var assetVersion = (PAGE && PAGE.asset_version) ? String(PAGE.asset_version) : '';

    window.requirejs.config({
        baseUrl: jsBase,
        waitSeconds: 120,
        urlArgs: assetVersion ? ('v=' + assetVersion) : '',
        paths: {
            'FA':         'freeadmin',
            'fa.request': 'fa.request',
            'fa.modal':   'fa.modal',
            'fa.form':    'fa.form',
            'fa.table':   'fa.table',
            'fa.upload':  'fa.upload',
            'fa.dict':    'fa.dict',
            'fa.tree':    'fa.tree',
            'fa.region':  'fa.region',
            'fa.markdown': 'fa.markdown',
            'fa.layout':  'fa.layout'
        }
    });

    // FA 工具集：所有页面都会用到，统一先加载
    var faMods = [
        'fa.request', 'fa.modal', 'fa.form', 'fa.table',
        'fa.upload', 'fa.dict', 'fa.tree', 'fa.region', 'fa.markdown', 'fa.layout'
    ];

    // Layui 内置模块（dist/layui.js 为全量包，use 时不再发起网络请求）
    layui.use(['jquery', 'layer', 'form', 'table', 'treeTable', 'tree', 'upload', 'laydate', 'element', 'laypage'], function () {
        window.requirejs(['FA'], function (FA) {
            // 注入 layui 上下文，之后所有 FA 模块都可以使用 FA.$ / FA.layui
            FA.boot(layui);

            var deps = faMods.slice(0);
            var script = PAGE ? PAGE.page_script : '';
            if (script) {
                deps.push(script);
            }

            window.requirejs(deps, function () {
                FA.start(LAY ? 'layout' : 'page');
            }, function (err) {
                FA.fail(err);
            });
        });
    });
})(window);
