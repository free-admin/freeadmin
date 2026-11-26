/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 框架页面脚本（控制台 / 修改密码）
 | 说明：后台框架页 index/index 由 view/layout/*.html 渲染，不加载页面脚本
 | 后端契约：
 |   GET  /admin/layout/config      当前管理员布局偏好 {layout,theme,...}
 |   POST /admin/profile/password   修改密码（old_password/password/password_confirm）
 |   GET  /admin/login/logout       退出登录
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.form', 'fa.modal', 'fa.request', 'fa.table'], function (FA) {
    'use strict';

    /** 布局标识 → 中文名称（与 LayoutService::options() 对应） */
    var LAYOUT_TEXT = {
        side: '仅侧边菜单（经典）',
        side_top: '顶部一级 + 左侧二级',
        top: '仅顶部菜单',
        mixed: '混合（左侧一级 + 顶部二级）'
    };

    /** 统计卡片跳转目标（下标与 console.html 中 .fa-stat 顺序一致） */
    var STAT_LINKS = [
        {url: '/admin/admin/index', title: '管理员管理', sign: 'admin/admin/index'},
        {url: '/admin/role/index', title: '角色管理', sign: 'admin/role/index'},
        {url: '/admin/menu/index', title: '菜单管理', sign: 'admin/menu/index'},
        {url: '/admin/node/index', title: '权限节点', sign: 'admin/node/index'}
    ];

    /* ---------------------------- 控制台 ---------------------------- */

    function renderConsole() {
        var $ = FA.$;

        // 统计卡片：点击直达对应列表（无权限时按 FA.auth 规则提示）
        $('.fa-stat').each(function (index) {
            var link = STAT_LINKS[index];
            if (!link) {
                return;
            }
            var el = $(this);
            el.addClass('fa-stat-hand').attr('title', '查看' + link.title);
            el.on('click', function () {
                if (!FA.auth.has(link.sign)) {
                    FA.auth.deny(link.sign);
                    return;
                }
                FA.open(link.url, link.title);
            });
        });

        // 当前布局显示为中文名称（以服务端配置为准，避免会话内偏好已变更）
        FA.request.get('/' + FA.config.app + '/layout/config', {}, function (data) {
            var box = $('#fa-cur-layout');
            if (box.length && data && data.layout) {
                box.text(LAYOUT_TEXT[data.layout] || data.layout);
            }
        }, {silent: true});
    }

    /* ---------------------------- 修改密码 ---------------------------- */

    function renderChangepwd() {
        FA.form.submit({
            elem: '#fa-form',
            filter: 'fa-pwd',
            url: '/' + FA.config.app + '/profile/password',
            onSuccess: function () {
                FA.modal.success('密码已修改，请重新登录', function () {
                    try {
                        var topFA = window.top.FA;
                        if (topFA && topFA.layout && topFA.layout.clearStash) {
                            topFA.layout.clearStash();
                        }
                    } catch (e) { /* 跨域时忽略 */ }
                    FA.modal.redirect('/' + FA.config.app + '/login/logout');
                });
            }
        });
    }

    /* ---------------------------- 入口 ---------------------------- */

    var action = FA.config.action;

    if (action === 'changepwd') {
        renderChangepwd();
    } else {
        renderConsole();
    }

    return {LAYOUT_TEXT: LAYOUT_TEXT};
});
