/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 权限节点页面脚本
 | 覆盖动作：index（节点列表 + 扫描同步）、edit（编辑节点）
 | 后端契约（动作名逐字匹配）：
 |   GET  /admin/node/index      分页列表（keyword/app/module/status）
 |   POST /admin/node/scan       app（* 表示全部）、clean（1=强制重扫）→ {add,update,disable}
 |   POST /admin/node/edit       id + title/module/status
 |   POST /admin/node/delete     ids[]
 |   POST /admin/node/status     ids[] + status
 | 节点由 #[AuthNode] 注解扫描生成，后台不提供新增入口
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/node';

    /**
     * 扫描范围下拉：复用列表页的“所属应用”下拉数据
     * @returns {Array} [{value,label}]
     */
    function appOptions() {
        var $ = FA.$;
        var out = [{value: '*', label: '全部应用'}];
        $('#search-form').find('select[name="app"] option').each(function () {
            var el = $(this);
            var value = el.val();
            if (value !== '') {
                out.push({value: value, label: el.text()});
            }
        });
        return out;
    }

    /* ---------------------------- 列表 ---------------------------- */

    /**
     * 从地址栏回填所属应用筛选
     * 总后台应用目录下的「权限节点」入口会带 ?app=，打开后自动锁定该应用
     * @returns {string}
     */
    function prefillApp() {
        var app = FA.util.query('app') || '';
        if (!app) {
            return '';
        }
        var select = FA.$('#search-form').find('select[name="app"]');
        if (select.length) {
            select.val(app);
            FA.form.render('#search-form', 'select');
        }
        return app;
    }

    function renderList() {
        var initApp = prefillApp();
        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            where: initApp ? {app: initApp} : {},
            title: '节点',
            pk: 'id',
            titleField: 'title',
            statusAuth: 'admin/node/status',
            cols: [
                {type: 'checkbox'},
                {field: 'id', title: 'ID', width: 80},
                {field: 'title', title: '节点名称', minWidth: 150},
                {
                    field: 'sign', title: '节点标识', minWidth: 220, templet: function (row) {
                        return '<span class="layui-code">' + FA.util.escape(row.sign) + '</span>';
                    }
                },
                {field: 'module', title: '模块分组', width: 120, cut: 12},
                {field: 'app', title: '应用', width: 90, align: 'center'},
                {field: 'controller', title: '控制器', width: 120},
                {field: 'action', title: '方法', width: 110},
                {
                    field: 'is_menu', title: '菜单', width: 100, align: 'center',
                    options: {1: '已绑定', 0: '未绑定'}, tag: true,
                    colors: {1: 'layui-bg-blue', 0: 'layui-bg-gray'}
                },
                {
                    field: 'role_count', title: '引用角色', width: 100, align: 'center', templet: function (row) {
                        var count = Number(row.role_count) || 0;
                        return count > 0
                            ? '<span class="layui-badge layui-bg-orange">' + count + '</span>'
                            : '<span class="layui-word-aux">0</span>';
                    }
                },
                {
                    field: 'status', title: '状态', width: 100, align: 'center',
                    switch: true, options: {1: '启用', 0: '已失效'}
                }
            ],
            operate: ['edit', 'delete'],
            operateWidth: 150,
            ops: {
                scan: function () {
                    FA.modal.prompt({
                        title: '扫描并同步权限节点',
                        area: '440px',
                        ok: '开始扫描',
                        fields: [
                            {name: 'app', label: '扫描范围', type: 'select', options: appOptions()},
                            {
                                name: 'clean', label: '强制重扫', type: 'radio', value: 0,
                                options: [
                                    {value: 0, label: '否（增量比对）'},
                                    {value: 1, label: '是（清空缓存全量重扫）'}
                                ]
                            }
                        ],
                        onSubmit: function (data, close) {
                            FA.request.post(base + '/scan', {
                                app: data.app || '*',
                                clean: parseInt(data.clean, 10) || 0
                            }, function (resData, res) {
                                close();
                                FA.modal.success(res.msg || '扫描完成', function () {
                                    FA.table.reload(null, 1);
                                });
                            });
                        }
                    });
                }
            }
        });
    }

    /* ---------------------------- 入口 ---------------------------- */

    if (FA.config.action === 'edit') {
        FA.form.submit({url: base + '/edit'});
    } else {
        renderList();
    }

    return {base: base};
});
