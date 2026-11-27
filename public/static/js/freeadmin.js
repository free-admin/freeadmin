/*
 +----------------------------------------------------------------------
 | FreeAdmin 前端核心（模块名 FA，物理文件 /static/js/freeadmin.js）
 | 无外部依赖，仅依赖全局 layui（由 view 模板以普通 script 先行加载）
 | 提供：FA.config / FA.url / FA.auth / FA.util / FA.boot / FA.start
 | 其余 FA.xxx 能力由 fa.*.js 模块挂载到本对象上
 +----------------------------------------------------------------------
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
define([], function () {
    'use strict';

    var FA = {
        version: '1.0.0',
        layui: null,
        $: null,
        window: window
    };

    /* ============================ 配置 ============================ */

    FA.config = {
        app: 'admin',          // 当前应用名
        action: 'index',       // 当前控制器动作
        script: '',            // 页面脚本模块名 app/controller
        controller: '',        // 当前控制器（小写）
        csrf: '',              // 表单令牌
        nodes: [],             // 权限节点集合，超管为 ['*']
        isSuper: 0,
        siteName: 'FreeAdmin',
        jsBase: '/static/js',
        layout: null           // 布局对象（仅框架页存在）
    };

    /**
     * 读取页面注入的全局配置
     * @returns {object}
     */
    FA.readConfig = function () {
        var page = window.FA_CONFIG || null;
        var lay  = window.FA_LAYOUT || null;
        var cfg  = FA.config;

        if (page) {
            cfg.app       = page.app_name || 'admin';
            cfg.action    = page.page_action || 'index';
            cfg.script    = page.page_script || '';
            cfg.jsBase    = page.js_base || '/static/js';
            cfg.csrf      = page.csrf_token || '';
            cfg.nodes     = page.auth_nodes || [];
            cfg.isSuper   = page.is_super ? 1 : 0;
            cfg.siteName  = page.site_name || 'FreeAdmin';
        }
        if (lay) {
            cfg.layout    = lay;
            cfg.app       = cfg.app || lay.app_name || 'admin';
            cfg.csrf      = cfg.csrf || lay.csrf_token || '';
            cfg.nodes     = (cfg.nodes && cfg.nodes.length) ? cfg.nodes : (lay.auth_nodes || []);
            cfg.siteName  = lay.site_name || cfg.siteName;
            if (lay.admin && lay.admin.is_super) {
                cfg.isSuper = 1;
            }
        }
        if (!cfg.csrf) {
            var meta = document.querySelector('meta[name="fa-csrf-token"]');
            if (meta) {
                cfg.csrf = meta.getAttribute('content') || '';
            }
        }
        // 演示模式标记（.env [APP] DEMO_MODE）：页面外壳与布局对象二选一注入
        cfg.demo = (page && parseInt(page.demo_mode, 10) === 1)
            || (lay && parseInt(lay.demo, 10) === 1) ? 1 : 0;
        cfg.controller = cfg.script ? cfg.script.split('/').pop() : '';
        return cfg;
    };

    /* ============================ 地址 ============================ */

    /**
     * 归一化 URL：补前导斜杠，保留绝对地址与 javascript: 伪地址
     * @param {string} path
     * @returns {string}
     */
    FA.url = function (path) {
        path = String(path === null || path === undefined ? '' : path);
        if (path === '' || path.indexOf('javascript:') === 0 || path === '#') {
            return path;
        }
        if (/^\/\//.test(path) || /^https?:\/\//i.test(path)) {
            return path;
        }
        return path.charAt(0) === '/' ? path : '/' + path;
    };

    /**
     * 拼接后台地址 /{app}/{controller}/{action}
     * @param {string} app
     * @param {string} controller
     * @param {string} action
     * @returns {string}
     */
    FA.api = function (app, controller, action) {
        var cfg = FA.config;
        return '/' + [app || cfg.app, controller || cfg.controller, action || 'index'].join('/');
    };

    /**
     * 当前控制器基址，如 /admin/admin
     * @param {string} [controller]
     * @returns {string}
     */
    FA.base = function (controller) {
        return '/' + FA.config.app + '/' + (controller || FA.config.controller);
    };

    /**
     * 追加查询参数（自动处理已有 ?）
     * @param {string} url
     * @param {object|string} params
     * @returns {string}
     */
    FA.append = function (url, params) {
        var query = params;
        if (params && typeof params === 'object') {
            query = FA.util.param(params);
        }
        query = query || '';
        if (query === '') {
            return url;
        }
        return url + (url.indexOf('?') >= 0 ? '&' : '?') + query;
    };

    /* ============================ 权限 ============================ */

    FA.auth = {
        /**
         * 是否拥有节点权限（超管与 ['*'] 恒为真）
         * @param {string} sign 形如 admin/admin/add
         * @returns {boolean}
         */
        has: function (sign) {
            if (!sign) {
                return true;
            }
            var nodes = FA.config.nodes || [];
            if (FA.config.isSuper === 1 || nodes.indexOf('*') >= 0) {
                return true;
            }
            return nodes.indexOf(String(sign).toLowerCase()) >= 0;
        },

        /**
         * 全部节点（调试用）
         * @returns {Array}
         */
        all: function () {
            return (FA.config.nodes || []).slice(0);
        },

        /**
         * 按 data-auth 控制元素显隐
         * @param {string|Element|jQuery} [scope]
         * @returns {void}
         */
        apply: function (scope) {
            var $ = FA.$;
            if (!$) {
                return;
            }
            $(scope || document).find('[data-auth]').each(function () {
                var el = $(this);
                if (!FA.auth.has(el.attr('data-auth'))) {
                    el.addClass('fa-hide').attr('data-fa-hidden', '1');
                } else {
                    el.removeClass('fa-hide').removeAttr('data-fa-hidden');
                }
            });
        },

        /**
         * 无权限时统一提示
         * @param {string} sign
         * @returns {void}
         */
        deny: function (sign) {
            if (FA.modal && FA.modal.error) {
                FA.modal.error('无操作权限：' + sign);
            }
        },

        /**
         * 从服务端刷新节点集合（授权变更后可调用）
         * @param {Function} [callback]
         * @returns {void}
         */
        refresh: function (callback) {
            FA.request.get('/' + FA.config.app + '/index/nodes', {}, function (res) {
                var data = res.data || {};
                FA.config.nodes = data.nodes || [];
                FA.config.isSuper = (FA.config.nodes.indexOf('*') >= 0) ? 1 : FA.config.isSuper;
                FA.auth.apply();
                if (callback) {
                    callback(data);
                }
            });
        }
    };

    /* ============================ 工具 ============================ */

    FA.util = {
        /**
         * 浅合并（支持多个对象，后者覆盖前者），不修改入参
         * 注意：必须支持任意数量的参数——表格查询条件由基础条件、搜索条件、排序条件多段合并而成
         * @returns {object}
         */
        extend: function () {
            var out = {};
            var source;
            var key;
            for (var i = 0; i < arguments.length; i++) {
                source = arguments[i];
                if (!source) {
                    continue;
                }
                for (key in source) {
                    if (!Object.prototype.hasOwnProperty.call(source, key)) {
                        continue;
                    }
                    // 首个来源保留全部键，后续来源跳过 undefined，避免覆盖已有条件
                    if (i > 0 && source[key] === undefined) {
                        continue;
                    }
                    out[key] = source[key];
                }
            }
            return out;
        },

        /**
         * HTML 转义（所有拼接入 DOM 的服务端数据必须经过）
         * @param {string} text
         * @returns {string}
         */
        escape: function (text) {
            if (text === null || text === undefined) {
                return '';
            }
            return String(text)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        },

        /**
         * 对象转查询串
         * @param {object} data
         * @returns {string}
         */
        param: function (data) {
            var list = [];
            var push = function (key, value) {
                list.push(encodeURIComponent(key) + '=' + encodeURIComponent(value === null || value === undefined ? '' : value));
            };
            for (var key in data) {
                if (!Object.prototype.hasOwnProperty.call(data, key)) {
                    continue;
                }
                var value = data[key];
                if (Object.prototype.toString.call(value) === '[object Array]') {
                    for (var i = 0; i < value.length; i++) {
                        push(key + '[]', value[i]);
                    }
                } else {
                    push(key, value);
                }
            }
            return list.join('&');
        },

        /**
         * 时间戳/日期字符串 → YYYY-MM-DD HH:mm:ss
         * @param {number|string} value
         * @returns {string}
         */
        datetime: function (value) {
            if (!value || value === '0' || value === 0) {
                return '-';
            }
            var ts = value;
            if (typeof value === 'number' || /^\d+$/.test(String(value))) {
                ts = parseInt(value, 10);
                if (ts < 1e12) {
                    ts = ts * 1000;
                }
            } else {
                ts = Date.parse(String(value).replace(/-/g, '/'));
            }
            if (!ts || isNaN(ts)) {
                return String(value);
            }
            var d = new Date(ts);
            var fix = function (n) {
                return n < 10 ? '0' + n : '' + n;
            };
            return d.getFullYear() + '-' + fix(d.getMonth() + 1) + '-' + fix(d.getDate())
                + ' ' + fix(d.getHours()) + ':' + fix(d.getMinutes()) + ':' + fix(d.getSeconds());
        },

        /**
         * 字节数转可读文本
         * @param {number} size
         * @returns {string}
         */
        bytes: function (size) {
            size = parseInt(size, 10) || 0;
            if (size < 1024) {
                return size + ' B';
            }
            if (size < 1048576) {
                return (size / 1024).toFixed(1) + ' KB';
            }
            if (size < 1073741824) {
                return (size / 1048576).toFixed(2) + ' MB';
            }
            return (size / 1073741824).toFixed(2) + ' GB';
        },

        /**
         * 取 URL 中的查询参数
         * @param {string} name
         * @param {string} [search]
         * @returns {string}
         */
        query: function (name, search) {
            var src = search === undefined ? window.location.search : search;
            var idx = src.indexOf('?');
            if (idx >= 0) {
                src = src.substring(idx + 1);
            }
            var parts = src ? src.split('&') : [];
            for (var i = 0; i < parts.length; i++) {
                var kv = parts[i].split('=');
                if (decodeURIComponent(kv[0]) === name) {
                    return decodeURIComponent((kv[1] || '').replace(/\+/g, '%20'));
                }
            }
            return '';
        },

        /**
         * 简易防抖
         * @param {Function} fn
         * @param {number} wait
         * @returns {Function}
         */
        debounce: function (fn, wait) {
            var timer = null;
            return function () {
                var args = arguments, ctx = this;
                window.clearTimeout(timer);
                timer = window.setTimeout(function () {
                    fn.apply(ctx, args);
                }, wait || 200);
            };
        },

        /**
         * 数组按字段分组
         * @param {Array} list
         * @param {string} field
         * @returns {object}
         */
        groupBy: function (list, field) {
            var out = {};
            (list || []).forEach(function (row) {
                var key = row[field] || '_';
                if (!out[key]) {
                    out[key] = [];
                }
                out[key].push(row);
            });
            return out;
        }
    };

    /* ============================ 窗口关系 ============================ */

    /**
     * 是否运行在 iframe 中
     * @returns {boolean}
     */
    FA.isFrame = function () {
        try {
            return window.top !== window.self;
        } catch (e) {
            return false;
        }
    };

    /**
     * 顶层窗口的 FA（框架页优先接管弹窗与标签页），不可用时返回自身
     * @returns {object}
     */
    FA.topFA = function () {
        try {
            if (FA.isFrame() && window.top && window.top.FA && window.top.FA.modal) {
                return window.top.FA;
            }
        } catch (e) { /* 跨域时忽略 */ }
        return FA;
    };

    /* ============================ 生命周期 ============================ */

    /**
     * 注入 layui 上下文并绑定全局委托事件
     * @param {object} layuiObj
     * @returns {void}
     */
    FA.boot = function (layuiObj) {
        FA.layui = layuiObj || window.layui;
        FA.$ = FA.layui && FA.layui.jquery ? FA.layui.jquery : (window.jQuery || null);
        FA.window = window;
        FA.readConfig();
        window.FA = FA;
        FA.delegate();
    };

    /**
     * 全局事件委托：只绑定一次，动态内容自动生效
     * @returns {void}
     */
    FA.delegate = function () {
        var $ = FA.$;
        if (!$ || FA._delegated) {
            return;
        }
        FA._delegated = true;

        // data-fa-open：在新标签页/弹层中打开页面
        $(document).on('click', '[data-fa-open]', function (event) {
            event.preventDefault();
            var el = $(this);
            FA.open(el.attr('data-fa-open'), el.attr('data-fa-title') || $.trim(el.text()));
        });

        // data-fa-href：直接跳转当前窗口
        $(document).on('click', '[data-fa-href]', function (event) {
            event.preventDefault();
            window.location.href = FA.url($(this).attr('data-fa-href'));
        });

        // data-fa-close：关闭当前弹层 / 返回上一页
        $(document).on('click', '[data-fa-close]', function (event) {
            event.preventDefault();
            if (FA.modal) {
                FA.modal.close();
            }
        });

        // data-fa-back：父表刷新并关闭
        $(document).on('click', '[data-fa-back]', function (event) {
            event.preventDefault();
            if (FA.modal) {
                FA.modal.close(true);
            }
        });

        // data-confirm：通用二次确认
        $(document).on('click', '[data-confirm]', function (event) {
            var tip = $(this).attr('data-confirm');
            if (tip && !window.confirm(tip)) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        });
    };

    /**
     * 打开一个后台页面：框架页走标签页，独立页交给顶层窗口或弹层
     * @param {string} url
     * @param {string} [title]
     * @returns {void}
     */
    FA.open = function (url, title) {
        url = FA.url(url);
        if (url === '') {
            return;
        }
        var topFA = FA.topFA();
        if (topFA !== FA) {
            // 处于 iframe 内，交给顶层框架页处理（标签页优先）
            if (topFA.layout && topFA.layout.isOpen) {
                topFA.layout.openUrl(url, title);
            } else {
                topFA.modal.iframe(url, title);
            }
            return;
        }
        if (FA.layout && FA.layout.isOpen && FA.layout.isOpen()) {
            FA.layout.openUrl(url, title);
            return;
        }
        FA.modal.iframe(url, title);
    };

    /**
     * 全部模块就绪后的启动逻辑
     * @param {string} mode layout=后台框架页，page=独立页面
     * @returns {void}
     */
    FA.start = function (mode) {
        var $ = FA.$;
        if (!$) {
            return;
        }
        // 表单组件（select/checkbox/radio）首次渲染
        if (FA.layui.form) {
            FA.layui.form.render();
        }
        // 日期控件
        FA.initLaydate();
        // 字典下拉/文案（[data-dict]）
        if (FA.dict && FA.dict.init) {
            FA.dict.init();
        }
        // 上传控件与素材选择按钮（[data-upload] / [data-fa-choose]）
        if (FA.upload && FA.upload.init) {
            FA.upload.init();
        }
        // Markdown 编辑器（textarea[data-fa-markdown] / textarea[data-markdown]）
        if (FA.markdown && FA.markdown.init) {
            FA.markdown.init();
        }
        // 按钮权限显隐
        FA.auth.apply();

        if (mode === 'layout' && FA.layout) {
            FA.layout.init();
        }
        FA._started = true;
    };

    /**
     * 初始化所有 [data-laydate] 输入框
     * @param {string|Element} [scope]
     * @returns {void}
     */
    FA.initLaydate = function (scope) {
        var $ = FA.$, laydate = FA.layui && FA.layui.laydate;
        if (!$ || !laydate) {
            return;
        }
        $(scope || document).find('[data-laydate]').each(function () {
            var el = $(this);
            if (el.attr('data-laydate-inited') === '1') {
                return;
            }
            el.attr('data-laydate-inited', '1');
            var type = el.attr('data-laydate') || 'date';
            laydate.render({
                elem: this,
                type: type === 'datetime' ? 'datetime' : (type === 'month' ? 'month' : 'date'),
                range: el.attr('data-laydate-range') === '1',
                trigger: 'click'
            });
        });
    };

    /**
     * 模块加载失败的兜底提示（不抛异常，避免阻塞已就绪的功能）
     * @param {Error} err
     * @returns {void}
     */
    FA.fail = function (err) {
        var name = '';
        if (err && err.requireModules && err.requireModules.length) {
            name = err.requireModules.join(', ');
        }
        if (window.console && console.error) {
            console.error('[FreeAdmin] 模块加载失败：' + name, err);
        }
        if (FA.layui && FA.layui.layer) {
            FA.layui.layer.msg('页面脚本加载失败：' + (name || 'unknown'), {icon: 2, time: 3000});
        }
    };

    return FA;
});
