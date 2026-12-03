/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 云账号页面脚本
 | 后端契约：
 |   GET  /admin/plugin_cloud/login     发起 OAuth（AJAX 返回授权地址）
 |   POST /admin/plugin_cloud/password  账号密码直连（备选）
 |   POST /admin/plugin_cloud/logout    退出云账号
 |   POST /admin/plugin_cloud/refresh   刷新 Token / 同步用户信息
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/plugin_cloud';

    /**
     * OAuth 云登录：顶层窗口跳转到云服务授权页
     * @returns {void}
     */
    function oauthLogin() {
        FA.request.get(base + '/login', {}, function (data) {
            var url = (data && data.url) || '';
            if (!url) {
                FA.modal.error('未获取到授权地址，请检查云服务配置');
                return;
            }
            // OAuth 授权页需在顶层窗口打开，避免被后台 iframe 限制
            (window.top || window).location.href = url;
        }, {loading: true});
    }

    /**
     * 事件绑定
     * @returns {void}
     */
    function bindActions() {
        var $ = FA.$;
        $(document).on('click.faCloud', '[data-fa-cloud]', function () {
            var action = $(this).attr('data-fa-cloud');
            if (action === 'login') {
                oauthLogin();
                return;
            }
            if (action === 'toggle-password') {
                $('#password-card').slideToggle(150);
                return;
            }
            if (action === 'logout') {
                FA.modal.confirm('确认退出云账号？退出后需重新登录才能访问插件市场。', function () {
                    FA.request.post(base + '/logout', {}, function (data, res) {
                        FA.modal.success(res.msg || '已退出云账号', function () {
                            window.location.reload();
                        });
                    });
                });
                return;
            }
            if (action === 'refresh') {
                FA.request.post(base + '/refresh', {}, function (data, res) {
                    FA.modal.success(res.msg || '已刷新', function () {
                        window.location.reload();
                    });
                }, {loading: true});
            }
        });

        // 账号密码直连（备选）
        FA.form.submit({
            elem: '#password-form',
            url: base + '/password',
            onSuccess: function (data, res) {
                FA.form.unlock('#password-form');
                FA.modal.success(res.msg || '登录成功', function () {
                    window.location.reload();
                });
            }
        });
    }

    bindActions();

    return {base: base};
});
