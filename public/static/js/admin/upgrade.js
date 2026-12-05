/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 系统升级页面脚本
 | 后端契约：
 |   POST /admin/upgrade/check     检查更新（返回 manifest）
 |   POST /admin/upgrade/save      保存站点绑定（密钥加密入库）
 |   POST /admin/upgrade/run       执行升级（下载/校验/备份/替换/迁移/失败回滚）
 |   POST /admin/upgrade/rollback  按最近备份回滚
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.request', 'fa.modal'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/upgrade';

    /**
     * 读取绑定表单字段
     * @param {string} name
     * @returns {string}
     */
    function formValue(name) {
        var el = document.querySelector('#bind-form [name="' + name + '"]');
        return el ? String(el.value || '').trim() : '';
    }

    /**
     * 字节数格式化
     * @param {number} size
     * @returns {string}
     */
    function fmtSize(size) {
        var n = Number(size) || 0;
        if (n <= 0) {
            return '-';
        }
        if (n < 1024) {
            return n + ' B';
        }
        if (n < 1024 * 1024) {
            return (n / 1024).toFixed(1) + ' KB';
        }
        return (n / 1024 / 1024).toFixed(2) + ' MB';
    }

    /**
     * 保存站点绑定
     * @returns {void}
     */
    function bindSave() {
        var btn = document.getElementById('btn-save');
        if (!btn) {
            return;
        }
        btn.addEventListener('click', function () {
            FA.request.post(base + '/save', {
                site_id: formValue('site_id'),
                site_secret: formValue('site_secret'),
                hmac_secret: formValue('hmac_secret'),
                channel: formValue('channel')
            }, function (data, res) {
                FA.modal.success(res.msg || '已保存', function () {
                    window.location.reload();
                });
            }, {loading: true});
        });
    }

    /**
     * 绑定「立即升级」按钮（检查更新后动态生成）
     * @returns {void}
     */
    function bindUpgrade() {
        var btn = document.getElementById('btn-upgrade');
        if (!btn) {
            return;
        }
        btn.addEventListener('click', function () {
            FA.modal.confirm('升级将下载安装包、备份并替换程序文件，可能执行数据库迁移。确定继续？', function () {
                FA.request.post(base + '/run', {}, function (data, res) {
                    FA.modal.success(res.msg || '升级完成', function () {
                        window.location.reload();
                    });
                }, {loading: true, loadingText: '正在升级，请勿关闭页面…'});
            });
        });
    }

    /**
     * 渲染更新内容列表（changelog 行）
     * @param {Array} lines
     * @returns {string}
     */
    function renderChangelog(lines) {
        var items = [];
        (lines || []).forEach(function (line) {
            var text = String(line == null ? '' : line).replace(/^\s*(?:[-*+]|\d+\.)\s+/, '').trim();
            if (text !== '') {
                items.push('<li>' + FA.util.escape(text) + '</li>');
            }
        });
        if (!items.length) {
            return '';
        }
        return '<p><b>更新内容</b></p><ul style="margin:6px 0 12px 20px;line-height:1.9">' + items.join('') + '</ul>';
    }

    /**
     * 渲染升级 / 忽略操作按钮
     * @param {object} m manifest
     * @param {boolean} ignored 是否已忽略
     * @returns {string}
     */
    function renderActions(m, ignored) {
        var html = '<button type="button" class="layui-btn layui-btn-danger" id="btn-upgrade">'
            + '<i class="layui-icon layui-icon-upward"></i> 立即升级到 v' + FA.util.escape(m.version) + '</button>';
        if (ignored) {
            html += ' <button type="button" class="layui-btn layui-btn-primary" data-unignore data-auth="admin/upgrade/unignore">恢复提醒</button>';
        } else if (!m.forced) {
            html += ' <button type="button" class="layui-btn layui-btn-primary" id="btn-ignore" data-version="'
                + FA.util.escape(m.version) + '" data-auth="admin/upgrade/ignore">暂时忽略此版本</button>';
        }
        return html;
    }

    /**
     * 渲染检测结果（当前版本 / 新版本更新内容 / 升级或忽略）
     * @param {object} m manifest
     * @returns {void}
     */
    function renderCheck(m) {
        var box = document.getElementById('check-result');
        if (!box) {
            return;
        }
        if (!m || !m.version) {
            box.innerHTML = '<span class="layui-word-aux">未获取到版本信息</span>';
            return;
        }

        var current = FA.util.escape(m.current_version || '');
        var latest = FA.util.escape(m.version || '');
        var head = '';
        var body = '';

        if (m.ignored && !m.forced) {
            head = '<span class="layui-badge layui-bg-orange">已忽略</span> v' + latest + ' 的更新提醒';
            body = '<p class="layui-word-aux">当前版本 ' + current
                + '。忽略仅针对该版本，出现更高版本时会再次提醒；也可直接升级。</p>'
                + renderChangelog(m.changelog)
                + renderActions(m, true);
        } else if (!m.has_update) {
            head = '<span class="layui-badge layui-bg-green">已是最新版本</span>';
            body = '<p class="layui-word-aux" style="margin:0">当前 ' + current + '，云端最新 ' + latest + '。'
                + (m.released_at ? '发布时间：' + FA.util.escape(m.released_at) + '。' : '') + '</p>';
        } else {
            head = '发现新版本 <b>v' + latest + '</b> <span class="layui-word-aux">（当前 ' + current + '）</span>'
                + (m.forced ? ' <span class="layui-badge">强制更新</span>' : '');
            var pkg = m.package || {};
            body = renderChangelog(m.changelog)
                + '<p class="layui-word-aux">安装包：' + FA.util.escape(pkg.format || 'zip')
                + ' / ' + fmtSize(pkg.size)
                + ' / sha256 ' + FA.util.escape(String(pkg.sha256 || '').slice(0, 16)) + '…</p>'
                + '<p class="layui-word-aux">最低 PHP：' + FA.util.escape(m.min_php || '不限')
                + ' ｜ 发布时间：' + FA.util.escape(m.released_at || '-') + '</p>'
                + (m.rollback_note ? '<p class="layui-word-aux">回滚提示：' + FA.util.escape(m.rollback_note) + '</p>' : '')
                + renderActions(m, false);
        }

        box.innerHTML = '<div class="layui-card"><div class="layui-card-header">' + head + '</div>'
            + '<div class="layui-card-body">' + body + '</div></div>';
        bindUpgrade();
        bindIgnore();
        bindUnignore();
    }

    /**
     * 渲染检测失败提示（页面内展示，不弹窗）
     * @param {object} res
     * @returns {void}
     */
    function renderCheckError(res) {
        var box = document.getElementById('check-result');
        if (!box) {
            return;
        }
        var msg = res && res.msg ? res.msg : '检测失败，请稍后重试';
        box.innerHTML = '<div style="padding:9px 12px;border:1px solid #fde68a;background:#fffbeb;color:#b45309;font-size:13px">'
            + FA.util.escape(msg) + '（请先完成站点绑定或检查网络）</div>';
    }

    /**
     * 检查更新（进入页面自动执行，也可手动重新检测）
     * @returns {void}
     */
    function doCheck() {
        var box = document.getElementById('check-result');
        if (box) {
            box.innerHTML = '<span class="layui-word-aux">正在从云服务检测更新…</span>';
        }
        FA.request.post(base + '/check', {}, function (data) {
            renderCheck(data);
        }, {loading: false, silent: true, error: renderCheckError});
    }

    /**
     * 暂时忽略指定版本
     * @returns {void}
     */
    function bindIgnore() {
        var btn = document.getElementById('btn-ignore');
        if (!btn) {
            return;
        }
        btn.addEventListener('click', function () {
            var version = btn.getAttribute('data-version') || '';
            FA.modal.confirm('确定暂时忽略 v' + version + ' 的更新提醒？出现更高版本时会再次提醒。', function () {
                FA.request.post(base + '/ignore', {version: version}, function (data, res) {
                    FA.modal.success(res.msg || '已忽略该版本', function () {
                        window.location.reload();
                    });
                }, {loading: true});
            });
        });
    }

    /**
     * 恢复更新提醒（静态行 + 检测结果卡片共用）
     * @returns {void}
     */
    function bindUnignore() {
        var btns = document.querySelectorAll('[data-unignore]');
        Array.prototype.forEach.call(btns, function (btn) {
            if (btn.getAttribute('data-bound') === '1') {
                return;
            }
            btn.setAttribute('data-bound', '1');
            btn.addEventListener('click', function () {
                FA.request.post(base + '/unignore', {}, function (data, res) {
                    FA.modal.success(res.msg || '已恢复更新提醒', function () {
                        window.location.reload();
                    });
                }, {loading: true});
            });
        });
    }

    /**
     * 检查更新按钮
     * @returns {void}
     */
    function bindCheck() {
        var btn = document.getElementById('btn-check');
        if (!btn) {
            return;
        }
        btn.addEventListener('click', doCheck);
    }

    /**
     * 回滚按钮（每行备份一个）
     * @returns {void}
     */
    function bindRollback() {
        var btns = document.querySelectorAll('[data-rollback]');
        Array.prototype.forEach.call(btns, function (btn) {
            btn.addEventListener('click', function () {
                var dir = btn.getAttribute('data-rollback') || '';
                FA.modal.confirm('确定按备份「' + dir + '」回滚？将恢复升级前的程序文件。', function () {
                    FA.request.post(base + '/rollback', {}, function (data, res) {
                        FA.modal.success(res.msg || '回滚完成', function () {
                            window.location.reload();
                        });
                    }, {loading: true, loadingText: '正在回滚…'});
                });
            });
        });
    }

    if (FA.config.action === 'index') {
        bindSave();
        bindCheck();
        bindRollback();
        bindUnignore();
        doCheck();
    }

    return {base: base};
});
