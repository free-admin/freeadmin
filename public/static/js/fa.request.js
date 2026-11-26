/*
 +----------------------------------------------------------------------
 | FA.request —— 统一 AJAX 封装
 | 依赖：FA
 | 约定（与 app\common\base\BaseAdminController 完全对应）：
 |   成功 {"code":0,"msg":"成功","data":{}}
 |   业务失败 HTTP 200 + code != 0
 |   401 未登录 / 403 无权限 / 419 令牌失效 / 423 界面锁定 / 422 校验失败 / 429 频繁
 |   写操作自动携带 __token__ 与 X-CSRF-TOKEN 头（FormToken 中间件）
 +----------------------------------------------------------------------
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
define(['FA'], function (FA) {
    'use strict';

    var request = {};

    /**
     * 登录页地址（框架页配置优先，默认 /admin/login/index）
     * @returns {string}
     */
    function loginUrl() {
        var lay = FA.config.layout;
        return (lay && lay.login) ? lay.login : '/admin/login/index';
    }

    /**
     * 锁屏页地址
     * @returns {string}
     */
    function lockUrl() {
        return '/' + FA.config.app + '/login/lock';
    }

    /**
     * 演示模式允许的写操作（登录/退出/解锁、个人布局偏好、消息已读）
     * @param {string} url
     * @returns {boolean}
     */
    function demoAllow(url) {
        return /\/(login\/(dologin|logout|unlock)|layout\/save|message\/(read|read_all))/i.test(String(url));
    }

    /**
     * 统一错误处理
     * @param {number} code
     * @param {string} msg
     * @returns {void}
     */
    function handleCode(code, msg) {
        if (code === 401) {
            FA.modal.msg('登录状态已失效，正在跳转登录页', {icon: 2, time: 1500});
            window.setTimeout(function () {
                FA.modal.redirect(loginUrl());
            }, 1500);
            return;
        }
        if (code === 423) {
            FA.modal.msg(msg || '界面已锁定', {icon: 2, time: 1200});
            window.setTimeout(function () {
                FA.modal.redirect(lockUrl());
            }, 1200);
            return;
        }
        FA.modal.error(msg || '请求失败（' + code + '）');
    }

    /**
     * 核心请求
     * @param {object} options
     *   url      请求地址
     *   type     get/post，默认 get
     *   data     参数对象
     *   success  成功回调 function(data, res)
     *   error    失败回调 function(res)
     *   loading  是否显示加载遮罩，默认 post 时显示
     *   silent   失败时不弹出提示
     *   raw      为真时把整个响应体交给 success
     * @returns {object} jqXHR
     */
    request.ajax = function (options) {
        var opts = options || {};
        var type = (opts.type || 'get').toLowerCase();
        var data = opts.data || {};
        var $ = FA.$;
        var close = null;

        // 演示模式：非 GET 请求统一在前端拦截（后端 DemoGuard 双重把关）
        if (type !== 'get' && FA.config.demo && !demoAllow(opts.url)) {
            FA.modal.msg('演示模式已开启：仅可浏览，禁止新增 / 修改 / 删除', {icon: 2, time: 1800});
            return null;
        }

        if (opts.loading === undefined ? type !== 'get' : opts.loading) {
            close = FA.modal.loading(opts.loadingText);
        }

        if (type !== 'get') {
            data = FA.util.extend({}, data);
            data.__token__ = FA.config.csrf;
        }

        return $.ajax({
            url: FA.url(opts.url),
            type: type === 'get' ? 'GET' : 'POST',
            data: data,
            dataType: 'json',
            headers: {'X-CSRF-TOKEN': FA.config.csrf},
            traditional: false,
            success: function (res) {
                if (close) {
                    close();
                }
                if (!res || typeof res !== 'object') {
                    if (!opts.silent) {
                        FA.modal.error('响应格式异常');
                    }
                    if (opts.error) {
                        opts.error({code: 500, msg: '响应格式异常'});
                    }
                    return;
                }
                if (res.code === 0) {
                    if (opts.success) {
                        opts.success(opts.raw ? res : (res.data === undefined ? {} : res.data), res);
                    }
                    return;
                }
                if (!opts.silent) {
                    handleCode(res.code, res.msg);
                }
                if (opts.error) {
                    opts.error(res);
                }
            },
            error: function (xhr) {
                if (close) {
                    close();
                }
                var msg = '网络异常，请稍后重试';
                var status = xhr && xhr.status ? xhr.status : 0;
                if (status === 0) {
                    msg = '网络连接失败或请求超时';
                } else if (status === 404) {
                    msg = '接口不存在（404）';
                } else if (status >= 500) {
                    msg = '服务器错误（' + status + '）';
                } else {
                    try {
                        var body = JSON.parse(xhr.responseText);
                        if (body && body.msg) {
                            msg = body.msg;
                        }
                    } catch (e) { /* ignore */ }
                }
                if (!opts.silent) {
                    FA.modal.error(msg);
                }
                if (opts.error) {
                    opts.error({code: status, msg: msg});
                }
            }
        });
    };

    /**
     * GET 请求
     * @param {string} url
     * @param {object} [data]
     * @param {Function} [success]
     * @param {object} [options]
     * @returns {object}
     */
    request.get = function (url, data, success, options) {
        var opts = options || {};
        if (typeof data === 'function') {
            success = data;
            data = {};
        }
        opts.url = url;
        opts.type = 'get';
        opts.data = data || {};
        opts.success = success;
        return request.ajax(opts);
    };

    /**
     * POST 请求（自动携带表单令牌）
     * @param {string} url
     * @param {object} [data]
     * @param {Function} [success]
     * @param {object} [options]
     * @returns {object}
     */
    request.post = function (url, data, success, options) {
        var opts = options || {};
        if (typeof data === 'function') {
            success = data;
            data = {};
        }
        opts.url = url;
        opts.type = 'post';
        opts.data = data || {};
        opts.success = success;
        return request.ajax(opts);
    };

    /**
     * POST 并弹出成功提示，随后关闭自身并刷新父表（表单页最常用）
     * @param {string} url
     * @param {object} data
     * @param {string} [msg] 成功提示文案，留空使用服务端返回
     * @param {Function} [success]
     * @returns {object}
     */
    request.done = function (url, data, msg, success) {
        return request.post(url, data, function (resData, res) {
            FA.modal.success(msg || res.msg || '操作成功', function () {
                if (success) {
                    success(resData, res);
                }
            });
        });
    };

    /**
     * 批量提交（自动组装 ids[]）
     * @param {string} url
     * @param {Array} ids
     * @param {object} [extra] 额外参数
     * @param {Function} [success]
     * @returns {object}
     */
    request.batch = function (url, ids, extra, success) {
        var data = FA.util.extend({ids: ids}, extra || {});
        return request.post(url, data, function (resData, res) {
            FA.modal.success(res.msg || '操作成功', function () {
                if (success) {
                    success(resData, res);
                } else {
                    FA.table.reload();
                }
            });
        });
    };

    /**
     * Promise 风格取数（供 FA.dict 等内部使用）
     * @param {string} url
     * @param {object} [data]
     * @returns {object} 带 then 方法的对象
     */
    request.json = function (url, data) {
        var callbacks = [];
        request.get(url, data || {}, function (resData) {
            callbacks.forEach(function (fn) {
                fn(resData);
            });
        });
        return {
            then: function (fn) {
                callbacks.push(fn);
                return this;
            }
        };
    };

    /**
     * 提交整个表单（序列化后 POST）
     * @param {string|Element} form 选择器或 DOM
     * @param {string} url
     * @param {Function} [success]
     * @returns {object}
     */
    request.form = function (form, url, success) {
        var $ = FA.$;
        var data = $(form).serializeArray();
        var payload = {};
        $(data).each(function (i, item) {
            var name = item.name;
            if (name.indexOf('[]') === name.length - 2) {
                name = name.substring(0, name.length - 2);
                if (!payload[name]) {
                    payload[name] = [];
                }
                payload[name].push(item.value);
            } else {
                payload[name] = item.value;
            }
        });
        return request.post(url, payload, success);
    };

    FA.request = request;
    return request;
});
