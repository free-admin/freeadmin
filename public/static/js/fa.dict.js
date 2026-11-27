/*
 +----------------------------------------------------------------------
 | FA.dict —— 数据字典封装
 | 依赖：FA、FA.modal、FA.request
 | 后端契约：
 |   GET /admin/dict/data?codes=a,b   → {code:[{label,value,css_class}], ...}（最多 20 个）
 |   GET /admin/dict/types            → [{id,name,code,...}]
 | 视图约定：<select name="xx" data-dict="code"></select> 自动填充
 +----------------------------------------------------------------------
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
define(['FA', 'fa.modal', 'fa.request', 'fa.form'], function (FA) {
    'use strict';

    var dict = {};

    /** 已加载的字典项缓存 */
    dict.cache = {};

    /** 请求中的 code 集合 */
    dict.pending = {};

    /** 类型列表缓存 */
    dict.typeList = null;

    /**
     * 批量加载字典（自动合并缺失项，一次请求）
     * @param {Array<string>|string} codes
     * @param {Function} [callback]
     * @returns {void}
     */
    dict.load = function (codes, callback) {
        var list = (Array.isArray(codes) ? codes : String(codes || '').split(','))
            .map(function (code) {
                return String(code || '').replace(/^\s+|\s+$/g, '');
            })
            .filter(function (code) {
                return code !== '';
            });
        if (list.length === 0) {
            if (callback) {
                callback(dict.cache);
            }
            return;
        }
        var miss = [];
        list.forEach(function (code) {
            if (!dict.cache[code] && miss.indexOf(code) < 0) {
                miss.push(code);
            }
        });
        if (miss.length === 0) {
            if (callback) {
                callback(dict.cache);
            }
            return;
        }
        // 超过 20 个分批（后端限制）
        var chunk = miss.slice(0, 20);
        if (dict.pending[chunk.join(',')]) {
            if (callback) {
                dict.pending[chunk.join(',')].push(callback);
            }
            return;
        }
        dict.pending[chunk.join(',')] = callback ? [callback] : [];

        FA.request.get('/' + FA.config.app + '/dict/data', {codes: chunk.join(',')}, function (data) {
            var map = data || {};
            for (var code in map) {
                if (Object.prototype.hasOwnProperty.call(map, code)) {
                    dict.cache[code] = map[code] || [];
                }
            }
            // 后端未返回的 code 置空数组，避免重复请求
            chunk.forEach(function (code) {
                if (!dict.cache[code]) {
                    dict.cache[code] = [];
                }
            });
            var cbs = dict.pending[chunk.join(',')] || [];
            delete dict.pending[chunk.join(',')];
            cbs.forEach(function (fn) {
                fn(dict.cache);
            });
        }, {silent: true});
    };

    /**
     * 取字典项
     * @param {string} code
     * @returns {Array}
     */
    dict.items = function (code) {
        return dict.cache[code] || [];
    };

    /**
     * 取文案
     * @param {string} code
     * @param {string|number} value
     * @returns {string}
     */
    dict.label = function (code, value) {
        if (value === null || value === undefined || value === '') {
            return '';
        }
        var items = dict.items(code);
        for (var i = 0; i < items.length; i++) {
            if (String(items[i].value) === String(value)) {
                return items[i].label;
            }
        }
        return String(value);
    };

    /**
     * 生成标签 HTML
     * @param {string} code
     * @param {string|number} value
     * @returns {string}
     */
    dict.tagHtml = function (code, value) {
        if (value === null || value === undefined || value === '') {
            return '<span class="layui-word-aux">-</span>';
        }
        var items = dict.items(code);
        var css = 'layui-bg-blue';
        var text = String(value);
        for (var i = 0; i < items.length; i++) {
            if (String(items[i].value) === String(value)) {
                css = items[i].css_class || css;
                text = items[i].label;
                break;
            }
        }
        return '<span class="layui-badge ' + FA.util.escape(css) + '">' + FA.util.escape(text) + '</span>';
    };

    /**
     * 生成下拉 HTML 片段
     * @param {string} code
     * @param {object} [options] {value, placeholder, name}
     * @returns {string}
     */
    dict.optionsHtml = function (code, options) {
        var opts = options || {};
        var html = '';
        if (opts.placeholder !== false) {
            html += '<option value="">' + FA.util.escape(opts.placeholder || '全部') + '</option>';
        }
        dict.items(code).forEach(function (item) {
            html += '<option value="' + FA.util.escape(item.value) + '"'
                + (String(item.value) === String(opts.value === undefined ? '' : opts.value) ? ' selected' : '') + '>'
                + FA.util.escape(item.label) + '</option>';
        });
        return html;
    };

    /**
     * 填充 select
     * @param {string|Element|jQuery} elem 选择器或元素
     * @param {string} code
     * @param {object} [options] {value, placeholder}
     * @returns {void}
     */
    dict.fill = function (elem, code, options) {
        var $ = FA.$;
        var el = $(elem);
        if (!el.length) {
            return;
        }
        var apply = function () {
            el.html(dict.optionsHtml(code, FA.util.extend({value: el.attr('data-value') || el.val() || ''}, options || {})));
            FA.form.render(el, 'select');
        };
        if (dict.cache[code]) {
            apply();
            return;
        }
        dict.load(code, apply);
    };

    /**
     * 自动填充 [data-dict] 元素
     * @param {string|Element} [scope]
     * @returns {void}
     */
    dict.init = function (scope) {
        var $ = FA.$;
        if (!$) {
            return;
        }
        var codes = [];
        $(scope || document).find('[data-dict]').each(function () {
            var el = $(this);
            var code = el.attr('data-dict');
            if (code && codes.indexOf(code) < 0) {
                codes.push(code);
            }
        });
        if (codes.length === 0) {
            return;
        }
        dict.load(codes, function () {
            $(scope || document).find('[data-dict]').each(function () {
                var el = $(this);
                var code = el.attr('data-dict');
                if (el.is('select')) {
                    dict.fill(el, code, {
                        value: el.attr('data-value') || '',
                        placeholder: el.attr('data-placeholder') === undefined ? '请选择' : el.attr('data-placeholder')
                    });
                } else {
                    el.html(dict.label(code, el.attr('data-value') || el.text()));
                }
            });
        });
    };

    /**
     * 字典类型列表（用于类型下拉）
     * @param {Function} callback function(list)
     * @returns {void}
     */
    dict.types = function (callback) {
        if (dict.typeList) {
            callback(dict.typeList);
            return;
        }
        FA.request.get('/' + FA.config.app + '/dict/types', {}, function (data) {
            dict.typeList = data || [];
            callback(dict.typeList);
        });
    };

    /**
     * 清空缓存（字典维护后调用）
     * @param {string} [code]
     * @returns {void}
     */
    dict.clear = function (code) {
        if (code) {
            delete dict.cache[code];
            return;
        }
        dict.cache = {};
        dict.typeList = null;
    };

    FA.dict = dict;
    return dict;
});
