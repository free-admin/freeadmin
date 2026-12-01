/*
 +----------------------------------------------------------------------
 | FA.layout —— 后台框架布局（菜单渲染 / 多标签页 / 顶栏工具）
 | 仅框架页生效：view/layout/*.html 注入 window.FA_LAYOUT 后由 FA.start('layout') 调 init()
 | 4 种布局共用同一份菜单数据（LayoutService::menus()），差异只在渲染位置
 |   side      仅侧边菜单
 |   side_top  顶部一级 + 侧边分组
 |   top       仅顶部菜单
 |   mixed     左侧一级图标栏 + 顶部二级菜单
 +----------------------------------------------------------------------
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
define(['FA', 'fa.modal', 'fa.request', 'fa.form'], function (FA) {
    'use strict';

    var layout = {};

    var L = null;         // window.FA_LAYOUT
    var inited = false;
    var tabs = [];        // [{id,url,title,icon}]
    var active = 'home';  // 当前标签 id
    var groupId = 0;      // side_top / mixed 当前一级菜单 id
    var tabMax = 10;

    /* ============================ 基础 ============================ */

    function jj() {
        return FA.$;
    }

    function conf() {
        if (L === null) {
            L = FA.config.layout || null;
        }
        return L;
    }

    function trim(text) {
        return String(text === null || text === undefined ? '' : text).replace(/^\s+|\s+$/g, '');
    }

    function esc(text) {
        return FA.util.escape(text);
    }

    /**
     * URL → 稳定标签 id（FNV 简化版，32 位）
     * @param {string} url
     * @returns {string}
     */
    function uid(url) {
        var h = 0, i;
        url = String(url);
        for (i = 0; i < url.length; i++) {
            h = ((h << 5) - h + url.charCodeAt(i)) | 0;
        }
        return 'fa' + (h >>> 0).toString(36);
    }

    function adminId() {
        var d = conf() || {};
        var a = d.admin || {};
        return parseInt(a.id, 10) || 0;
    }

    function tabKey() {
        return 'fa_tabs_' + adminId();
    }

    function mode() {
        var d = conf() || {};
        return trim(d.mode || d.layout || 'side');
    }

    function menuTree() {
        var d = conf();
        return (d && d.menus) || [];
    }

    function topList() {
        var d = conf();
        return (d && d.top_menus && d.top_menus.length) ? d.top_menus : ((d && d.menus) || []);
    }

    /**
     * 是否开启多标签页（后端 tab_mode=1 且模板输出了标签条）
     * @returns {boolean}
     */
    function tabsOn() {
        var d = conf();
        return !!(d && parseInt(d.tab_mode, 10) === 1) && jj()('#fa-tabs').length > 0;
    }

    function sameUrl(a, b) {
        a = trim(a);
        b = trim(b);
        if (!a || !b) {
            return false;
        }
        return a === b || a.split('?')[0] === b.split('?')[0];
    }

    /**
     * 在菜单树里找 URL 的完整路径（根 → 叶子）
     * @param {Array} list
     * @param {string} url
     * @param {Array} [trail]
     * @returns {Array}
     */
    function findPath(list, url, trail) {
        var i, m, next, hit;
        trail = trail || [];
        for (i = 0; i < (list || []).length; i++) {
            m = list[i];
            next = trail.concat([m]);
            if (sameUrl(m.url, url)) {
                return next;
            }
            if (m.children && m.children.length) {
                hit = findPath(m.children, url, next);
                if (hit.length) {
                    return hit;
                }
            }
        }
        return [];
    }

    /**
     * 按 id 递归查找菜单节点
     * @param {Array} list
     * @param {number} id
     * @returns {object|null}
     */
    function findById(list, id) {
        var i, m, hit;
        id = parseInt(id, 10) || 0;
        if (!id) {
            return null;
        }
        for (i = 0; i < (list || []).length; i++) {
            m = list[i];
            if ((parseInt(m.id, 10) || 0) === id) {
                return m;
            }
            hit = findById(m.children, id);
            if (hit) {
                return hit;
            }
        }
        return null;
    }

    /* ============================ 菜单渲染 ============================ */

    function iconHtml(name) {
        var cls = trim(name);
        if (!cls) {
            return '';
        }
        if (cls.indexOf('layui-icon-') < 0) {
            cls = 'layui-icon-' + cls;
        }
        return '<i class="layui-icon ' + cls + '"></i>';
    }

    function attrsOf(menu) {
        return ' data-id="' + (parseInt(menu.id, 10) || 0) + '"'
            + ' data-url="' + esc(menu.url || '') + '"'
            + ' data-title="' + esc(menu.title || '') + '"'
            + ' data-target="' + (parseInt(menu.target, 10) || 0) + '"';
    }

    /**
     * 单个导航节点（一级 li，深层 dd），支持无限级嵌套
     * @param {object} menu
     * @param {boolean} top
     * @param {boolean} [plain] 为真时顶层不输出图标（side_top 纯文字顶栏）
     * @returns {string}
     */
    function nodeHtml(menu, top, plain) {
        var children = menu.children || [];
        var tag = top ? 'li' : 'dd';
        var html = '<' + tag + (top ? ' class="layui-nav-item"' : '') + attrsOf(menu) + '>';
        html += '<a href="javascript:;">' + (top && plain ? '' : iconHtml(menu.icon)) + '<span>' + esc(menu.title || '') + '</span></a>';
        if (children.length) {
            html += '<dl class="layui-nav-child">';
            for (var i = 0; i < children.length; i++) {
                html += nodeHtml(children[i], false);
            }
            html += '</dl>';
        }
        return html + '</' + tag + '>';
    }

    function navHtml(list, plain) {
        var html = '', i;
        for (i = 0; i < (list || []).length; i++) {
            html += nodeHtml(list[i], true, plain);
        }
        return html;
    }

    function renderNav(filter) {
        var element = FA.layui && FA.layui.element;
        if (element && jj()('#' + filter).length) {
            element.render('nav', filter);
        }
    }

    layout.renderSide = function (list) {
        var $ = jj();
        if (!$('#fa-menu').length) {
            return;
        }
        $('#fa-menu').html(navHtml(list || []));
        renderNav('fa-menu');
    };

    layout.renderTop = function (list) {
        var $ = jj();
        if (!$('#fa-top-menu').length) {
            return;
        }
        // side_top 的一级菜单横排在白色顶栏上，保持纯文字更清爽
        $('#fa-top-menu').html(navHtml(list || topList(), mode() === 'side_top'));
        renderNav('fa-top-menu');
    };

    layout.renderSub = function (list) {
        var $ = jj();
        if (!$('#fa-sub-menu').length) {
            return;
        }
        $('#fa-sub-menu').html(navHtml(list || []));
        renderNav('fa-sub-menu');
    };

    layout.renderRail = function (list) {
        var $ = jj();
        var html = '';
        if (!$('#fa-rail-menu').length) {
            return;
        }
        (list || []).forEach(function (m) {
            html += '<li' + attrsOf(m) + '>' + iconHtml(m.icon)
                + '<span class="fa-rail-text">' + esc(m.title || '') + '</span></li>';
        });
        $('#fa-rail-menu').html(html);
        if (groupId) {
            $('#fa-rail-menu li[data-id="' + groupId + '"]').addClass('fa-rail-on');
        }
    };

    /**
     * 切换当前一级分组（side_top 换侧栏，mixed 换顶部二级）
     * @param {object} menu 一级菜单节点
     * @param {boolean} [quiet] 为真时不写入标签暂存
     * @returns {void}
     */
    function switchGroup(menu, quiet) {
        var $ = jj();
        var id = parseInt(menu && menu.id, 10) || 0;
        var children = (menu && menu.children) || [];
        var mk = mode();
        groupId = id;
        if (mk === 'side_top') {
            layout.renderSide(children.length ? children : (menu ? [menu] : []));
            // 顶部一级菜单高亮互斥：始终只选中当前分组
            $('#fa-top-menu > li.layui-this').removeClass('layui-this');
            $('#fa-top-menu > li[data-id="' + id + '"]').addClass('layui-this');
        } else if (mk === 'mixed') {
            layout.renderSub(children);
            $('#fa-rail-menu li').removeClass('fa-rail-on');
            $('#fa-rail-menu li[data-id="' + id + '"]').addClass('fa-rail-on');
        }
        if (!quiet) {
            layout.stash();
        }
    }

    /**
     * 展开 / 收起顶栏横向菜单的下拉面板
     * layui 只有 layui-nav-tree 才会在点击时切换 layui-nav-itemed，
     * 横向导航（仅顶部 / 混合布局）需手动切换；layui 悬停 300ms 会临时
     * 追加 layui-show，收起时一并清掉，避免要点两次才合上
     * @param {object} holder 菜单项 li / dd 的 jQuery 对象
     * @returns {void}
     */
    function toggleDrop(holder) {
        var on = !holder.hasClass('layui-nav-itemed');
        if (holder.parent().is('ul')) {
            // 同级只保留一个展开项
            holder.siblings('.layui-nav-itemed').removeClass('layui-nav-itemed')
                .children('.layui-nav-child').removeClass('layui-show');
        }
        holder.toggleClass('layui-nav-itemed', on);
        if (!on) {
            holder.children('.layui-nav-child').removeClass('layui-show');
        }
    }

    /**
     * 收起顶栏菜单的所有下拉面板
     * @returns {void}
     */
    function closeDrop() {
        jj()('#fa-top-menu > .layui-nav-itemed, #fa-sub-menu > .layui-nav-itemed')
            .removeClass('layui-nav-itemed')
            .children('.layui-nav-child').removeClass('layui-show');
    }

    /* ============================ 标签页 ============================ */

    function tabOf(id) {
        for (var i = 0; i < tabs.length; i++) {
            if (tabs[i].id === id) {
                return tabs[i];
            }
        }
        return null;
    }

    function indexOfTab(id) {
        for (var i = 0; i < tabs.length; i++) {
            if (tabs[i].id === id) {
                return i;
            }
        }
        return -1;
    }

    function frameId(id) {
        return id === 'home' ? 'fa-iframe' : 'fa-iframe-' + id;
    }

    function frameOf(id) {
        return document.getElementById(frameId(id));
    }

    function ensureFrame(id) {
        var el = frameOf(id);
        if (el) {
            return el;
        }
        var wrap = jj()('#fa-iframe-wrap');
        if (!wrap.length) {
            return null;
        }
        el = document.createElement('iframe');
        el.id = frameId(id);
        el.name = el.id;
        el.className = 'fa-iframe-hide';
        el.setAttribute('frameborder', '0');
        el.setAttribute('scrolling', 'auto');
        wrap.append(el);
        return el;
    }

    function tabHtml(tab) {
        var d = conf() || {};
        var closable = tab.id !== 'home';
        // 标签页图标可在布局设置中关闭
        var showIcon = parseInt(d.tab_icon, 10) !== 0;
        return '<span class="fa-tab' + (tab.id === active ? ' fa-tab-active' : '') + '"'
            + ' data-id="' + tab.id + '" data-url="' + esc(tab.url) + '">'
            + (showIcon ? iconHtml(tab.icon) : '') + esc(tab.title)
            + (closable ? '<i class="layui-icon layui-icon-close fa-tab-close"></i>' : '')
            + '</span>';
    }

    var ACTIONS = '<span class="fa-tab-actions" id="fa-tab-actions">'
        + '<i class="layui-icon layui-icon-close" title="关闭其他" data-fa-tab="closeOther"></i>'
        + '<i class="layui-icon layui-icon-delete" title="关闭全部" data-fa-tab="closeAll"></i>'
        + '<i class="layui-icon layui-icon-down fa-tab-more-btn" id="fa-tab-more" title="显示被隐藏的标签"></i>'
        + '</span>';

    function renderTabs() {
        var box = jj()('#fa-tabs');
        if (!box.length) {
            return;
        }
        var html = '';
        for (var i = 0; i < tabs.length; i++) {
            html += tabHtml(tabs[i]);
        }
        box.html(html + ACTIONS);
        refreshMore();
    }

    function scrollActive() {
        var box = jj()('#fa-tabs')[0];
        var el = jj()('#fa-tabs .fa-tab.fa-tab-active')[0];
        if (!box || !el) {
            return;
        }
        if (el.offsetLeft < box.scrollLeft) {
            box.scrollLeft = Math.max(0, el.offsetLeft - 8);
        } else if (el.offsetLeft + el.offsetWidth > box.scrollLeft + box.clientWidth) {
            box.scrollLeft = el.offsetLeft + el.offsetWidth - box.clientWidth + 8;
        }
        refreshMore();
    }

    /* ---- 溢出标签下拉：标签超出可视区域时，在操作按钮旁列出被隐藏的标签 ---- */

    var morePanel = null;
    var moreTick = false;

    function tabBox() {
        var box = jj()('#fa-tabs');
        return box.length ? box[0] : null;
    }

    /**
     * 当前不完全可见（被滚动遮挡）的标签，已扣除右侧固定操作按钮的占位
     * @returns {Array} 标签对象列表
     */
    function hiddenTabs() {
        var out = [];
        var box = tabBox();
        if (!box) {
            return out;
        }
        var br = box.getBoundingClientRect();
        var left = br.left;
        var right = br.right;
        var act = box.querySelector('#fa-tab-actions');
        if (act) {
            var ar = act.getBoundingClientRect();
            if (ar.width > 0 && ar.right > br.right - 2) {
                right = Math.min(right, ar.left - 2);
            }
        }
        jj()(box).find('.fa-tab').each(function () {
            var rect = this.getBoundingClientRect();
            if (rect.left < left - 1 || rect.right > right + 1) {
                var t = tabOf(jj()(this).attr('data-id'));
                if (t) {
                    out.push(t);
                }
            }
        });
        return out;
    }

    function ensureMorePanel() {
        if (morePanel && document.body.contains(morePanel)) {
            return morePanel;
        }
        morePanel = document.createElement('div');
        morePanel.className = 'fa-tab-more-panel';
        morePanel.id = 'fa-tab-more-panel';
        document.body.appendChild(morePanel);
        return morePanel;
    }

    /**
     * 渲染下拉列表：点击条目切换页面，条目右侧 × 关闭该标签
     * @param {Array} [list] 省略则取当前被隐藏的标签
     * @returns {void}
     */
    function renderMorePanel(list) {
        var html = '';
        (list || hiddenTabs()).forEach(function (t) {
            html += '<div class="fa-tab-more-item' + (t.id === active ? ' fa-tab-more-active' : '') + '" data-id="' + t.id + '">'
                + (t.icon ? iconHtml(t.icon) : '')
                + '<span class="fa-tab-more-title">' + esc(t.title) + '</span>'
                + (t.id !== 'home' ? '<i class="layui-icon layui-icon-close fa-tab-more-close" title="关闭"></i>' : '')
                + '</div>';
        });
        ensureMorePanel().innerHTML = html;
    }

    function showMorePanel() {
        var btn = jj()('#fa-tab-more')[0];
        if (!btn) {
            return;
        }
        renderMorePanel();
        var panel = jj()(ensureMorePanel());
        panel.addClass('fa-tab-more-on');
        var pw = morePanel.offsetWidth;
        var rect = btn.getBoundingClientRect();
        morePanel.style.left = Math.max(8, Math.min(window.innerWidth - pw - 8, rect.right - pw)) + 'px';
        morePanel.style.top = (rect.bottom + 6) + 'px';
    }

    function hideMorePanel() {
        if (morePanel) {
            jj()(morePanel).removeClass('fa-tab-more-on');
        }
    }

    /**
     * 刷新溢出下拉：按钮显隐跟随「是否有被隐藏标签」，面板打开时同步重建
     * @returns {void}
     */
    function refreshMore() {
        var btn = jj()('#fa-tab-more');
        if (!btn.length) {
            return;
        }
        var hidden = hiddenTabs();
        btn.toggleClass('fa-on', hidden.length > 0);
        if (!hidden.length) {
            hideMorePanel();
            return;
        }
        if (morePanel && jj()(morePanel).hasClass('fa-tab-more-on')) {
            showMorePanel();
        }
    }

    /**
     * 滚动 / 缩放后合并刷新（rAF 节流，避免滚动时高频布局计算）
     * @returns {void}
     */
    function queueMore() {
        if (moreTick) {
            return;
        }
        moreTick = true;
        var run = function () {
            moreTick = false;
            refreshMore();
        };
        if (window.requestAnimationFrame) {
            window.requestAnimationFrame(run);
        } else {
            window.setTimeout(run, 16);
        }
    }

    /**
     * 暂存已打开标签（切换布局 / 刷新前调用，重绘后自动恢复）
     * @returns {void}
     */
    layout.stash = function () {
        try {
            window.sessionStorage.setItem(tabKey(), JSON.stringify({
                list: tabs,
                active: active,
                group: groupId,
                time: Date.now()
            }));
        } catch (e) { /* 无痕模式忽略 */ }
    };

    /**
     * 清空暂存（退出登录时调用）
     * @returns {void}
     */
    layout.clearStash = function () {
        try {
            window.sessionStorage.removeItem(tabKey());
        } catch (e) { /* ignore */ }
    };

    function takeStash() {
        var raw = null, obj = null;
        try {
            raw = window.sessionStorage.getItem(tabKey());
            window.sessionStorage.removeItem(tabKey());
        } catch (e) {
            return null;
        }
        if (!raw) {
            return null;
        }
        try {
            obj = JSON.parse(raw);
        } catch (e) {
            return null;
        }
        if (!obj || Object.prototype.toString.call(obj.list) !== '[object Array]') {
            return null;
        }
        if (!obj.time || (Date.now() - obj.time) > 4 * 3600 * 1000) {
            return null;
        }
        return obj;
    }

    /**
     * 重建标签（布局重绘后恢复现场）
     * @param {Array} list
     * @param {string} [cur]
     * @returns {void}
     */
    function rebuild(list, cur) {
        var out = [tabOf('home') || homeTab()];
        (list || []).forEach(function (t) {
            if (!t || !trim(t.url) || t.id === 'home') {
                return;
            }
            if (out.length >= tabMax) {
                return;
            }
            out.push({
                id: trim(t.id) || uid(t.url),
                url: t.url,
                title: trim(t.title) || t.url,
                icon: trim(t.icon)
            });
        });
        tabs = out;
        renderTabs();
        tabs.forEach(function (t) {
            if (t.id === 'home') {
                return;
            }
            var f = ensureFrame(t.id);
            if (f && !f.getAttribute('src')) {
                f.src = t.url;
            }
        });
        layout.activate(cur && tabOf(cur) ? cur : tabs[tabs.length - 1].id);
    }

    function homeTab() {
        var d = conf() || {};
        return {
            id: 'home',
            url: FA.url(d.home || '/admin/index/console'),
            title: '后台首页',
            icon: 'layui-icon-home'
        };
    }

    layout.tabs = function () {
        return tabs.slice(0);
    };

    layout.current = function () {
        return tabOf(active);
    };

    /**
     * 激活标签
     * @param {string} id
     * @returns {void}
     */
    layout.activate = function (id) {
        var $ = jj();
        var tab = tabOf(id);
        if (!tab) {
            return;
        }
        active = tab.id;
        $('#fa-tabs .fa-tab').removeClass('fa-tab-active');
        $('#fa-tabs .fa-tab[data-id="' + active + '"]').addClass('fa-tab-active');
        $('#fa-iframe-wrap > iframe').addClass('fa-iframe-hide');
        var f = frameOf(active);
        if (f) {
            $(f).removeClass('fa-iframe-hide');
            if (!f.getAttribute('src')) {
                f.src = tab.url;
            }
        }
        layout.setTitle(tab.title);
        layout.syncActive(tab.url);
        scrollActive();
        layout.stash();
    };

    /**
     * 关闭标签
     * @param {string} id
     * @returns {void}
     */
    layout.close = function (id) {
        var $ = jj();
        var index = indexOfTab(id);
        if (index < 0) {
            return;
        }
        if (id === 'home') {
            FA.modal.msg('后台首页标签不允许关闭');
            return;
        }
        var f = frameOf(id);
        if (f) {
            $(f).remove();
        }
        tabs.splice(index, 1);
        if (active === id) {
            active = '';
            renderTabs();
            var next = tabs[index - 1] || tabs[0];
            layout.activate(next ? next.id : 'home');
            return;
        }
        renderTabs();
        layout.stash();
    };

    layout.closeOther = function (id) {
        id = id || active;
        var keep = tabOf(id);
        if (!keep) {
            return;
        }
        tabs.slice().forEach(function (t) {
            if (t.id === keep.id || t.id === 'home') {
                return;
            }
            var f = frameOf(t.id);
            if (f) {
                jj()(f).remove();
            }
        });
        var home = tabOf('home');
        tabs = (home && home.id !== keep.id) ? [home, keep] : [keep];
        renderTabs();
        layout.activate(keep.id);
    };

    layout.closeAll = function () {
        tabs.slice().forEach(function (t) {
            if (t.id === 'home') {
                return;
            }
            var f = frameOf(t.id);
            if (f) {
                jj()(f).remove();
            }
        });
        var home = tabOf('home') || homeTab();
        tabs = [home];
        renderTabs();
        layout.activate(home.id);
    };

    /**
     * 刷新当前标签页
     * @returns {void}
     */
    layout.refresh = function () {
        var f = frameOf(active);
        if (!f) {
            return;
        }
        try {
            f.contentWindow.location.reload();
        } catch (e) {
            f.src = f.src;
        }
    };

    /**
     * 当前激活标签的 iframe 元素
     * @returns {Element|null}
     */
    layout.activeFrame = function () {
        return frameOf(active);
    };

    /**
     * 子页面所在的标签 iframe id（表单页在标签页里保存后需要关闭自己）
     * @param {Window} win 子窗口
     * @returns {string}
     */
    layout.frameIdOf = function (win) {
        var list = document.querySelectorAll('#fa-iframe-wrap > iframe');
        for (var i = 0; i < list.length; i++) {
            if (list[i].contentWindow === win) {
                return list[i].id || '';
            }
        }
        return '';
    };

    /**
     * 关闭某个子页面对应的标签页（控制台标签不允许关闭，返回 false）
     * @param {Window} win 子窗口
     * @returns {boolean} 是否已关闭
     */
    layout.closeFrame = function (win) {
        var id = layout.frameIdOf(win);
        if (!id) {
            return false;
        }
        if (id === 'fa-iframe') {
            return false;
        }
        layout.close(id.replace('fa-iframe-', ''));
        return true;
    };

    /**
     * 刷新当前激活标签内由 FA.table 渲染的列表（子页保存成功后由顶层调用）
     * @returns {void}
     */
    layout.reloadActive = function () {
        var f = frameOf(active);
        if (!f) {
            return;
        }
        try {
            if (f.contentWindow && f.contentWindow.FA && f.contentWindow.FA.table) {
                f.contentWindow.FA.table.reload();
            }
        } catch (e) { /* 跨域或页面未就绪时忽略 */ }
    };

    /* ============================ 打开页面 ============================ */

    /**
     * 框架页内打开地址（标签页模式新增/激活标签，关闭标签页时替换唯一 iframe）
     * @param {string} url
     * @param {string} [title]
     * @param {object} [options] {target:0|1, icon:'', reload:false}
     * @returns {void}
     */
    layout.openUrl = function (url, title, options) {
        var $ = jj();
        var opts = options || {};
        url = FA.url(url);
        if (!url || url.indexOf('javascript:') === 0) {
            return;
        }
        if (!layout.isOpen()) {
            FA.modal.iframe(url, title || '页面');
            return;
        }
        var path = findPath(menuTree(), url, []);
        var menu = path.length ? path[path.length - 1] : null;
        title = trim(title || (menu && menu.title) || url);

        if (parseInt(opts.target !== undefined ? opts.target : (menu && menu.target), 10) === 1) {
            window.open(url);
            return;
        }

        if (!tabsOn()) {
            var only = frameOf(active) || $('#fa-iframe')[0];
            if (only) {
                only.src = url;
            }
            layout.setTitle(title);
            layout.syncActive(url);
            return;
        }

        var id = uid(url);
        if (tabOf(id)) {
            if (opts.reload) {
                var old = frameOf(id);
                if (old) {
                    old.src = url;
                }
            }
            layout.activate(id);
            return;
        }
        if (tabs.length >= tabMax) {
            FA.modal.error('最多同时打开 ' + tabMax + ' 个标签页，请先关闭部分标签');
            return;
        }
        tabs.push({id: id, url: url, title: title, icon: trim(opts.icon || (menu && menu.icon))});
        var frame = ensureFrame(id);
        if (frame) {
            frame.src = url;
        }
        renderTabs();
        layout.activate(id);
    };

    /**
     * 标题（头部标题条 + 浏览器标题）
     * @param {string} title
     * @returns {void}
     */
    layout.setTitle = function (title) {
        var d = conf() || {};
        jj()('#fa-page-title').text(title || '');
        if (title) {
            document.title = title + ' - ' + (d.site_name || 'FreeAdmin');
        }
    };

    /**
     * 面包屑（side_top 布局输出）
     * @param {Array} path
     * @returns {void}
     */
    layout.crumb = function (path) {
        var box = jj()('#fa-crumb');
        if (!box.length) {
            return;
        }
        var items = [];
        (path || []).forEach(function (m) {
            if (trim(m.title)) {
                items.push('<span>' + esc(m.title) + '</span>');
            }
        });
        box.html(items.join('<i class="layui-icon layui-icon-right"></i>'));
    };

    /**
     * 按地址同步菜单高亮、分组与面包屑
     * @param {string} url
     * @returns {void}
     */
    layout.syncActive = function (url) {
        var $ = jj();
        var mk = mode();
        var d = conf() || {};
        // 后台首页不挂在菜单树里：仅清理侧栏选中，保留顶部一级菜单当前分组高亮
        if (mk !== 'side' && sameUrl(url, FA.url(d.home || '/admin/index/console'))) {
            $('#fa-menu .layui-this, #fa-sub-menu .layui-this').removeClass('layui-this');
            layout.crumb([]);
            return;
        }
        var path = findPath(menuTree(), url, []);
        $('#fa-menu .layui-this, #fa-top-menu .layui-this, #fa-sub-menu .layui-this').removeClass('layui-this');
        if (!path.length) {
            layout.crumb([]);
            return;
        }
        var top = path[0];
        var leaf = path[path.length - 1];

        if (mk === 'side_top' || mk === 'mixed') {
            switchGroup(top, true);
        } else if (mk === 'top') {
            $('#fa-top-menu li[data-id="' + (parseInt(leaf.id, 10) || 0) + '"]').addClass('layui-this');
        }

        if (mk === 'mixed') {
            $('#fa-sub-menu li[data-id="' + (parseInt(leaf.id, 10) || 0) + '"],'
                + '#fa-sub-menu dd[data-id="' + (parseInt(leaf.id, 10) || 0) + '"]').addClass('layui-this');
        }

        var id = parseInt(leaf.id, 10) || 0;
        var $leaf = $('#fa-menu [data-id="' + id + '"]');
        if ($leaf.length) {
            $leaf.addClass('layui-this');
            $leaf.parents('li.layui-nav-item, dd').addClass('layui-nav-itemed');
        }
        layout.crumb(path);
    };

    /* ============================ 顶栏交互 ============================ */

    /**
     * 折叠/展开侧边菜单（状态写入 fa_admin_pref.menu_collapse）
     * @param {boolean} [state] 省略则取反
     * @param {boolean} [silent] 为真时不提交后端
     * @returns {void}
     */
    layout.fold = function (state, silent) {
        var $ = jj();
        var on = (state === undefined) ? !$('body').hasClass('fa-menu-fold') : !!state;
        $('body').toggleClass('fa-menu-fold', on);
        $('#fa-fold').attr('title', on ? '展开菜单' : '折叠菜单');
        if (!silent) {
            FA.request.post('/' + FA.config.app + '/layout/save', {menu_collapse: on ? 1 : 0}, null, {
                loading: false,
                silent: true
            });
        }
    };

    /**
     * 内容区全屏
     * @param {boolean} [state]
     * @returns {void}
     */
    layout.fullscreen = function (state) {
        var $ = jj();
        var wrap = $('.fa-wrapper').first();
        if (!wrap.length) {
            return;
        }
        var on = (state === undefined) ? !wrap.hasClass('fa-fullscreen') : !!state;
        wrap.toggleClass('fa-fullscreen', on);
        $('#fa-fullscreen').attr('title', on ? '退出全屏' : '全屏');
        if (on) {
            if (document.documentElement.requestFullscreen && !document.fullscreenElement) {
                try {
                    document.documentElement.requestFullscreen();
                } catch (e) { /* 浏览器拒绝时仅使用 CSS 全屏 */ }
            }
        } else if (document.fullscreenElement && document.exitFullscreen) {
            try {
                document.exitFullscreen();
            } catch (e) { /* ignore */ }
        }
    };

    /**
     * 即时切换主题（只改 body class，CSS 变量自动生效，无需刷新）
     * fa-theme-* 为整体明暗主题（default 白天 / dark 黑夜），切换时同步到
     * 已打开的标签页与弹窗 iframe（它们各自是独立文档，需同步 body class）
     * @param {string} name
     * @param {string} prefix fa-theme- / fa-sidebar-
     * @returns {void}
     */
    layout.theme = function (name, prefix) {
        var body = jj()('body');
        var list = ['default', 'dark', 'blue', 'green', 'light'];
        name = trim(name);
        for (var i = 0; i < list.length; i++) {
            body.removeClass(prefix + list[i]);
        }
        if (name) {
            body.addClass(prefix + name);
        }
        // 整体明暗主题同步到已打开的 iframe（标签页 + 弹窗），无需刷新页面
        if (prefix === 'fa-theme-') {
            var frames = document.querySelectorAll('#fa-contents iframe, .layui-layer-iframe iframe');
            for (var j = 0; j < frames.length; j++) {
                try {
                    var doc = frames[j].contentDocument;
                    var fb = doc && doc.body;
                    if (!fb) {
                        continue;
                    }
                    for (var k = 0; k < list.length; k++) {
                        fb.classList.remove(prefix + list[k]);
                    }
                    if (name) {
                        fb.classList.add(prefix + name);
                    }
                } catch (e) { /* 跨域文档跳过 */ }
            }
        }
    };

    /**
     * 应用新的个人配置（布局设置页保存后由 iframe 调用顶层窗口）
     * @param {object} pref {layout,theme,sidebar_theme,menu_collapse,tab_mode}
     * @returns {void}
     */
    layout.applyPref = function (pref) {
        var d = conf();
        if (!d || !pref) {
            return;
        }
        var reload = false;
        if (pref.layout && pref.layout !== d.layout) {
            d.layout = pref.layout;
            d.mode = pref.layout;
            reload = true;
        }
        if (pref.tab_mode !== undefined && parseInt(pref.tab_mode, 10) !== parseInt(d.tab_mode, 10)) {
            d.tab_mode = parseInt(pref.tab_mode, 10);
            reload = true;
        }
        if (pref.theme) {
            d.theme = pref.theme;
            layout.theme(pref.theme, 'fa-theme-');
        }
        if (pref.sidebar_theme) {
            d.sidebar = pref.sidebar_theme;
            layout.theme(pref.sidebar_theme, 'fa-sidebar-');
        }
        if (pref.menu_collapse !== undefined) {
            d.collapse = parseInt(pref.menu_collapse, 10);
            layout.fold(d.collapse === 1, true);
        }
        if (reload) {
            layout.stash();
            FA.modal.msg('布局已切换，正在重绘界面', {icon: 1, time: 800});
            window.setTimeout(function () {
                window.location.reload();
            }, 600);
        }
    };

    /**
     * 锁定屏幕（跳转锁屏页，保留已打开标签）
     * @returns {void}
     */
    layout.lock = function () {
        layout.stash();
        window.location.href = '/' + FA.config.app + '/login/lock';
    };

    /**
     * 退出登录
     * @returns {void}
     */
    layout.logout = function () {
        var d = conf() || {};
        var url = d.logout || '/admin/login/logout';
        FA.modal.confirm('确定退出当前登录吗？', function () {
            var go = function () {
                layout.clearStash();
                try {
                    window.top.location.href = FA.url(url);
                } catch (e) {
                    window.location.href = FA.url(url);
                }
            };
            FA.request.get(url, {}, function (data) {
                url = (data && data.url) ? data.url : url;
                go();
            }, {silent: true, error: go});
        });
    };

    /**
     * 窄屏时侧栏覆盖在内容上，动态补齐遮罩层
     * @returns {void}
     */
    function ensureMask() {
        var $ = jj();
        if ($('#fa-main-mask').length || mode() === 'top') {
            return;
        }
        var main = $('.fa-main').first();
        if (main.length) {
            main.prepend('<div class="fa-main-mask" id="fa-main-mask"></div>');
        }
    }

    /* ============================ 事件绑定 ============================ */

    function bindMenu() {
        var $ = jj();
        var d = conf();
        if (d && d.csrf_token) {
            FA.config.csrf = d.csrf_token;
        }

        // 导航点击：叶子节点打开页面，一级目录切换分组
        $(document).on('click.faLayout', '#fa-menu a, #fa-top-menu a, #fa-sub-menu a', function () {
            var holder = $(this).parent();
            var id = parseInt(holder.attr('data-id'), 10) || 0;
            if (!id) {
                return;
            }
            if (holder.children('dl').length) {
                if (holder.parent().is('ul') && mode() === 'side_top') {
                    switchGroup(findById(topList(), id));
                } else {
                    // top / mixed 的横向菜单：点击展开或收起下级菜单
                    toggleDrop(holder);
                }
                return;
            }
            var url = trim(holder.attr('data-url'));
            if (!url) {
                return;
            }
            if (parseInt(holder.attr('data-target'), 10) === 1) {
                window.open(FA.url(url));
                return;
            }
            layout.openUrl(url, holder.attr('data-title'));
            closeDrop();
            if (window.innerWidth <= 1024) {
                $('body').removeClass('fa-mobile-mask');
            }
        });

        // 点击顶栏菜单以外的区域时收起下拉面板
        $(document).on('mousedown.faLayout', function (event) {
            if (!$(event.target).closest('#fa-top-menu, #fa-sub-menu').length) {
                closeDrop();
            }
        });

        // 焦点进入内容 iframe 时一并收起（iframe 内的点击不会冒泡到框架页）
        $(window).on('blur.faLayout', function () {
            if (document.activeElement && document.activeElement.tagName === 'IFRAME') {
                closeDrop();
            }
        });

        // 混合布局左侧图标栏
        $(document).on('click.faLayout', '#fa-rail-menu li', function () {
            var li = $(this);
            var menu = findById(topList(), parseInt(li.attr('data-id'), 10) || 0);
            if (!menu) {
                return;
            }
            switchGroup(menu);
            var children = menu.children || [];
            var url = trim(menu.url || '');
            if (!children.length && url) {
                if (parseInt(menu.target, 10) === 1) {
                    window.open(FA.url(url));
                } else {
                    layout.openUrl(url, menu.title);
                }
            }
        });

        // 标签条
        $('#fa-tabs').on('click.faLayout', '.fa-tab', function (event) {
            if ($(event.target).hasClass('fa-tab-close')) {
                layout.close($(this).attr('data-id'));
                return;
            }
            layout.activate($(this).attr('data-id'));
        });
        $('#fa-tabs').on('click.faLayout', '#fa-tab-actions i', function () {
            var act = $(this).attr('data-fa-tab');
            if (act === 'closeOther') {
                layout.closeOther(active);
            } else if (act === 'closeAll') {
                layout.closeAll();
            }
        });

        // 溢出标签下拉：展开被隐藏的标签列表（点击项切页，项内 × 关闭）
        $('#fa-tabs').on('click.faLayout', '#fa-tab-more', function (event) {
            event.stopPropagation();
            if (morePanel && jj()(morePanel).hasClass('fa-tab-more-on')) {
                hideMorePanel();
            } else {
                showMorePanel();
            }
        });
        $(document).on('click.faLayout', '#fa-tab-more-panel .fa-tab-more-item', function (event) {
            var id = $(this).attr('data-id');
            if ($(event.target).hasClass('fa-tab-more-close')) {
                event.stopPropagation();
                layout.close(id);
                return;
            }
            hideMorePanel();
            layout.activate(id);
        });
        $(document).on('mousedown.faLayout', function (event) {
            if (morePanel && jj()(morePanel).hasClass('fa-tab-more-on')
                && !$(event.target).closest('#fa-tab-more-panel, #fa-tab-more').length) {
                hideMorePanel();
            }
        });
        $('#fa-tabs').on('scroll.faLayout', queueMore);
        $(window).on('resize.faLayout', queueMore);
    }

    /**
     * 顶栏站内消息提醒（未读数角标 / 最近未读列表 / 全部已读）
     * 数据来源：GET /{app}/message/unread
     * @returns {void}
     */
    function bindMessage() {
        var $ = jj();
        var box = $('#fa-message');
        if (!box.length) {
            return;
        }
        var base = '/' + FA.config.app + '/message';
        var list = box.find('.fa-message-list');
        var busy = false;

        function refresh() {
            if (busy) {
                return;
            }
            busy = true;
            FA.request.get(base + '/unread', {}, function (data) {
                busy = false;
                var count = parseInt(data && data.count, 10) || 0;
                var badge = box.find('.fa-message-badge');
                if (count > 0) {
                    badge.text(count > 99 ? '99+' : count).show();
                } else {
                    badge.hide();
                }
                var html = '';
                var items = (data && data.list) || [];
                for (var i = 0; i < items.length; i++) {
                    html += '<li class="fa-message-item"><a href="javascript:;"'
                        + ' data-fa-message-open="' + (parseInt(items[i].id, 10) || 0) + '"'
                        + ' data-fa-message-title="' + esc(items[i].title || '消息详情') + '">'
                        + '<div class="fa-message-item-title">' + esc(items[i].title || '') + '</div>'
                        + '<div class="fa-message-item-meta">' + esc(items[i].type_text || '')
                        + '<em>' + esc(items[i].time_text || '') + '</em></div></a></li>';
                }
                list.html(html || '<li class="fa-message-empty">暂无未读消息</li>');
            }, {
                silent: true,
                error: function () {
                    busy = false;
                }
            });
        }

        function hide() {
            box.removeClass('fa-message-on');
        }

        // 展开/收起面板
        box.on('click.faLayout', '.fa-message-trigger', function (event) {
            event.stopPropagation();
            var on = !box.hasClass('fa-message-on');
            box.toggleClass('fa-message-on', on);
            if (on) {
                refresh();
            }
        });
        $(document).on('mousedown.faLayout', function (event) {
            if (!$(event.target).closest('#fa-message').length) {
                hide();
            }
        });

        // 全部已读
        box.on('click.faLayout', '.fa-message-readall', function (event) {
            event.stopPropagation();
            FA.request.post(base + '/read_all', {}, function (data, res) {
                FA.modal.msg(res.msg || '已全部标记为已读', {icon: 1});
                refresh();
            });
        });

        // 点击未读条目：标记已读并在弹层中打开详情
        box.on('click.faLayout', '[data-fa-message-open]', function () {
            var id = parseInt($(this).attr('data-fa-message-open'), 10) || 0;
            if (!id) {
                return;
            }
            var title = trim($(this).attr('data-fa-message-title')) || '消息详情';
            hide();
            FA.request.post(base + '/read', {ids: [id]}, null, {silent: true, loading: false});
            FA.modal.open(base + '/detail?id=' + id, title, {
                area: ['720px', '80%'],
                end: refresh
            });
            refresh();
        });

        // 查看全部消息
        box.on('click.faLayout', '[data-fa-message-all]', function () {
            hide();
            layout.openUrl(base + '/index', '我的消息');
        });

        refresh();
        window.setInterval(refresh, 60000);
    }

    function bindTools() {
        var $ = jj();

        $('#fa-fold').on('click.faLayout', function () {
            layout.fold();
        });

        // 顶栏工具：回到后台首页
        $('#fa-home-tool').on('click.faLayout', function () {
            if (tabOf('home')) {
                layout.activate('home');
                return;
            }
            layout.openUrl((conf() || {}).home || '/admin/index/console', '后台首页');
        });

        // 白天/黑夜切换胶囊（即时生效并写入个人偏好，已打开的页面同步换色）
        $('#fa-theme-toggle').on('click.faLayout', function () {
            var d = conf() || {};
            var next = trim(d.theme) === 'dark' ? 'default' : 'dark';
            d.theme = next;
            layout.theme(next, 'fa-theme-');
            $(this).attr('title', next === 'dark' ? '切换到白天模式' : '切换到夜晚模式');
            FA.request.post('/' + FA.config.app + '/layout/save', {theme: next}, null, {
                loading: false,
                silent: true
            });
        });

        $('#fa-refresh').on('click.faLayout', function () {
            layout.refresh();
        });
        $('#fa-fullscreen').on('click.faLayout', function () {
            layout.fullscreen();
        });
        $('#fa-layout-setting').on('click.faLayout', function () {
            layout.openUrl('/' + FA.config.app + '/layout/index', '布局设置');
        });

        // 用户下拉
        $('#fa-user .fa-user-trigger').on('click.faLayout', function (event) {
            event.stopPropagation();
            $('#fa-user').toggleClass('fa-user-on');
        });
        // 点击菜单项后收起下拉
        $('#fa-user .layui-nav-child').on('click.faLayout', 'dd a', function () {
            $('#fa-user').removeClass('fa-user-on');
        });
        // 仅点击下拉外部才关闭：若 mousedown 就直接隐藏，click 永远落不到菜单项上（点击无反应）
        $(document).on('mousedown.faLayout', function (event) {
            if (!$(event.target).closest('#fa-user').length) {
                $('#fa-user').removeClass('fa-user-on');
            }
        });
        $(document).on('click.faLayout', '#fa-logout', function () {
            layout.logout();
        });
        $(document).on('click.faLayout', '[data-fa-lock]', function (event) {
            event.preventDefault();
            layout.lock();
        });

        // 移动端遮罩
        $(document).on('click.faLayout', '#fa-main-mask', function () {
            $('body').removeClass('fa-mobile-mask');
        });
        $(window).on('resize.faLayout', function () {
            if (window.innerWidth > 1024) {
                $('body').removeClass('fa-mobile-mask');
            }
        });
        $(window).on('beforeunload.faLayout', function () {
            layout.stash();
        });
        $(document).on('fullscreenchange.faLayout', function () {
            if (!document.fullscreenElement) {
                $('.fa-wrapper').first().removeClass('fa-fullscreen');
            }
        });

        // 站内消息提醒（顶栏铃铛）
        bindMessage();
    }

    /* ============================ 启动 ============================ */

    /**
     * 是否运行在后台框架页
     * @returns {boolean}
     */
    layout.isOpen = function () {
        return inited && jj()('#fa-contents').length > 0;
    };

    layout.mode = mode;
    layout.menus = menuTree;
    layout.topMenus = topList;
    layout.group = function () {
        return findById(topList(), groupId);
    };

    /**
     * 初始化框架页
     * @returns {boolean}
     */
    layout.init = function () {
        var $ = jj();
        var d = conf();
        if (!d || !$('#fa-contents').length) {
            return false;
        }
        inited = true;
        tabMax = parseInt(d.tab_max, 10) || 10;
        active = 'home';

        if (parseInt(d.collapse, 10) === 1) {
            $('body').addClass('fa-menu-fold');
            $('#fa-fold').attr('title', '展开菜单');
        }
        ensureMask();
        bindMenu();
        bindTools();

        var mk = mode();
        var menus = menuTree();
        var tops = topList();

        if (mk === 'side') {
            layout.renderSide(menus);
            groupId = tops.length ? (parseInt(tops[0].id, 10) || 0) : 0;
        } else if (mk === 'top') {
            layout.renderTop(tops);
            groupId = tops.length ? (parseInt(tops[0].id, 10) || 0) : 0;
        } else {
            layout.renderTop(tops);
            groupId = tops.length ? (parseInt(tops[0].id, 10) || 0) : 0;
            // 默认高亮第一个一级菜单（后台首页标签激活时保持该分组选中）
            if (groupId) {
                $('#fa-top-menu > li[data-id="' + groupId + '"]').addClass('layui-this');
            }
            if (mk === 'mixed') {
                layout.renderRail(tops);
                layout.renderSub(tops.length ? (tops[0].children || []) : []);
            } else {
                layout.renderSide(tops.length
                    ? ((tops[0].children && tops[0].children.length) ? tops[0].children : [tops[0]])
                    : []);
            }
        }

        // 标签页外观：布局设置关闭「标签页圆角」时使用直角
        if (parseInt(d.tab_radius, 10) === 0) {
            $('#fa-tabs').addClass('fa-tabs-flat');
        }

        // 恢复上次打开的标签（布局切换后保持现场）
        var keep = takeStash();
        if (keep && keep.list && keep.list.length > 1) {
            rebuild(keep.list, keep.active);
        } else {
            tabs = [tabOf('home') || homeTab()];
            renderTabs();
            layout.activate('home');
        }

        FA.auth.apply($('#fa-menu, #fa-top-menu, #fa-sub-menu, #fa-rail-menu'));
        return true;
    };

    FA.layout = layout;
    return layout;
});
