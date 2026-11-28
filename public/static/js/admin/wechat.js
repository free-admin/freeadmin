/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 公众号 / 小程序管理页面脚本
 | 覆盖动作：index（账号列表）、add/edit（账号表单）、menu（自定义菜单）、api（接口调试）
 | 后端契约：
 |   GET  /admin/wechat/index       分页列表（keyword/type/status）
 |   POST /admin/wechat/add|edit    新增/编辑（appsecret 留空不修改）
 |   POST /admin/wechat/delete      ids[]
 |   POST /admin/wechat/status      ids[]/status（FA.table 状态开关自动调用）
 |   POST /admin/wechat/test        id（强制刷新 access_token / jsapi_ticket）
 |   POST /admin/wechat/sync_fans   id（同步公众号粉丝）
 |   GET|POST /admin/wechat/menu    查看 / 发布 / 删除自定义菜单
 |   GET|POST /admin/wechat/api     通用接口调试
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/wechat';

    /** 行操作按钮（必须先在 FA.table.tool 注册，操作列才会渲染） */
    function registerTools() {
        FA.table.tool('test', {text: '检测', className: 'layui-btn-primary', icon: 'layui-icon-refresh-3'});
        FA.table.tool('sync_fans', {text: '粉丝', className: 'layui-btn-normal', icon: 'layui-icon-refresh'});
        FA.table.tool('menu', {text: '菜单', className: 'layui-btn-warm', icon: 'layui-icon-list'});
        FA.table.tool('api', {text: '调试', className: 'layui-btn-primary', icon: 'layui-icon-console'});
    }

    /**
     * 账号列表
     * @returns {void}
     */
    function renderList() {
        registerTools();
        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '微信账号',
            pk: 'id',
            titleField: 'name',
            cols: [
                {type: 'checkbox', fixed: 'left'},
                {field: 'id', title: 'ID', width: 70},
                {field: 'name', title: '账号名称', minWidth: 170},
                {
                    field: 'type_text', title: '类型', width: 85, align: 'center', tag: true,
                    options: {'公众号': '公众号', '小程序': '小程序'},
                    colors: {'公众号': 'layui-bg-green', '小程序': 'layui-bg-blue'}
                },
                {field: 'account_type_text', title: '形态', width: 90, align: 'center'},
                {field: 'verify_type_text', title: '主体', width: 85, align: 'center'},
                {field: 'appid', title: 'AppID', minWidth: 190, cut: 24},
                {
                    field: 'appsecret_set', title: '密钥', width: 90, align: 'center', tag: true,
                    options: {1: '已配置', 0: '未配置'},
                    colors: {1: 'layui-bg-green', 0: 'layui-bg-orange'}
                },
                {field: 'fans_count', title: '粉丝', width: 80, align: 'center'},
                {
                    field: 'status', title: '状态', width: 95, align: 'center',
                    switch: true, options: {1: '启用', 0: '停用'}
                },
                {field: 'create_text', title: '创建时间', width: 165}
            ],
            operate: ['edit', 'test', 'sync_fans', 'menu', 'api', 'delete'],
            operateWidth: 430,
            ops: {
                test: function (ctx) {
                    FA.request.post(base + '/test', {id: ctx.id}, function (data, res) {
                        FA.modal.success(res.msg || '连接成功');
                    });
                },
                sync_fans: function (ctx) {
                    if (ctx.row.type !== 'official') {
                        FA.modal.msg('仅公众号支持同步粉丝', {icon: 0});
                        return;
                    }
                    FA.modal.confirm('将从微信拉取【' + (ctx.row.name || ctx.id) + '】的粉丝资料并写入本地，确认继续？', function () {
                        FA.request.post(base + '/sync_fans', {id: ctx.id}, function (data, res) {
                            FA.modal.success(res.msg || '同步完成', function () {
                                FA.table.reload();
                            });
                        });
                    });
                },
                menu: function (ctx) {
                    if (ctx.row.type !== 'official') {
                        FA.modal.msg('仅公众号支持自定义菜单', {icon: 0});
                        return;
                    }
                    FA.modal.open(base + '/menu?id=' + ctx.id, '自定义菜单 - ' + ctx.row.name, {area: ['880px', '86%']});
                },
                api: function (ctx) {
                    FA.modal.open(base + '/api?id=' + ctx.id, '接口调试 - ' + ctx.row.name, {area: ['940px', '88%']});
                }
            }
        });
    }

    /**
     * 表单页：按「账号类型」显隐公众号专属字段
     * @returns {void}
     */
    function bindShowWhen() {
        var $ = FA.$;
        var form = $('#fa-form');
        var items = form.find('[data-show-when]');
        if (!items.length) {
            return;
        }

        /**
         * 读取控制字段当前值
         * @param {string} name
         * @returns {string}
         */
        function currentValue(name) {
            var ctrl = form.find('[name="' + name + '"]');
            return ctrl.length ? String(ctrl.val() || '') : '';
        }

        /**
         * 按规则刷新显隐
         * @returns {void}
         */
        function refresh() {
            items.each(function () {
                var el = $(this);
                var rule = String(el.attr('data-show-when') || '').split(':');
                var show = rule.length === 2
                    ? rule[1].split(',').indexOf(currentValue(rule[0])) !== -1
                    : true;
                el.toggle(show);
            });
        }

        refresh();
        FA.layui.form.on('select(fa-type)', refresh);
        form.on('change', 'select', refresh);
        $(document).on('click', '.layui-form-select dd', function () {
            window.setTimeout(refresh, 0);
        });
    }

    /**
     * 自定义菜单页
     * @returns {void}
     */
    function renderMenu() {
        var $ = FA.$;
        var accountId = $('#menu-account-id').val();

        $('#menu-publish').on('click', function () {
            var raw = String($('#menu-json').val() || '').trim();
            var parsed;
            try {
                parsed = JSON.parse(raw);
            } catch (e) {
                FA.modal.msg('JSON 格式错误：' + e.message, {icon: 2});
                return;
            }
            if (!parsed || !(parsed.button instanceof Array)) {
                FA.modal.msg('菜单 JSON 必须包含 button 数组', {icon: 2});
                return;
            }
            FA.modal.confirm('发布后将覆盖公众号当前的自定义菜单，确认继续？', function () {
                FA.request.post(base + '/menu', {op: 'save', id: accountId, menu: raw}, function (data, res) {
                    FA.modal.success(res.msg || '菜单已发布');
                });
            });
        });

        $('#menu-delete').on('click', function () {
            FA.modal.confirm('删除后公众号将停用自定义菜单，确认继续？', function () {
                FA.request.post(base + '/menu', {op: 'delete', id: accountId}, function (data, res) {
                    FA.modal.success(res.msg || '菜单已删除', function () {
                        $('#menu-json').val('{\n    "button": []\n}');
                    });
                });
            });
        });

        $('#menu-reload').on('click', function () {
            window.location.reload();
        });
    }

    /** 常用接口预设（路径 / Query / Body） */
    var API_PRESETS = {
        user_list: {path: '/cgi-bin/user/get', query: '{}', data: ''},
        user_info: {path: '/cgi-bin/user/info', query: '{"openid":"请替换为粉丝OpenID"}', data: ''},
        tags: {path: '/cgi-bin/tags/get', query: '{}', data: ''},
        templates: {path: '/cgi-bin/template/get_all_private_template', query: '{}', data: ''},
        menu_get: {path: '/cgi-bin/menu/get', query: '{}', data: ''},
        material_count: {path: '/cgi-bin/material/get_materialcount', query: '{}', data: ''},
        draft_list: {path: '/cgi-bin/draft/batchget', query: '{}', data: '{"offset":0,"count":10,"no_content":1}'},
        qrcode: {
            path: '/cgi-bin/qrcode/create',
            query: '{}',
            data: '{"action_name":"QR_STR_SCENE","action_info":{"scene":{"scene_str":"test"}}}'
        },
        newtmpl: {path: '/wxaapi/newtmpl/gettemplate', query: '{}', data: ''}
    };

    /**
     * 接口调试页
     * @returns {void}
     */
    function renderApi() {
        var $ = FA.$;

        $('#api-presets').on('click', '[data-preset]', function () {
            var preset = API_PRESETS[$(this).attr('data-preset')];
            if (!preset) {
                return;
            }
            $('#api-path').val(preset.path);
            $('#api-query').val(preset.query);
            $('#api-data').val(preset.data);
        });

        $('#api-send').on('click', function () {
            var accountId = String($('#api-account').val() || '');
            var path = String($('#api-path').val() || '').trim();
            if (accountId === '') {
                FA.modal.msg('请选择调试账号', {icon: 0});
                return;
            }
            if (path === '' || path.charAt(0) !== '/') {
                FA.modal.msg('接口路径必须以 / 开头，例如 /cgi-bin/user/get', {icon: 2});
                return;
            }
            var query = String($('#api-query').val() || '').trim();
            var data = String($('#api-data').val() || '').trim();
            if (query !== '') {
                try {
                    JSON.parse(query);
                } catch (e) {
                    FA.modal.msg('Query JSON 格式错误：' + e.message, {icon: 2});
                    return;
                }
            }
            if (data !== '') {
                try {
                    JSON.parse(data);
                } catch (e) {
                    FA.modal.msg('Body JSON 格式错误：' + e.message, {icon: 2});
                    return;
                }
            }

            $('#api-tip').text('请求中…');
            FA.request.post(base + '/api', {
                account_id: accountId,
                path: path,
                query: query === '' ? '{}' : query,
                data: data
            }, function (resData, res) {
                $('#api-tip').text('调用成功');
                $('#api-result').text(JSON.stringify(resData, null, 2));
                FA.modal.msg(res.msg || '接口调用成功', {icon: 1, time: 1200});
            }, {
                error: function (res) {
                    $('#api-tip').text('调用失败');
                    $('#api-result').text(String(res && res.msg ? res.msg : '请求失败'));
                }
            });
        });
    }

    var action = FA.config.action;
    if (action === 'add' || action === 'edit') {
        bindShowWhen();
        FA.form.submit({url: base + '/' + action});
    } else if (action === 'menu') {
        renderMenu();
    } else if (action === 'api') {
        renderApi();
    } else {
        renderList();
    }

    return {base: base};
});