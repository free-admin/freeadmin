/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 菜单管理页面脚本
 | 覆盖动作：index（树形列表）、add（新增，支持 ?pid= 预置上级）、edit（编辑）
 | 后端契约（动作名逐字匹配）：
 |   GET  /admin/menu/index       树形数据（app/title/status），一次返回全部，不分页
 |   POST /admin/menu/add         pid/app/type/title/icon/url/node_sign/sort/status/target
 |   POST /admin/menu/edit        id + 同上
 |   POST /admin/menu/delete      仅接受单个 id（连带子菜单）
 |   POST /admin/menu/sort        items:[{id,sort}] + where:{app}（独立应用必须带 app，避免改错表）
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/menu';

    /** 树形表格展开状态 */
    var expanded = false;

    /* ---------------------------- 列表 ---------------------------- */

    /**
     * 从地址栏回填所属应用筛选
     * 总后台应用目录下的「菜单管理」入口会带 ?app=，打开后自动锁定该应用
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
        FA.table.tool('addChild', {
            text: '子菜单',
            className: 'layui-btn-primary',
            icon: 'layui-icon-add-circle',
            auth: FA.config.app + '/menu/add'
        });

        var initApp = prefillApp();

        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            where: initApp ? {app: initApp} : {},
            title: '菜单',
            pk: 'id',
            titleField: 'title',
            page: false,
            tree: {},
            sortUrl: base + '/sort',
            cols: [
                {field: 'title', title: '菜单名称', minWidth: 200},
                {
                    field: 'icon', title: '图标', width: 70, align: 'center', templet: function (row) {
                        return row.icon
                            ? '<i class="layui-icon ' + FA.util.escape(row.icon) + '"></i>'
                            : '<span class="layui-word-aux">-</span>';
                    }
                },
                {field: 'app', title: '应用', width: 90, align: 'center'},
                {
                    field: 'type', title: '类型', width: 100, align: 'center',
                    options: {0: '目录', 1: '页面菜单', 2: '按钮'}, tag: true,
                    colors: {0: 'layui-bg-gray', 1: 'layui-bg-blue', 2: 'layui-bg-orange'}
                },
                {
                    field: 'url', title: '访问地址', minWidth: 200, templet: function (row) {
                        return row.url
                            ? '<span class="layui-code">' + FA.util.escape(row.url) + '</span>'
                            : '<span class="layui-word-aux">-</span>';
                    }
                },
                {
                    field: 'node_sign', title: '绑定节点', minWidth: 180, templet: function (row) {
                        return row.node_sign
                            ? '<span class="layui-code">' + FA.util.escape(row.node_sign) + '</span>'
                            : '<span class="layui-word-aux">不绑定</span>';
                    }
                },
                {
                    field: 'target', title: '打开方式', width: 100, align: 'center',
                    options: {0: '当前窗口', 1: '新窗口'}
                },
                {
                    field: 'status', title: '状态', width: 80, align: 'center',
                    options: {1: '显示', 0: '隐藏'}, tag: true, colors: {1: 'layui-bg-green', 0: 'layui-bg-gray'}
                },
                {field: 'sort', title: '排序', width: 90, align: 'center', sortInput: true}
            ],
            operate: ['addChild', 'edit', 'delete'],
            operateWidth: 240,
            ops: {
                add: function (ctx) {
                    // 筛选某应用后新增：自动带入所属应用，上级菜单与节点下拉也只列该应用
                    var app = (ctx.where && ctx.where.app) || '';
                    FA.modal.open(base + '/add' + (app ? '?app=' + encodeURIComponent(app) : ''), '新增菜单');
                },
                addChild: function (ctx) {
                    var app = ctx.row.app || '';
                    FA.modal.open(base + '/add?pid=' + ctx.id + (app ? '&app=' + encodeURIComponent(app) : ''), '新增子菜单 - ' + ctx.row.title);
                },
                edit: function (ctx) {
                    var app = ctx.row.app || '';
                    FA.modal.open(base + '/edit?id=' + ctx.id + (app ? '&app=' + encodeURIComponent(app) : ''), '编辑菜单');
                },
                delete: function (ctx) {
                    FA.modal.confirm('将同时删除【' + ctx.row.title + '】下的所有子菜单，删除后可在回收站恢复，确认继续？', function () {
                        // Menu::delete 只接受单个 id，不能使用 ids 批量参数
                        FA.request.post(base + '/delete', {id: ctx.id, app: ctx.row.app || ''}, function (data, res) {
                            FA.modal.success(res.msg || '已删除', function () {
                                FA.table.reload(null, 1);
                            });
                        });
                    });
                },
                expand: function () {
                    expanded = !expanded;
                    FA.table.expandAll(expanded);
                }
            }
        });
    }

    /* ---------------------------- 表单页公共绑定 ---------------------------- */

    /**
     * 图标预设下拉 + 实时预览
     * @returns {void}
     */
    function bindIcon() {
        var $ = FA.$;
        var input = $('#fa-icon');
        if (!input.length) {
            return;
        }
        var preview = $('#fa-icon-preview');
        var preset = $('#fa-icon-preset');

        /**
         * 同步预览图标 class
         * @param {string} value
         * @returns {void}
         */
        function setPreview(value) {
            if (preview.length) {
                preview.attr('class', 'layui-icon ' + (value || 'layui-icon-home'));
            }
        }

        setPreview($.trim(input.val()));
        input.on('change keyup', function () {
            setPreview($.trim(input.val()));
        });
        if (preset.length) {
            FA.layui.form.on('select(fa-icon-preset)', function (data) {
                if (data.value) {
                    input.val(data.value);
                    setPreview(data.value);
                }
                preset.val('');
                FA.form.render('#fa-form', 'select');
            });
        }
    }

    /**
     * 从地址栏预置上级菜单（列表页“子菜单”按钮会带 ?pid=）
     * @returns {void}
     */
    function prefillPid() {
        var $ = FA.$;
        var pid = FA.util.query('pid');
        if (!pid) {
            return;
        }
        var select = $('#fa-form').find('select[name="pid"]');
        if (select.length && select.find('option[value="' + pid + '"]').length) {
            select.val(pid);
            FA.form.render('#fa-form', 'select');
        }
    }

    /* ---------------------------- 入口 ---------------------------- */

    var action = FA.config.action;

    if (action === 'add') {
        bindIcon();
        prefillPid();
        FA.form.submit({url: base + '/add'});
    } else if (action === 'edit') {
        bindIcon();
        FA.form.submit({url: base + '/edit'});
    } else {
        renderList();
    }

    return {base: base};
});
