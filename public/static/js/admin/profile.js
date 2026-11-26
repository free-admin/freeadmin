/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 个人中心页面脚本
 | 后端契约：
 |   POST /admin/profile/save       基本资料（nickname/avatar/mobile/email）
 |   POST /admin/profile/password   修改密码（old_password/password/password_confirm）
 |   GET  /admin/profile/loginlog   我的登录记录（表格数据）
 |   GET  /admin/profile/auth       我的角色与节点 {is_super,roles,role_text,nodes}
 | 说明：资料、密码分属两个表单；登录记录与权限节点位于隐藏 Tab，切换后再渲染
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/profile';

    /** 隐藏 Tab 内的模块只初始化一次 */
    var logInited = false;
    var authInited = false;

    /**
     * 保存资料后同步框架页头部显示（昵称/头像）
     * @param {object} data 服务端返回 {nickname,avatar}
     * @returns {void}
     */
    function syncTopUser(data) {
        data = data || {};
        try {
            var topFA = window.top.FA;
            if (!topFA || !topFA.$) {
                return;
            }
            var $top = topFA.$;
            if (data.nickname) {
                $top('#fa-user .fa-user-trigger cite').text(data.nickname);
            }
            if (data.avatar) {
                var img = $top('#fa-user .fa-avatar');
                if (img.length) {
                    img.attr('src', topFA.url(data.avatar));
                }
            }
            if (topFA.config && topFA.config.layout && topFA.config.layout.admin) {
                topFA.config.layout.admin.nickname = data.nickname || topFA.config.layout.admin.nickname;
                topFA.config.layout.admin.avatar = data.avatar || topFA.config.layout.admin.avatar;
            }
        } catch (e) { /* 跨域时忽略 */ }
    }

    /* ---------------------------- 基本资料 ---------------------------- */

    function bindProfile() {
        FA.form.submit({
            elem: '#fa-form',
            url: base + '/save',
            onSuccess: function (data, res) {
                syncTopUser(data);
                FA.form.unlock('#fa-form');
                FA.modal.success(res.msg || '资料已保存');
            }
        });
    }

    /* ---------------------------- 修改密码 ---------------------------- */

    function bindPassword() {
        FA.form.submit({
            elem: '#fa-pwd-form',
            filter: 'fa-pwd-submit',
            url: base + '/password',
            onSuccess: function (data, res) {
                FA.modal.success(res.msg || '密码已修改，请重新登录', function () {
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

    /* ---------------------------- 登录记录 ---------------------------- */

    function renderLoginLog() {
        if (logInited) {
            FA.table.reload(null, 1);
            return;
        }
        logInited = true;
        FA.table.render({
            elem: '#table',
            url: base + '/loginlog',
            title: '登录记录',
            pk: 'id',
            limit: 10,
            limits: [10, 20, 50],
            page: {groups: 3, layout: ['count', 'prev', 'page', 'next', 'skip']},
            cols: [
                {field: 'id', title: 'ID', width: 80},
                {field: 'username', title: '登录账号', width: 140},
                {field: 'ip', title: 'IP 地址', width: 150},
                {
                    field: 'status', title: '结果', width: 90,
                    options: {1: '成功', 0: '失败'}, tag: true, colors: {1: 'layui-bg-green', 0: 'layui-bg-red'}
                },
                {field: 'msg', title: '说明', width: 180, cut: 20},
                {field: 'ua', title: 'User-Agent', minWidth: 240, cut: 60},
                {field: 'create_time', title: '登录时间', width: 170, time: true}
            ]
        });
    }

    /* ---------------------------- 我的权限 ---------------------------- */

    function renderAuth() {
        if (authInited) {
            return;
        }
        authInited = true;
        FA.request.get(base + '/auth', {}, function (data) {
            var $ = FA.$;
            var nodes = (data && data.nodes) || [];
            var isSuper = data && Number(data.is_super) === 1;

            $('#fa-auth-summary').html('所属角色：<b>'
                + FA.util.escape((data && data.role_text) || '未分配') + '</b>　账号类型：<b>'
                + (isSuper ? '超级管理员' : '普通管理员') + '</b>　可用节点：<b>'
                + (isSuper ? '全部' : nodes.length) + '</b> 个');

            var box = $('#fa-auth-nodes');
            if (!box.length) {
                return;
            }
            if (isSuper || nodes.indexOf('*') >= 0) {
                box.html('<span class="layui-badge layui-bg-green">超级管理员拥有全部权限节点，无需单独授权</span>');
                return;
            }
            if (!nodes.length) {
                box.html('<div class="fa-empty-block">尚未分配任何权限节点，请联系超级管理员</div>');
                return;
            }
            var html = '';
            nodes.forEach(function (sign) {
                html += '<span class="layui-badge layui-bg-gray">' + FA.util.escape(sign) + '</span>';
            });
            box.html(html);
        });
    }

    /* ---------------------------- 入口 ---------------------------- */

    bindProfile();
    bindPassword();

    FA.layui.element.on('tab(fa-profile)', function (obj) {
        if (obj.index === 2) {
            renderLoginLog();
        } else if (obj.index === 3) {
            renderAuth();
        }
    });

    return {base: base};
});
