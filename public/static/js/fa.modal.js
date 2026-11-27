/*
 +----------------------------------------------------------------------
 | FA.modal —— 弹层与消息封装（基于 layui.layer）
 | 依赖：FA（需已 boot）
 | 约定：独立页面（iframe）内的弹窗一律委托顶层框架窗口打开，保证遮罩覆盖整个后台
 +----------------------------------------------------------------------
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
define(['FA'], function (FA) {
    'use strict';

    var modal = {};

    /**
     * 取 layer 实例（顶层窗口优先，保证遮罩覆盖整站）
     * @returns {object}
     */
    function layer() {
        var topFA = FA.topFA();
        if (topFA !== FA && topFA.layui && topFA.layui.layer) {
            return topFA.layui.layer;
        }
        return FA.layui.layer;
    }

    /**
     * 拥有弹层的 FA 实例（弹层 DOM 就在该实例所在窗口）
     * @returns {object}
     */
    function layerFA() {
        return FA.topFA() || FA;
    }

    modal.window = window;

    /* ============================ 轻提示 ============================ */

    /**
     * 普通提示
     * @param {string} text
     * @param {object} [options]
     * @returns {void}
     */
    modal.msg = function (text, options) {
        var opts = FA.util.extend({
            icon: 5,
            time: 2000,
            shade: 0.01
        }, options || {});
        layer().msg(FA.util.escape(text).replace(/&quot;/g, '"'), opts);
    };

    /**
     * 成功提示
     * @param {string} [text]
     * @param {Function} [callback] 关闭后回调
     * @returns {void}
     */
    modal.success = function (text, callback) {
        if (typeof text === 'function') {
            callback = text;
            text = '';
        }
        layer().msg(text || '操作成功', {
            icon: 1,
            time: 1600,
            shade: 0.01,
            end: function () {
                if (callback) {
                    callback();
                }
            }
        });
    };

    /**
     * 失败提示
     * @param {string} text
     * @returns {void}
     */
    modal.error = function (text) {
        layer().msg(text || '操作失败', {icon: 2, time: 2400, shade: 0.01});
    };

    /**
     * 加载中（返回关闭函数）
     * @param {string} [text]
     * @returns {Function}
     */
    modal.loading = function (text) {
        var index = layer().load(2, {text: text || '处理中...'});
        return function () {
            layer().close(index);
        };
    };

    /**
     * 二次确认
     * @param {string} text
     * @param {Function} callback 确认回调
     * @param {object} [options]
     * @returns {void}
     */
    modal.confirm = function (text, callback, options) {
        var opts = FA.util.extend({
            title: '请确认',
            icon: 3,
            btn: ['确定', '取消']
        }, options || {});
        layer().confirm(FA.util.escape(text), opts, function (index) {
            layer().close(index);
            if (callback) {
                callback();
            }
        });
    };

    /* ============================ 弹层 ============================ */

    /**
     * 打开 iframe 页面（最常用：新增/编辑/详情）
     * @param {string} url
     * @param {string} [title]
     * @param {object} [options]
     * @returns {number} layer index
     */
    modal.open = function (url, title, options) {
        var opts = FA.util.extend({
            type: 2,
            title: title || '详情',
            content: FA.url(url),
            area: ['980px', '90%'],
            maxmin: true,
            shadeClose: false,
            resize: true
        }, options || {});
        if (opts.offset === undefined) {
            opts.offset = 'auto';
        }
        return layer().open(opts);
    };

    /**
     * 打开 iframe（语义别名，列表页按钮常用）
     * @param {string} url
     * @param {string} [title]
     * @param {object} [options]
     * @returns {number}
     */
    modal.iframe = function (url, title, options) {
        return modal.open(url, title, options);
    };

    /**
     * 打开页面层（内容由 JS 拼装 HTML）
     * @param {string} title
     * @param {string} html
     * @param {object} [options]
     * @returns {number}
     */
    modal.page = function (title, html, options) {
        var opts = FA.util.extend({
            type: 1,
            title: title,
            area: 'auto',
            shadeClose: false,
            content: '<div style="padding:18px 20px;">' + html + '</div>'
        }, options || {});
        return layer().open(opts);
    };

    /**
     * 弹出一个内联表单并收集数据
     * @param {object} config {title, area, fields:[{name,label,type,value,options,placeholder}], ok, onSubmit(data, close)}
     * @returns {number}
     */
    modal.prompt = function (config) {
        var cfg = config || {};
        var owner = layerFA();
        var $ = owner.$ || FA.$;
        var layuiObj = owner.layui || FA.layui;
        var html = '<form class="layui-form fa-modal-form" lay-filter="fa-modal-form" onsubmit="return false;">';
        (cfg.fields || []).forEach(function (field) {
            var fieldValue = field.value === undefined ? cfg.value : field.value;
            html += '<div class="layui-form-item">';
            html += '<label class="layui-form-label">' + FA.util.escape(field.label || field.name) + '</label>';
            html += '<div class="layui-input-block">';
            if (field.type === 'select') {
                html += '<select name="' + field.name + '">';
                (field.options || []).forEach(function (opt) {
                    var value = (opt && typeof opt === 'object') ? opt.value : opt;
                    var text = (opt && typeof opt === 'object') ? (opt.label || opt.text || opt.name || opt.title) : opt;
                    var selected = String(fieldValue === undefined ? value : fieldValue) === String(value) ? ' selected' : '';
                    html += '<option value="' + FA.util.escape(value) + '"' + selected + '>' + FA.util.escape(text) + '</option>';
                });
                html += '</select>';
            } else if (field.type === 'radio') {
                (field.options || []).forEach(function (opt, i) {
                    var value = (opt && typeof opt === 'object') ? opt.value : opt;
                    var text = (opt && typeof opt === 'object') ? (opt.label || opt.text) : opt;
                    var checked = fieldValue === undefined ? (i === 0) : (String(fieldValue) === String(value));
                    html += '<input type="radio" name="' + field.name + '" value="' + FA.util.escape(value) + '" title="'
                        + FA.util.escape(text) + '"' + (checked ? ' checked' : '') + '>';
                });
            } else if (field.type === 'textarea') {
                html += '<textarea name="' + field.name + '" class="layui-textarea" placeholder="'
                    + FA.util.escape(field.placeholder || '') + '">' + FA.util.escape(fieldValue || '') + '</textarea>';
            } else {
                html += '<input type="' + (field.type || 'text') + '" name="' + field.name + '" value="'
                    + FA.util.escape(fieldValue === undefined ? '' : fieldValue) + '" autocomplete="off" class="layui-input" placeholder="'
                    + FA.util.escape(field.placeholder || '') + '">';
            }
            html += '</div></div>';
        });
        html += '</form>';

        return layer().open({
            type: 1,
            title: cfg.title || '请输入',
            content: html,
            area: cfg.area || '460px',
            shadeClose: false,
            btn: [cfg.ok || '确定', '取消'],
            success: function (layero) {
                layuiObj.form.render(null, 'fa-modal-form');
                $(layero).find('.fa-modal-form').find('input,select,textarea').first().focus();
            },
            yes: function (index) {
                var data = {};
                $('#layui-layer' + index).find('.fa-modal-form').find('[name]').each(function () {
                    var el = $(this);
                    var name = el.attr('name');
                    var type = (el.attr('type') || '').toLowerCase();
                    if (type === 'radio' || type === 'checkbox') {
                        if (el.prop('checked')) {
                            data[name] = el.val();
                        }
                    } else {
                        data[name] = el.val();
                    }
                });
                if (cfg.onSubmit) {
                    cfg.onSubmit(data, function () {
                        layer().close(index);
                    });
                }
            }
        });
    };

    /**
     * 图片预览
     * @param {string} src
     * @returns {void}
     */
    modal.photo = function (src) {
        if (!src) {
            return;
        }
        layer().photos({
            data: [{alt: '', pid: 0, src: FA.url(src)}],
            start: 0
        });
    };

    /**
     * 打开相册（layui photos 组件，作用于容器内 img）
     * @param {string|Element} group
     * @returns {void}
     */
    modal.photos = function (group) {
        layer().photos({group: group});
    };

    /* ============================ 关闭 ============================ */

    /**
     * 关闭当前页面容器
     * 依次尝试：layui 弹层 iframe → 布局标签页 iframe → 本窗口内的弹层
     * @param {boolean} [reloadParent] 关闭后是否刷新父页表格
     * @returns {void}
     */
    modal.close = function (reloadParent) {
        var closed = false;
        if (FA.isFrame()) {
            try {
                if (window.top.layer && window.name && window.name.indexOf('layui-layer') === 0) {
                    window.top.layer.close(window.top.layer.getFrameIndex(window.name));
                    closed = true;
                }
            } catch (e) {
                closed = false;
            }
            if (!closed) {
                try {
                    var topFA = window.top.FA;
                    if (topFA && topFA.layout && topFA.layout.closeFrame) {
                        closed = !!topFA.layout.closeFrame(window);
                    }
                } catch (e2) {
                    closed = false;
                }
            }
        }
        if (!closed) {
            layer().closeAll('dialog');
            layer().closeAll('page');
        }
        if (reloadParent !== false) {
            modal.reloadParent();
        }
    };

    /**
     * 关闭全部弹层
     * @returns {void}
     */
    modal.closeAll = function () {
        try {
            if (FA.isFrame() && window.top.layer) {
                window.top.layer.closeAll();
                return;
            }
        } catch (e) { /* ignore */ }
        layer().closeAll();
    };

    /**
     * 通知上一层刷新表格（子页保存成功后调用）
     * 框架页内统一由顶层刷新当前激活标签的表格，兼容弹层与标签页两种打开方式
     * @returns {void}
     */
    modal.reloadParent = function () {
        try {
            var topFA = window.top.FA;
            if (window.top !== window.self && topFA && topFA.layout && topFA.layout.reloadActive) {
                topFA.layout.reloadActive();
                return;
            }
        } catch (e) { /* ignore */ }
        try {
            if (FA.isFrame() && window.parent && window.parent.FA && window.parent.FA.table) {
                window.parent.FA.table.reload();
            }
        } catch (e2) { /* ignore */ }
    };

    /**
     * 父窗口跳转（登录失效等场景）
     * @param {string} url
     * @returns {void}
     */
    modal.redirect = function (url) {
        try {
            window.top.location.href = FA.url(url);
        } catch (e) {
            window.location.href = FA.url(url);
        }
    };

    FA.modal = modal;
    return modal;
});
