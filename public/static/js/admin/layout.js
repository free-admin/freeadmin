/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 布局设置页面脚本
 | 后端契约：
 |   GET  /admin/layout/config   当前管理员偏好 {layout,theme,sidebar_theme,menu_collapse,tab_mode}
 |   POST /admin/layout/save     保存偏好（同上字段 + __token__）
 | 保存成功后整站框架页刷新，布局立即生效（配置持久化在 fa_admin_pref，仅影响当前管理员）
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.form', 'fa.modal', 'fa.request', 'fa.layout'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/layout';

    /** 默认布局（与 config/freeadmin.php 的 admin.default_layout 一致） */
    var DEFAULT_LAYOUT = 'side_top';

    /**
     * 选中卡片高亮（layui 渲染 radio 后原生 input 不触发 change，改用点击委托 + 延时读取）
     * @returns {void}
     */
    function bindCardActive() {
        var $ = FA.$;
        var cards = $('#fa-layout-cards');
        if (!cards.length) {
            return;
        }

        /**
         * 同步高亮状态
         * @returns {void}
         */
        function sync() {
            var checked = $('#fa-form').find('input[name="layout"]:checked').val();
            cards.find('.fa-layout-card').each(function () {
                var input = $(this).find('input[name="layout"]');
                input.val() === checked ? $(this).addClass('fa-layout-card-on') : $(this).removeClass('fa-layout-card-on');
            });
        }

        cards.on('click', '.fa-layout-card', function () {
            window.setTimeout(sync, 10);
        });
        FA.layui.form.on('radio(fa-layout-radio)', sync);
        cards.find('input[name="layout"]').attr('lay-filter', 'fa-layout-radio');
        sync();
    }

    /**
     * 保存成功后刷新框架页（标签页缓存一并清空，避免旧布局残留）
     * @returns {void}
     */
    function reloadShell() {
        try {
            var topFA = window.top.FA;
            if (topFA && topFA.layout && topFA.layout.clearStash) {
                topFA.layout.clearStash();
            }
        } catch (e) { /* 跨域时忽略 */ }
        try {
            window.top.location.reload();
        } catch (e2) {
            window.location.reload();
        }
    }

    /**
     * 提交表单
     * @param {object} [extra] 追加/覆盖字段
     * @returns {void}
     */
    function save(extra) {
        var data = FA.util.extend(FA.form.values('#fa-form'), extra || {});
        FA.request.post(base + '/save', data, function (resData, res) {
            FA.modal.success(res.msg || '布局已切换', function () {
                reloadShell();
            });
        });
    }

    /* ---------------------------- 入口 ---------------------------- */

    bindCardActive();

    FA.form.submit({
        elem: '#fa-form',
        url: base + '/save',
        onSuccess: function (resData, res) {
            FA.modal.success(res.msg || '布局已切换', function () {
                reloadShell();
            });
        }
    });

    FA.$('#fa-layout-reset').on('click', function () {
        FA.modal.confirm('将恢复为默认布局「顶部一级 + 左侧二级」，配色与其它偏好保持不变，确认继续？', function () {
            save({layout: DEFAULT_LAYOUT});
        });
    });

    return {base: base, reloadShell: reloadShell};
});
