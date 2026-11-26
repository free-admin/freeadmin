/*
 +----------------------------------------------------------------------
 | FA.form —— layui.form 二次封装
 | 依赖：FA、FA.modal、FA.request
 | 约定：
 |   1. 所有表单页统一 id="fa-form"，提交按钮统一带 lay-submit
 |   2. lay-filter 缺省自动探测（fa-submit / fa-pwd / fa-reset / fa-auth-submit ...）
 |   3. 隐藏域 __token__ 由模板渲染，提交前统一用 FA.config.csrf 覆盖，防止令牌过期
 |   4. password 与 password_confirm 同时存在时做前端一致性校验
 +----------------------------------------------------------------------
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
define(['FA', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var form = {};

    /** 自动补全的临时 lay-filter 序号 */
    form.seq = 0;

    /**
     * 重新渲染表单组件（select/checkbox/radio 等）
     * layui.form.render(type, filter) 的第二个参数是容器的 lay-filter，不是 DOM，
     * 因此这里支持传入选择器/DOM/jQuery：自动定位内部的 .layui-form 并补上 lay-filter 后逐个渲染
     * @param {string|Element|jQuery} [scope] 表单容器（也可以直接是 lay-filter 名）
     * @param {string|Array} [type] 只渲染指定类型，如 'select' 或 ['checkbox']
     * @returns {void}
     */
    form.render = function (scope, type) {
        var layui = FA.layui;
        if (!layui || !layui.form) {
            return;
        }
        var $ = jq();
        if (!$ || !scope) {
            layui.form.render(type, undefined);
            return;
        }
        // 纯字符串且不像选择器 → 直接当作 lay-filter
        if (typeof scope === 'string' && !/[#.\[]/.test(scope)) {
            layui.form.render(type, scope);
            return;
        }
        var $el = $(scope);
        var $forms = $el.filter ? $el.filter('.layui-form') : $();
        if (!$forms.length && $el.find) {
            $forms = $el.find('.layui-form');
        }
        if (!$forms.length) {
            // 容器内没有 .layui-form（如 layui-tree 自身带 layui-form），退化为全局渲染
            layui.form.render(type, undefined);
            return;
        }
        $forms.each(function () {
            var el = $(this);
            var filter = el.attr('lay-filter');
            if (!filter) {
                filter = 'faRender' + (++form.seq);
                el.attr('lay-filter', filter);
            }
            layui.form.render(type, filter);
        });
    };

    /**
     * 内部使用：取 jQuery
     * @returns {Function}
     */
    function jq() {
        return FA.$;
    }

    /**
     * 读取表单数据（不触发 lay-verify）
     * 规则：
     *   1. name 以 [] 结尾 -> 一律收集为数组（radio/checkbox 只取勾选项）
     *   2. 同名多个 checkbox -> 收集为数组
     *   3. 单个 checkbox（开关）-> 勾选取 value，未勾选补 0
     *   4. radio 组 -> 取选中项，未选中不产生键
     * @param {string|Element} [elem] 默认 #fa-form
     * @returns {object}
     */
    form.values = function (elem) {
        var $ = jq();
        var $form = $(elem || '#fa-form');
        var groups = {};
        var order = [];
        $form.find('input,select,textarea').each(function () {
            var el = $(this);
            var name = el.attr('name');
            if (!name || el.prop('disabled')) {
                return;
            }
            var type = (el.attr('type') || '').toLowerCase();
            if (!groups[name]) {
                groups[name] = [];
                order.push(name);
            }
            groups[name].push({
                type: type,
                value: el.val(),
                checked: el.prop('checked')
            });
        });

        var data = {};
        order.forEach(function (name) {
            var list = groups[name];
            var isArray = name.length - 2 === name.indexOf('[]');
            var key = isArray ? name.substring(0, name.length - 2) : name;
            var first = list[0].type;

            if (isArray || (first === 'checkbox' && list.length > 1)) {
                var arr = [];
                list.forEach(function (item) {
                    if (item.checked) {
                        arr.push(item.value);
                    }
                });
                data[key] = arr;
                return;
            }
            if (first === 'radio') {
                list.forEach(function (item) {
                    if (item.checked) {
                        data[key] = item.value;
                    }
                });
                return;
            }
            if (first === 'checkbox') {
                var val = list[0].checked ? list[0].value : '';
                if (val === 'on' || val === '') {
                    val = list[0].checked ? 1 : 0;
                }
                data[key] = val;
                return;
            }
            data[key] = list[list.length - 1].value;
        });
        return data;
    };

    /**
     * 回填表单数据并重新渲染
     * @param {object} data
     * @param {string|Element} [elem]
     * @returns {void}
     */
    form.setValues = function (data, elem) {
        var $ = jq();
        var $form = $(elem || '#fa-form');
        for (var name in data) {
            if (!Object.prototype.hasOwnProperty.call(data, name)) {
                continue;
            }
            var value = data[name];
            var $list = $form.find('[name="' + name + '"], [name="' + name + '[]"]');
            if (!$list.length) {
                continue;
            }
            (Array.isArray(value) ? value : [value]).forEach(function (val) {
                $list.each(function () {
                    var el = $(this);
                    var type = (el.attr('type') || '').toLowerCase();
                    if (type === 'checkbox' || type === 'radio') {
                        if (String(el.val()) === String(val)) {
                            el.prop('checked', true);
                        }
                    } else {
                        el.val(val);
                    }
                });
            });
            if (!Array.isArray(value)) {
                $list.each(function () {
                    var el = $(this);
                    var type = (el.attr('type') || '').toLowerCase();
                    if ((type === 'checkbox' || type === 'radio') && String(el.val()) !== String(value === null ? '' : value)) {
                        el.prop('checked', false);
                    }
                });
            }
        }
        form.render($form);
    };

    /**
     * 重置表单
     * @param {string|Element} [elem]
     * @returns {void}
     */
    form.reset = function (elem) {
        var $ = jq();
        var $form = $(elem || '#fa-form');
        $form[0] && $form[0].reset();
        form.render($form);
    };

    /**
     * 提交按钮置灰（防连点）
     * @param {jQuery} $form
     * @param {boolean} disable
     * @returns {void}
     */
    function lockButton($form, disable) {
        var $ = jq();
        $form.find('button[lay-submit]').each(function () {
            var el = $(this);
            if (disable) {
                el.data('fa-text', el.html()).addClass('layui-btn-disabled').attr('disabled', 'disabled').html('提交中...');
            } else {
                el.removeAttr('disabled').removeClass('layui-btn-disabled');
                if (el.data('fa-text')) {
                    el.html(el.data('fa-text'));
                }
            }
        });
    }

    /**
     * 绑定表单提交（最常用入口）
     * @param {object} options
     *   elem       表单选择器，默认 #fa-form
     *   url        提交地址，必填
     *   filter     lay-filter，留空自动探测
     *   data       附加参数对象或函数(field)=>object
     *   before     提交前钩子 function(field) 返回 false 取消提交
     *   confirm    提交前二次确认文案
     *   checkPwd   是否校验两次密码一致，默认 true
     *   onSuccess  成功回调 function(data, res)，接管后续流程
     *   onFail     失败回调 function(res)
     *   close      成功后是否关闭当前弹层，默认 true
     *   reload     成功后是否刷新父页表格，默认 true
     * @returns {boolean} 是否绑定成功
     */
    form.submit = function (options) {
        var opts = options || {};
        var $ = jq();
        if (!$) {
            return false;
        }
        var $form = $(opts.elem || '#fa-form');
        if (!$form.length) {
            return false;
        }
        var filter = opts.filter || $form.find('button[lay-submit]').first().attr('lay-filter') || 'fa-submit';
        var url = opts.url;
        var pending = false;

        /**
         * 真正的发送
         * @param {object} payload
         * @returns {void}
         */
        function send(payload) {
            pending = true;
            lockButton($form, true);
            FA.request.ajax({
                url: url,
                type: 'post',
                data: payload,
                success: function (resData, res) {
                    if (opts.onSuccess) {
                        opts.onSuccess(resData, res);
                        return;
                    }
                    FA.modal.success(res.msg || '操作成功', function () {
                        if (opts.reload !== false) {
                            FA.modal.reloadParent();
                        }
                        if (opts.close !== false) {
                            FA.modal.close(false);
                        } else {
                            pending = false;
                            lockButton($form, false);
                        }
                    });
                },
                error: function (res) {
                    pending = false;
                    lockButton($form, false);
                    if (opts.onFail) {
                        opts.onFail(res);
                    }
                }
            });
        }

        FA.layui.form.on('submit(' + filter + ')', function (submit) {
            if (pending) {
                return false;
            }
            var field = FA.util.extend({}, submit.field || {});

            // layui 的 submit.field 会丢弃未勾选的开关、也不支持同名多值数组，这里补齐
            var collected = form.values($form);
            for (var key in collected) {
                if (!Object.prototype.hasOwnProperty.call(collected, key)) {
                    continue;
                }
                if (Array.isArray(collected[key]) || field[key] === undefined) {
                    field[key] = collected[key];
                }
            }

            // 令牌统一覆盖，避免弹层停留过久导致 419
            field.__token__ = FA.config.csrf || field.__token__ || '';

            // 两次密码一致性
            if (opts.checkPwd !== false
                && field.password !== undefined && field.password_confirm !== undefined
                && String(field.password) !== String(field.password_confirm)) {
                FA.modal.error('两次输入的密码不一致');
                return false;
            }

            // 附加参数
            var extra = (typeof opts.data === 'function') ? opts.data(field) : opts.data;
            if (extra) {
                field = FA.util.extend(field, extra);
            }

            // 提交前钩子
            if (opts.before && opts.before(field) === false) {
                return false;
            }

            if (opts.confirm) {
                FA.modal.confirm(opts.confirm, function () {
                    send(field);
                });
                return false;
            }
            send(field);
            return false;
        });

        form.render($form);
        return true;
    };

    /**
     * 解除提交按钮置灰（使用 onSuccess 自定义成功处理时调用）
     * @param {string|Element|jQuery} [elem] 默认 #fa-form
     * @returns {void}
     */
    form.unlock = function (elem) {
        var $form = jq()(elem || '#fa-form');
        if (!$form.length) {
            return;
        }
        lockButton($form, false);
    };

    /**
     * 绑定搜索表单（只回调，不发请求）
     * @param {string|Element} [elem] 默认 #search-form
     * @param {Function} callback function(field)
     * @returns {boolean}
     */
    form.onSearch = function (elem, callback) {
        var $ = jq();
        var $form = $(elem || '#search-form');
        if (!$ || !$form.length) {
            return false;
        }
        var filter = $form.find('button[lay-submit]').first().attr('lay-filter') || 'fa-search';
        FA.layui.form.on('submit(' + filter + ')', function (submit) {
            if (callback) {
                callback(clearSearchField(submit.field || {}));
            }
            return false;
        });
        form.render($form);
        return true;
    };

    /**
     * 搜索条件去空，避免把空串带到后端影响 where 判断
     * @param {object} field
     * @returns {object}
     */
    function clearSearchField(field) {
        var out = {};
        for (var key in field) {
            if (!Object.prototype.hasOwnProperty.call(field, key)) {
                continue;
            }
            var value = field[key];
            if (value === null || value === undefined || String(value).replace(/^\s+|\s+$/g, '') === '') {
                continue;
            }
            out[key] = value;
        }
        return out;
    }

    /**
     * 清空搜索条件回调（配合 form.onSearch 使用）
     * @param {string|Element} [elem]
     * @param {Function} [callback]
     * @returns {void}
     */
    form.clearSearch = function (elem, callback) {
        var $ = jq();
        var $form = $(elem || '#search-form');
        $form.find('input,select,textarea').each(function () {
            var el = $(this);
            var type = (el.attr('type') || '').toLowerCase();
            if (type === 'checkbox' || type === 'radio') {
                el.prop('checked', false);
            } else {
                el.val('');
            }
        });
        form.render($form);
        if (callback) {
            callback({});
        }
    };

    /**
     * 注册自定义校验规则（透传 layui.form.verify）
     * @param {object} rules {规则名: function(value,item){返回错误文案或空}}
     * @returns {void}
     */
    form.verify = function (rules) {
        var verify = FA.layui.form && FA.layui.form.verify;
        if (!verify || !rules) {
            return;
        }
        for (var key in rules) {
            if (Object.prototype.hasOwnProperty.call(rules, key)) {
                verify[key] = rules[key];
            }
        }
    };

    /**
     * 通用选项切换（表格行内开关、状态单选等）
     * @param {string} url
     * @param {object} data
     * @param {Function} [callback]
     * @returns {void}
     */
    form.toggle = function (url, data, callback) {
        FA.request.post(url, data, function (resData, res) {
            FA.modal.success(res.msg || '操作成功');
            if (callback) {
                callback(resData, res);
            }
        });
    };

    /**
     * json 校验规则（layui 2.11 无内置 json，CRUD 生成器会输出 lay-verify="json"）
     * @param {string} value
     * @returns {string} 错误文案，留空表示通过
     */
    function verifyJson(value) {
        value = (value || '').replace(/^\s+|\s+$/g, '');
        if (value === '') {
            return '';
        }
        try {
            JSON.parse(value);
            return '';
        } catch (e) {
            return '必须是合法的 JSON 字符串';
        }
    }

    // 模块装载时立即注册（此时 FA.boot 已由 main.js 调用）
    if (FA.layui && FA.layui.form && FA.layui.form.verify) {
        FA.layui.form.verify.json = verifyJson;
    }

    FA.form = form;
    return form;
});
