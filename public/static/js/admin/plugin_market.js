/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 插件市场页面脚本
 | 覆盖动作：index（市场列表）、licenses（我的授权）
 | 后端契约：
 |   GET  /admin/plugin_market/index     分页列表（keyword/category）
 |   GET  /admin/plugin_market/detail    插件详情（code）
 |   POST /admin/plugin_market/order     创建订单（code/version）
 |   POST /admin/plugin_market/pay       发起支付（order_id/channel）
 |   POST /admin/plugin_market/install   下载并安装/升级（code/version）
 |   GET  /admin/plugin_market/licenses  我的授权
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/plugin_market';

    /**
     * 键值表格 HTML
     * @param {Array} pairs [[value, label]]
     * @returns {string}
     */
    function infoTable(pairs) {
        var html = '<table class="layui-table fa-info-table"><tbody>';
        pairs.forEach(function (pair) {
            var value = pair[0];
            if (value === null || value === undefined || value === '') {
                value = '-';
            }
            html += '<tr><th>' + FA.util.escape(pair[1]) + '</th><td>' + FA.util.escape(value) + '</td></tr>';
        });
        return html + '</tbody></table>';
    }

    /**
     * 价格展示
     * @param {object} row
     * @returns {void}
     */
    function showDetail(row) {
        FA.request.get(base + '/detail', {code: row.code}, function (data) {
            var price = data.price || {};
            var versions = data.versions || [];
            var html = infoTable([
                [data.name, '插件名称'],
                [data.code, '插件标识'],
                [data.description, '描述'],
                [data.latest_version || row.latest_version, '最新版本'],
                [(data.license === 'free' ? '免费' : ((price.currency || 'CNY') + ' ' + (price.amount || 0))), '价格'],
                [data.licensed ? '已授权' : '未授权', '授权状态'],
                [data.requires && data.requires.freeadmin_plugin, '要求插件版'],
                [data.author && data.author.name, '作者']
            ]);

            if (versions.length) {
                html += '<fieldset class="layui-elem-field layui-field-title"><legend>版本历史</legend></fieldset>'
                    + '<table class="layui-table"><thead><tr><th>版本</th><th>发布时间</th><th>更新说明</th></tr></thead><tbody>';
                versions.forEach(function (item) {
                    var changelog = (item.changelog || []).join('；');
                    html += '<tr><td>' + FA.util.escape(item.version || '')
                        + '</td><td>' + FA.util.escape(item.released_at || '')
                        + '</td><td>' + FA.util.escape(changelog || '-') + '</td></tr>';
                });
                html += '</tbody></table>';
            }

            FA.modal.page('插件详情 - ' + (data.name || row.name), html, {area: ['760px', '80%']});
        });
    }

    /**
     * 安装/升级
     * @param {object} row
     * @returns {void}
     */
    function install(row) {
        var version = row.latest_version || '';
        FA.modal.confirm('确认下载并' + (Number(row.installed) ? '升级' : '安装') + '插件「' + row.name + '」？', function () {
            FA.request.post(base + '/install', {code: row.code, version: version}, function (data, res) {
                FA.modal.success(res.msg || '操作成功', function () {
                    FA.table.reload(null, 1);
                });
            }, {loading: true});
        });
    }

    /**
     * 购买（创建订单 + 发起支付）
     * @param {object} row
     * @returns {void}
     */
    function buy(row) {
        FA.modal.prompt({
            title: '购买插件「' + row.name + '」',
            fields: [{
                name: 'channel',
                label: '支付方式',
                type: 'radio',
                options: [
                    {value: 'alipay', label: '支付宝'},
                    {value: 'wechat', label: '微信支付'}
                ]
            }],
            onSubmit: function (data, close) {
                FA.request.post(base + '/order', {
                    code: row.code,
                    version: row.latest_version || ''
                }, function (order) {
                    var orderId = order.id || order.order_id || '';
                    if (!orderId) {
                        FA.modal.error('订单创建失败：未返回订单号');
                        return;
                    }
                    FA.request.post(base + '/pay', {order_id: orderId, channel: data.channel}, function (pay) {
                        close();
                        FA.modal.page('支付订单 ' + orderId,
                            '<p class="layui-word-aux">支付完成后回到本页点击「安装」即可下载插件包。</p>'
                            + '<pre class="fa-code-block" style="white-space:pre-wrap;">'
                            + FA.util.escape(JSON.stringify(pay, null, 2)) + '</pre>',
                            {area: ['640px', '60%']});
                    }, {loading: true});
                }, {loading: true});
            }
        });
    }

    function renderList() {
        FA.table.tool('buy', {
            text: '购买',
            className: 'layui-btn-warm',
            icon: 'layui-icon-cart',
            auth: FA.config.app + '/plugin_market/order',
            handler: function (row) {
                buy(row);
            }
        });
        FA.table.tool('install', {
            text: '安装',
            className: 'layui-btn-normal',
            icon: 'layui-icon-download-circle',
            auth: FA.config.app + '/plugin_market/install',
            handler: function (row) {
                install(row);
            }
        });

        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            title: '插件市场',
            pk: 'code',
            titleField: 'name',
            cols: [
                {field: 'name', title: '插件名称', width: 170, cut: 20},
                {field: 'code', title: '插件标识', width: 160},
                {field: 'description', title: '描述', minWidth: 240, cut: 40},
                {field: 'price_text', title: '价格', width: 110, align: 'center'},
                {
                    field: 'licensed_text', title: '授权', width: 90, align: 'center',
                    tag: true, colors: {'已授权': 'layui-bg-green', '未授权': 'layui-bg-gray'}
                },
                {
                    field: 'installed', title: '本地', width: 90, align: 'center',
                    templet: function (row) {
                        return Number(row.installed) ? '<span class="layui-badge layui-bg-green">已安装</span>'
                            : '<span class="layui-badge layui-bg-gray">未安装</span>';
                    }
                },
                {field: 'latest_version', title: '最新版本', width: 100, align: 'center'}
            ],
            operate: ['detail', 'buy', 'install'],
            operateWidth: 220,
            ops: {
                detail: function (ctx) {
                    showDetail(ctx.row);
                }
            }
        });
    }

    function renderLicenses() {
        FA.table.render({
            elem: '#table',
            url: base + '/licenses',
            title: '我的授权',
            pk: 'id',
            cols: [
                {field: 'plugin_code', title: '插件标识', width: 180},
                {field: 'site_id', title: '站点 site_id', width: 200},
                {field: 'type_text', title: '授权类型', width: 110, align: 'center'},
                {
                    field: 'status_text', title: '状态', width: 100, align: 'center',
                    tag: true, colors: {'active': 'layui-bg-green', 'expired': 'layui-bg-gray', 'revoked': 'layui-bg-red'}
                },
                {field: 'expires_text', title: '到期时间', width: 180}
            ]
        });
    }

    if (FA.config.action === 'licenses') {
        renderLicenses();
    } else {
        renderList();
    }

    return {base: base};
});
