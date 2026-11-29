/*
 +----------------------------------------------------------------------
 | FA.table —— layui.table 二次封装（列表页核心）
 | 依赖：FA、FA.modal、FA.request、FA.form、FA.dict
 | 后端数据格式（BaseAdminController::table）：{"code":0,"msg":"","count":N,"data":[...]}
 | 列扩展属性：
 |   time / cut / image / images / file / switch / options / dict / tag / auth / operate
 | 工具栏：容器内 [data-fa-op] 按钮 → 内置动作或 FA.table.op(name, handler) 注册的动作
 | 行操作：FA.table.render({operate:['edit','delete','detail'], ops:{...}})
 +----------------------------------------------------------------------
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
define(['FA', 'fa.modal', 'fa.request', 'fa.form', 'fa.dict'], function (FA) {
    'use strict';

    var table = {};

    /** 当前页表格实例信息 */
    var inst = null;

    /** 弹窗 iframe 的标题栏高度兜底值（运行时优先实测，layer 默认约 51px） */
    var DIALOG_TITLE_H = 51;

    /** iframe 内表格 maxHeight 基准（渲染时的视口高与推算值，窗口缩放按差值同步） */
    var frameBase = null;

    /** 页面级 resize 监听是否已绑定（每个页面文档只绑一次） */
    var frameResizeBound = false;

    /** 动作注册表（工具栏按钮 data-fa-op） */
    var ops = {};

    /** 行操作按钮配置表 */
    var tools = {
        edit: {text: '编辑', className: 'layui-btn-normal', icon: 'layui-icon-edit'},
        delete: {text: '删除', className: 'layui-btn-danger', icon: 'layui-icon-delete'},
        detail: {text: '详情', className: 'layui-btn-primary', icon: 'layui-icon-about'},
        restore: {text: '恢复', className: 'layui-btn-normal', icon: 'layui-icon-refresh-3'},
        destroy: {text: '彻底删除', className: 'layui-btn-danger', icon: 'layui-icon-delete'},
        unlock: {text: '解锁', className: 'layui-btn-warm', icon: 'layui-icon-unlink'},
        auth: {text: '权限', className: 'layui-btn-warm', icon: 'layui-icon-vercode'},
        log: {text: '日志', className: 'layui-btn-primary', icon: 'layui-icon-log'},
        item: {text: '字典项', className: 'layui-btn-normal', icon: 'layui-icon-list'},
        group: {text: '配置', className: 'layui-btn-normal', icon: 'layui-icon-set'}
    };

    /**
     * 取 jQuery
     * @returns {Function}
     */
    function jq() {
        return FA.$;
    }

    /**
     * 当前页面是否位于 layer 弹窗的 iframe 内
     * （弹窗 done 后还需回写弹窗尺寸，见 fitDialog）
     * @returns {boolean}
     */
    function inDialogFrame() {
        try {
            return window.self !== window.top && /^layui-layer/.test(String(window.name || ''));
        } catch (e) {
            return false;
        }
    }

    /**
     * 当前页面是否位于 iframe 内（标签页或 layer 弹窗）
     * @returns {boolean}
     */
    function inFrame() {
        try {
            return window.self !== window.top;
        } catch (e) {
            return true;
        }
    }

    /**
     * 由列表地址推导控制器基址：/admin/admin/index → /admin/admin
     * @param {string} url
     * @returns {string}
     */
    function deriveBase(url) {
        var path = String(url || '').split('?')[0].split('#')[0];
        var parts = path.split('/');
        parts.pop();
        return '/' + parts.join('/').replace(/^\/+/, '');
    }

    /**
     * 注册/覆盖一个工具栏动作
     * @param {string} name
     * @param {Function} handler function(ctx) ctx={name,el,ids,rows,opts,where}
     * @returns {object} table
     */
    table.op = function (name, handler) {
        ops[name] = handler;
        return table;
    };

    /**
     * 注册行操作按钮（自定义按钮，追加到操作列）
     * @param {string} name
     * @param {object} config {text,className,icon,auth,url,handler(row,ctx)}
     * @returns {object}
     */
    table.tool = function (name, config) {
        // FA.util.extend 仅支持两个参数，分两次合并：先继承既有配置，再覆盖新配置
        tools[name] = FA.util.extend(FA.util.extend({}, tools[name] || {}), config || {});
        return table;
    };

    /**
     * 递归标记 isParent（layui 2.11 树形表格依赖该字段判断展开箭头）
     * @param {Array} rows
     * @param {string} childrenKey
     * @returns {Array}
     */
    function markParent(rows, childrenKey) {
        (rows || []).forEach(function (row) {
            var children = row[childrenKey || 'children'];
            row.isParent = !!(children && children.length);
            if (children && children.length) {
                markParent(children, childrenKey || 'children');
            }
        });
        return rows;
    }

    /**
     * 平铺树数据转嵌套：layui 树形表格依赖 children 嵌套渲染展开箭头，
     * 接口返回带 pid 的平铺行时（如菜单列表）在此按父级组装；已是嵌套结构则原样返回
     * @param {Array} rows
     * @param {object} opts
     * @returns {Array}
     */
    function buildTree(rows, opts) {
        var cn = (opts.tree && opts.tree.customName) || {};
        var idKey = cn.id || opts.pk;
        var pidKey = cn.pid || 'pid';
        var childKey = cn.children || 'children';
        var nested = false;
        (rows || []).forEach(function (row) {
            if (row && row[childKey] && row[childKey].length) {
                nested = true;
            }
        });
        if (nested) {
            return rows;
        }
        var map = {};
        var roots = [];
        (rows || []).forEach(function (row) {
            row[childKey] = [];
            map[row[idKey]] = row;
        });
        (rows || []).forEach(function (row) {
            var parent = map[row[pidKey]];
            if (row[pidKey] && parent && parent !== row) {
                parent[childKey].push(row);
            } else {
                roots.push(row);
            }
        });
        return roots;
    }

    /**
     * 单元格文本
     * @param {*} value
     * @returns {string}
     */
    function cellText(value) {
        if (value === null || value === undefined || value === '') {
            return '';
        }
        return String(value);
    }

    /**
     * 生成标签 HTML
     * @param {string} text
     * @param {string} css
     * @returns {string}
     */
    function badge(text, css) {
        return '<span class="layui-badge ' + (css || 'layui-bg-gray') + '">' + FA.util.escape(text) + '</span>';
    }

    /**
     * 列配置归一化：把扩展属性翻译成 layui 的 templet
     * @param {object} col
     * @param {object} opts
     * @returns {object}
     */
    function normalizeCol(col, opts) {
        var out = FA.util.extend({}, col);
        var field = out.field;
        var pk = opts.pk;

        // 已是自定义模板的列不再加工
        if (out.templet || out.type === 'checkbox' || out.type === 'radio' || out.type === 'numbers' || out.type === 'index') {
            return out;
        }

        // 状态开关：点击即切换（不使用 layui switch，避免二次渲染丢失事件）
        if (out.switch) {
            out.templet = function (d) {
                var value = Number(d[field]) === 1 ? 1 : 0;
                var map = out.options || {1: '启用', 0: '禁用'};
                var css = value === 1 ? 'layui-bg-green' : 'layui-bg-gray';
                var auth = out.auth || (opts.statusAuth !== undefined ? opts.statusAuth : (opts.authBase + '/status'));
                return '<a href="javascript:;" lay-event="fa-status" data-field="' + FA.util.escape(field) + '"'
                    + ' data-auth="' + FA.util.escape(auth) + '"'
                    + ' class="layui-badge fa-status ' + css + '">' + FA.util.escape(map[value] !== undefined ? map[value] : (value ? '启用' : '禁用'))
                    + '</a>';
            };
            delete out.switch;
            delete out.options;
            return out;
        }

        // 行内排序输入框：配合内置动作 ops.saveSort 批量保存
        if (out.sortInput) {
            out.templet = function (d) {
                var value = d[field];
                return '<input type="number" class="layui-input fa-cell-input" name="sort" data-id="'
                    + FA.util.escape(d[pk]) + '" value="'
                    + FA.util.escape(value === null || value === undefined || value === '' ? 0 : value) + '">';
            };
            delete out.sortInput;
            return out;
        }

        // 字典列
        if (out.dict) {
            var dictCode = out.dict;
            out.templet = function (d) {
                var text = FA.dict.label(dictCode, d[field]);
                if (out.tag) {
                    return FA.dict.tagHtml(dictCode, d[field]);
                }
                return FA.util.escape(text === '' ? '-' : text);
            };
            delete out.dict;
            delete out.tag;
            return out;
        }

        // 静态映射列
        if (out.options) {
            var map = out.options;
            var useTag = !!out.tag;
            var colors = out.colors || {1: 'layui-bg-green', 0: 'layui-bg-gray'};
            out.templet = function (d) {
                var value = d[field];
                var text = map[value] !== undefined ? map[value] : (map[String(value)] !== undefined ? map[String(value)] : cellText(value));
                if (text === '') {
                    return '-';
                }
                return useTag ? badge(text, colors[value] || colors[String(value)]) : FA.util.escape(text);
            };
            delete out.options;
            delete out.colors;
            delete out.tag;
            return out;
        }

        // 图片列
        if (out.image) {
            out.templet = function (d) {
                var src = d[field];
                if (!src) {
                    return '<span class="layui-word-aux">-</span>';
                }
                return '<img class="fa-table-thumb" src="' + FA.util.escape(FA.url(src)) + '" data-photo="'
                    + FA.util.escape(FA.url(src)) + '" alt="' + FA.util.escape(out.title || '') + '">';
            };
            delete out.image;
            return out;
        }

        // 多图列（逗号分隔，最多显示 3 张）
        if (out.images) {
            out.templet = function (d) {
                var value = cellText(d[field]);
                if (value === '') {
                    return '<span class="layui-word-aux">-</span>';
                }
                var urls = value.split(',').map(function (v) {
                    return v.replace(/^\s+|\s+$/g, '');
                }).filter(function (v) {
                    return v !== '';
                });
                var html = '<span class="fa-table-thumbs">';
                urls.slice(0, 3).forEach(function (src) {
                    html += '<img class="fa-table-thumb" src="' + FA.util.escape(FA.url(src)) + '" data-photo="'
                        + FA.util.escape(FA.url(src)) + '" alt="">';
                });
                if (urls.length > 3) {
                    html += '<span class="fa-table-more">+' + (urls.length - 3) + '</span>';
                }
                return html + '</span>';
            };
            delete out.images;
            return out;
        }

        // 附件列
        if (out.file) {
            out.templet = function (d) {
                var src = cellText(d[field]);
                if (src === '') {
                    return '<span class="layui-word-aux">-</span>';
                }
                var name = src.split('/').pop();
                return '<a class="fa-table-link" href="' + FA.util.escape(FA.url(src)) + '" target="_blank">'
                    + FA.util.escape(name) + '</a>';
            };
            delete out.file;
            return out;
        }

        // 时间列（int 时间戳 / 字符串时间）
        if (out.time) {
            out.templet = function (d) {
                var value = d[field];
                if (!value || value === 0 || value === '0') {
                    return '<span class="layui-word-aux">-</span>';
                }
                return FA.util.escape(FA.util.datetime(value));
            };
            delete out.time;
            return out;
        }

        // 长文本裁剪
        if (out.cut) {
            var limit = out.cut === true ? 40 : parseInt(out.cut, 10);
            out.templet = function (d) {
                var text = cellText(d[field]);
                var short = text.length > limit ? text.substring(0, limit) + '…' : text;
                return '<span class="fa-text-ellipsis" title="' + FA.util.escape(text) + '">' + FA.util.escape(short) + '</span>';
            };
            delete out.cut;
            return out;
        }

        // 主键列右对齐
        if (field === pk && out.align === undefined) {
            out.align = 'center';
        }

        return out;
    }

    /**
     * 估算文本像素宽度（中文按 12px，ASCII 按 7px）
     * @param {string} text
     * @returns {number}
     */
    function textWidth(text) {
        var w = 0;
        String(text || '').split('').forEach(function (ch) {
            w += ch.charCodeAt(0) > 255 ? 12 : 7;
        });
        return w;
    }

    /**
     * 根据按钮配置估算操作列所需宽度（防止按钮被省略号截断）
     * @param {object} opts
     * @returns {number}
     */
    function estimateOperateWidth(opts) {
        var total = 36; // 单元格左右 padding 与安全余量
        (opts.operate || []).forEach(function (name) {
            var conf = tools[name];
            if (!conf) {
                return;
            }
            total += textWidth(conf.text || name) + (conf.icon ? 20 : 0) + 26;
        });
        return Math.min(760, Math.round(total));
    }

    /**
     * 生成操作列
     * @param {object} opts
     * @returns {object}
     */
    function operateCol(opts) {
        var list = opts.operate || [];
        // 自动估算宽度与手填值取大者，杜绝按钮被「…」截断
        var width = Math.max(opts.operateWidth || 0, estimateOperateWidth(opts), Math.max(120, list.length * 66 + 24));
        return {
            field: '__operate__',
            title: '操作',
            width: width,
            fixed: 'right',
            align: 'center',
            templet: function (d) {
                var id = d[opts.pk];
                var html = '';
                list.forEach(function (name) {
                    var conf = tools[name];
                    if (!conf) {
                        return;
                    }
                    var auth = conf.auth || (opts.authBase + '/' + name);
                    var url = typeof conf.url === 'function' ? conf.url(d) : conf.url;
                    if (url && typeof url === 'string' && url.indexOf('{id}') >= 0) {
                        url = url.replace('{id}', id);
                    }
                    html += '<a href="javascript:;" class="layui-btn layui-btn-xs ' + (conf.className || '')
                        + '" lay-event="' + name + '" data-auth="' + FA.util.escape(auth) + '" data-id="' + FA.util.escape(id) + '"'
                        + (url ? ' data-url="' + FA.util.escape(url) + '"' : '') + '>'
                        + (conf.icon ? '<i class="layui-icon ' + conf.icon + '"></i> ' : '')
                        + FA.util.escape(conf.text || name) + '</a>';
                });
                return html === '' ? '<span class="layui-word-aux">-</span>' : html;
            }
        };
    }

    /**
     * 组装 cols
     * @param {Array} cols
     * @param {object} opts
     * @returns {Array}
     */
    function buildCols(cols, opts) {
        var rows = (cols && cols.length && Array.isArray(cols[0])) ? cols : [cols || []];
        var built = rows.map(function (row) {
            return row.map(function (col) {
                return normalizeCol(col, opts);
            });
        });
        if ((opts.operate || []).length && built.length) {
            built[0] = built[0].concat([operateCol(opts)]);
        }
        return built;
    }

    /**
     * 当前查询条件（基础条件 + 搜索条件 + 排序）
     * @returns {object}
     */
    table.where = function () {
        if (!inst) {
            return {};
        }
        return FA.util.extend({}, inst.baseWhere, inst.searchWhere, inst.sortWhere);
    };

    /**
     * 刷新表格
     * @param {object} [params] 追加到 where 的条件
     * @param {number} [curr] 页码，默认回到第 1 页
     * @returns {void}
     */
    table.reload = function (params, curr) {
        if (!inst) {
            return;
        }
        // 树表格在 layui 2.11 中是独立模块 treeTable，必须走它的 reload，
        // 否则请求虽发出但树结构/展开状态不会重建（表现为搜索后列表没变化）
        var treeApi = (inst.opts && inst.opts.tree && FA.layui.treeTable) ? FA.layui.treeTable : null;
        var reload = function (config) {
            if (treeApi) {
                treeApi.reload(inst.id, config);
            } else {
                FA.layui.table.reload(inst.id, config);
            }
        };
        if (params && !params.where && (params.page || params.cols || params.url)) {
            // 直接透传 layui 原生参数
            reload(params);
            return;
        }
        var where = table.where();
        if (params && params.where) {
            where = FA.util.extend(where, params.where);
        } else if (params) {
            where = FA.util.extend(where, params);
        }
        inst.sortWhere = where.field ? {field: where.field, order: where.order} : inst.sortWhere;
        var config = {where: where};
        // 树表通常不分页（page:false），回传 page 会让分页条重新出现
        if (!(inst.opts && inst.opts.page === false)) {
            config.page = {curr: curr || (params && params.curr) || 1};
        }
        reload(config);
    };

    /**
     * 保持当前页刷新
     * @param {object} [params]
     * @returns {void}
     */
    table.refresh = function (params) {
        var curr = inst && inst.curr ? inst.curr : 1;
        table.reload(params, curr);
    };

    /**
     * 静默重载数据（不重新渲染，用于字典异步回填）
     * @returns {void}
     */
    table.redraw = function () {
        if (inst) {
            table.reload(null, inst.curr || 1);
        }
    };

    /**
     * 勾选中主键集合
     * @param {string} [id]
     * @returns {Array}
     */
    table.check = function (id) {
        if (!inst) {
            return [];
        }
        return table.checkData(id).map(function (row) {
            return row[inst.opts.pk];
        });
    };

    /**
     * 勾选行数据
     * @param {string} [id]
     * @returns {Array}
     */
    table.checkData = function (id) {
        if (!inst) {
            return [];
        }
        var status = FA.layui.table.checkStatus(id || inst.id);
        return (status && status.data) ? status.data : [];
    };

    /**
     * 当前页全部数据
     * @returns {Array}
     */
    table.data = function () {
        return inst ? (inst.rows || []) : [];
    };

    /**
     * 表格配置
     * @returns {object|null}
     */
    table.options = function () {
        return inst ? inst.opts : null;
    };

    /**
     * 实例 id
     * @returns {string}
     */
    table.id = function () {
        return inst ? inst.id : '';
    };

    /**
     * 清空勾选（layui 2.11 无 clearCheck API，直接操作 DOM 与缓存）
     * @returns {void}
     */
    table.clearCheck = function () {
        if (!inst) {
            return;
        }
        var $ = jq();
        var $view = viewEl();
        $view.find('input[name="layTableCheckbox"]').prop('checked', false);
        $view.find('.layui-form-checkbox').removeClass('layui-form-checked layui-form-indeterminate');
        var cache = FA.layui.table.cache ? FA.layui.table.cache[inst.id] : null;
        (cache || []).forEach(function (row) {
            if (row) {
                row.LAY_CHECKED = false;
            }
        });
    };

    /**
     * 展开/折叠全部（树形表格）
     * layui 2.11 树表格为独立模块 treeTable，优先用官方 expandAll（级联展开、状态同步）；
     * 未加载 treeTable 时退回按箭头图标状态逐个点击（右三角=折叠、下三角=展开）
     * @param {boolean} expand
     * @returns {void}
     */
    table.expandAll = function (expand) {
        if (!inst) {
            return;
        }
        if (inst.opts && inst.opts.tree && FA.layui.treeTable
            && typeof FA.layui.treeTable.expandAll === 'function') {
            FA.layui.treeTable.expandAll(inst.id, !!expand);
            return;
        }
        var $ = jq();
        viewEl().find('.layui-table-tree-flexIcon').each(function () {
            var el = $(this);
            var isOpen = el.html().indexOf('layui-icon-triangle-d') >= 0;
            if (isOpen !== !!expand) {
                el.trigger('click');
            }
        });
    };

    /**
     * 下载（导出）：以 GET 方式携带当前查询条件
     * @param {string} url
     * @param {object} [params]
     * @returns {void}
     */
    table.download = function (url, params) {
        var query = FA.util.param(params || table.where());
        var iframe = document.createElement('iframe');
        iframe.style.display = 'none';
        iframe.src = FA.append(FA.url(url), query);
        document.body.appendChild(iframe);
        window.setTimeout(function () {
            if (iframe.parentNode) {
                iframe.parentNode.removeChild(iframe);
            }
        }, 120000);
    };

    /**
     * 渲染表格（列表页入口）
     * @param {object} options
     * @returns {void}
     */
    table.render = function (options) {
        var opts = options || {};
        var $ = jq();
        if (!$ || !opts.elem) {
            return;
        }
        var $table = $(opts.elem);
        if (!$table.length) {
            return;
        }

        opts.pk = opts.pk || 'id';
        opts.url = opts.url || '';
        opts.base = opts.baseUrl || deriveBase(opts.url);
        // 权限节点标识不带前导斜杠（如 admin/node/status），与 URL 基址区分
        opts.authBase = String(opts.base).replace(/^\/+/, '');
        opts.title = opts.title || '';
        opts.filter = opts.filter || $table.attr('lay-filter') || 'table';
        opts.id = opts.id || $table.attr('id') || 'faTable';
        opts.operate = opts.operate || [];
        opts.batch = opts.batch || [];
        opts.baseWhere = opts.where || {};
        opts.limit = opts.limit || 20;
        opts.tree = opts.tree || null;

        // 预取字典列，保证首屏即可显示文案
        var codes = [];
        (Array.isArray(opts.cols[0]) ? opts.cols[0] : (opts.cols || [])).forEach(function (col) {
            if (col && col.dict && codes.indexOf(col.dict) < 0) {
                codes.push(col.dict);
            }
        });
        if (codes.length) {
            FA.dict.load(codes, function () {
                doRender(opts);
            });
            return;
        }
        doRender(opts);
    };

    /**
     * 真正的渲染
     * @param {object} opts
     * @returns {void}
     */
    function doRender(opts) {
        var $ = jq();
        // 树形表格在 layui 2.11 中是独立模块 treeTable（核心 table 的 tree 配置不生效），
        // 带树配置时改走 treeTable.render，由其内部包装核心 table 完成树渲染
        var tableApi = (opts.tree && FA.layui.treeTable) ? FA.layui.treeTable : FA.layui.table;

        inst = {
            id: opts.id,
            elem: opts.elem,
            opts: opts,
            baseWhere: opts.baseWhere,
            searchWhere: {},
            sortWhere: {},
            rows: [],
            curr: 1,
            pendingExpand: false
        };

        var dialog = inDialogFrame();
        var config = {
            elem: opts.elem,
            id: opts.id,
            url: opts.url,
            method: opts.method || 'get',
            cols: buildCols(opts.cols, opts),
            page: opts.page === false ? false : FA.util.extend({
                groups: 5,
                layout: ['count', 'prev', 'page', 'next', 'limit', 'skip'],
                limits: opts.limits || [10, 20, 50, 100]
            }, (opts.page && typeof opts.page === 'object') ? opts.page : {}),
            limit: opts.limit,
            where: FA.util.extend({}, opts.baseWhere),
            even: opts.even !== false,
            size: opts.size || 'sm',
            autoSort: false,
            escape: true,
            defaultContextmenu: opts.contextmenu === true,
            text: {none: '暂无数据'},
            defaultToolbar: opts.defaultToolbar || [],
            toolbar: false,
            cellMinWidth: opts.cellMinWidth || 80,
            parseData: function (res) {
                var data = (res && res.data) ? res.data : [];
                if (opts.tree) {
                    data = buildTree(data, opts);
                    markParent(data, (opts.tree.customName && opts.tree.customName.children) || 'children');
                }
                if (opts.dataFilter) {
                    data = opts.dataFilter(data, res);
                }
                return {
                    code: res && res.code !== undefined ? res.code : 0,
                    msg: res ? res.msg : '',
                    count: res && res.count ? res.count : data.length,
                    data: data
                };
            },
            done: function (res, curr, count) {
                inst.curr = curr || 1;
                inst.rows = (res && res.data) ? res.data : [];
                // 搜索命中后自动展开树表：否则结果折叠在父级下，看起来像没搜到
                if (inst.pendingExpand) {
                    inst.pendingExpand = false;
                    if (opts.tree && FA.layui.treeTable && typeof FA.layui.treeTable.expandAll === 'function') {
                        FA.layui.treeTable.expandAll(opts.id, true);
                    }
                }
                bindScope();
                FA.auth.apply(viewEl());
                if (opts.done) {
                    opts.done(res, curr, count);
                }
                if (dialog) {
                    fitDialog(opts);
                } else if (inFrame()) {
                    // 标签页内：先按视口基准同步，再兜底消除页面右侧滚动条
                    syncTableMax();
                    clampOverflow();
                }
            }
        };

        if (opts.tree) {
            // 树箭头与缩进只渲染在 customName.name 对应列：缺省取标题列（titleField），
            // 再否则取第一个字段列（跳过复选框/序号等特殊列）
            var nameField = opts.titleField || '';
            if (!nameField) {
                var firstCols = (opts.cols && opts.cols.length && Array.isArray(opts.cols[0])) ? opts.cols[0] : (opts.cols || []);
                firstCols.forEach(function (col) {
                    if (!nameField && col && col.field
                        && ['checkbox', 'radio', 'numbers', 'index'].indexOf(col.type) < 0) {
                        nameField = col.field;
                    }
                });
            }
            var customName = {
                id: opts.pk, pid: 'pid', children: 'children', isParent: 'isParent', name: nameField
            };
            if (opts.tree.customName) {
                customName = FA.util.extend(customName, opts.tree.customName);
            }
            config.tree = FA.util.extend({
                customName: customName,
                view: {indent: 22, showIcon: false, showFlexIconIfNotParent: false, dblClickExpand: false}
            }, opts.tree);
            // 浅合并会整体覆盖 customName，这里回写合并后的完整映射
            config.tree.customName = customName;
        }
        if (opts.maxHeight) {
            config.maxHeight = opts.maxHeight;
        }
        // 高度策略：显式配置优先；iframe 内（标签页/弹窗）统一用 maxHeight 模式——
        // 行少时表格随内容自然撑开、行多时表体内部滚动且分页始终可见，页面不会
        // 出现右侧纵向滚动条；done 后弹窗再收缩贴合内容；顶层独立页保持撑满内容区
        if (opts.height) {
            config.height = opts.height;
        } else if (inFrame()) {
            if (!config.maxHeight) {
                config.maxHeight = frameMaxHeight($(opts.elem), opts);
            }
        } else {
            config.height = 'full-120';
        }
        if (opts.totalRow) {
            config.totalRow = true;
        }

        tableApi.render(config);
        bindEvents(opts);
        bindSearch(opts);
        bindToolbar(opts);
        if (!dialog && inFrame()) {
            // 记录本次渲染的高度基准，供窗口缩放时同步与翻页后重新应用
            if (config.maxHeight) {
                frameBase = {vh: window.innerHeight || 0, max: config.maxHeight};
            }
            bindFrameResize();
        }
    }

    /**
     * iframe 内表格的最大高度（像素）
     * 渲染前测量：表格元素此时高度为 0，位置不可用，
     * 改以容器当前内容高（搜索区、工具栏、内边距）推算表格上方占用的空间；
     * 作为 layui maxHeight：行少随内容收缩（自然撑开）、行多内部滚动
     * @param {jQuery} $table 表格元素（渲染前即已存在）
     * @param {object} opts
     * @returns {number}
     */
    function frameMaxHeight($table, opts) {
        var wrapEl = ($table && $table.length) ? ($table.closest('.fa-page-wrap')[0] || document.body) : document.body;
        var above = 0;
        try {
            above = (wrapEl === document.body ? document.body.scrollHeight : wrapEl.scrollHeight) || 0;
        } catch (e) {
            above = 0;
        }
        // 分页条（实测约 51px）与总计行
        var pageH = opts.page === false ? 0 : 52;
        if (opts.totalRow) {
            pageH += 40;
        }
        var avail = (window.innerHeight || 0) - above - pageH - 2;
        return Math.max(180, Math.floor(avail));
    }

    /**
     * 弹窗内列表：弹窗高度贴合实际内容
     * 表格高度已由 maxHeight 模式控制（行少随内容收缩、行多内部滚动），
     * 这里按内容实测高度收缩/还原弹窗，消除大片留白
     * @param {object} opts
     * @returns {void}
     */
    function fitDialog(opts) {
        var $ = jq();
        var $view = viewEl();
        if (!$view.length) {
            return;
        }
        var topWin = null;
        try {
            topWin = window.top;
        } catch (e) {
            return;
        }
        // layer 实例保存在顶层框架的 FA.layui 上（window.layer 未必存在）
        var topFA = topWin.FA || null;
        var topLayer = (topFA && topFA.layui && topFA.layui.layer) || topWin.layer || null;
        var index = null;
        try {
            index = (topLayer && topLayer.getFrameIndex) ? topLayer.getFrameIndex(window.name) : null;
        } catch (e) {
            index = null;
        }
        if (!index || !topLayer || typeof topLayer.style !== 'function') {
            return;
        }

        // 重新触发布局：翻页/搜索后数据行变化时，让 maxHeight 模式重新按内容计算高度
        // （resize 仅重排不重新请求，行少时表格自动收缩）
        try {
            FA.layui.table.resize(opts.id);
        } catch (e) { /* 重排失败时按当前尺寸计算 */ }

        // 标题栏按实际渲染高度测量（不同皮肤略有差异；实测须不低于兜底值，
        // 标题层元素高不含弹窗内容区偏移，直接采用会偏小导致内容溢出）
        var titleH = DIALOG_TITLE_H;
        try {
            var layerEl = topWin.document.getElementById('layui-layer' + index);
            var titleEl = layerEl ? layerEl.querySelector('.layui-layer-title') : null;
            if (titleEl) {
                titleH = Math.max(titleEl.getBoundingClientRect().height || 0, DIALOG_TITLE_H);
            }
        } catch (e) { /* 取不到时用兜底值 */ }

        // 内容高：容器实际渲染高度（页面无最小高度拉伸，即内容撑开的高度）
        var contentH = 0;
        var wrap = $view.closest('.fa-page-wrap')[0];
        if (wrap) {
            contentH = wrap.getBoundingClientRect().height;
        } else {
            contentH = (document.body && document.body.scrollHeight) || 0;
        }
        var frameH = Math.ceil(contentH + titleH + 2);
        // 不低于可用下限，不超过浏览器窗口可用高度
        var frameMax = (topWin.innerHeight || 900) - 40;
        frameH = Math.min(Math.max(frameH, 220), frameMax);
        topLayer.style(index, {height: frameH + 'px'});

        // 二次校正：done 时表格可能尚未完成最终布局（行高/分页/滚动条），
        // 延迟重新测量容器高度并逐步收敛，避免弹窗内出现纵向滚动条
        var attempts = 0;
        function refit() {
            attempts++;
            try {
                var wrapRe = $view.closest('.fa-page-wrap')[0];
                if (wrapRe) {
                    var h = Math.ceil(wrapRe.getBoundingClientRect().height) + titleH + 2;
                    h = Math.min(Math.max(h, 220), frameMax);
                    var layerEl2 = topWin.document.getElementById('layui-layer' + index);
                    var cur = layerEl2 ? Math.ceil(layerEl2.getBoundingClientRect().height) : 0;
                    if (cur > 0 && Math.abs(h - cur) >= 3) {
                        topLayer.style(index, {height: h + 'px'});
                    }
                }
            } catch (e2) { /* 校正失败时保持原尺寸 */ }
            if (attempts < 3) {
                window.setTimeout(refit, 160);
            }
        }
        window.setTimeout(refit, 80);
    }

    /**
     * 按增量调整页内全部 maxHeight 表格（视图与表体同步，各自保留下限）
     * @param {number} delta 像素增量（负值为收缩）
     * @returns {void}
     */
    function shiftTableMax(delta) {
        var views = document.querySelectorAll('.layui-table-view');
        for (var i = 0; i < views.length; i++) {
            var view = views[i];
            var vMax = parseFloat(view.style.maxHeight);
            if (!isFinite(vMax)) {
                continue;
            }
            var main = view.querySelector('.layui-table-main');
            var mMax = main ? parseFloat(main.style.maxHeight) : NaN;
            view.style.maxHeight = Math.max(180, Math.floor(vMax + delta)) + 'px';
            if (main && isFinite(mMax)) {
                main.style.maxHeight = Math.max(120, Math.floor(mMax + delta)) + 'px';
            }
        }
    }

    /**
     * iframe 内页面溢出兜底：页面高于视口出现右侧滚动条时，按溢出量逐轮收缩
     * maxHeight 表格视图（窗口偏矮、字体/皮肤差异等场景），最多 3 轮
     * @returns {void}
     */
    function clampOverflow() {
        var rounds = 0;

        function apply() {
            rounds++;
            var de = document.documentElement;
            var over = de ? (de.scrollHeight - de.clientHeight) : 0;
            if (over <= 1) {
                return;
            }
            shiftTableMax(-over);
            if (rounds < 3) {
                window.setTimeout(apply, 120);
            }
        }

        window.setTimeout(apply, 60);
    }

    /**
     * 窗口尺寸变化时按视口高度基准差值同步 maxHeight 表格（放大恢复、缩小收敛），
     * 随后再跑一轮溢出兜底，保证任何窗口高度下页面都不出现右侧滚动条
     * @returns {void}
     */
    function bindFrameResize() {
        if (frameResizeBound) {
            return;
        }
        frameResizeBound = true;
        var timer = null;
        window.addEventListener('resize', function () {
            if (timer) {
                window.clearTimeout(timer);
            }
            timer = window.setTimeout(function () {
                syncTableMax();
                clampOverflow();
            }, 200);
        });
    }

    /**
     * 按视口基准同步 maxHeight：目标 = 基准值 +（当前视口高 - 基准视口高），
     * 同时重新应用内联样式（翻页重建后 layui 会重置为配置值，此处重新覆盖）
     * @returns {void}
     */
    function syncTableMax() {
        if (!frameBase) {
            return;
        }
        var target = Math.max(180, Math.floor(frameBase.max + ((window.innerHeight || 0) - frameBase.vh)));
        var views = document.querySelectorAll('.layui-table-view');
        for (var i = 0; i < views.length; i++) {
            var view = views[i];
            var vMax = parseFloat(view.style.maxHeight);
            if (!isFinite(vMax)) {
                continue;
            }
            var main = view.querySelector('.layui-table-main');
            var mMax = main ? parseFloat(main.style.maxHeight) : NaN;
            var diff = isFinite(mMax) ? Math.floor(vMax - mMax) : 0;
            if (Math.abs(vMax - target) >= 2) {
                view.style.maxHeight = target + 'px';
                if (main && isFinite(mMax)) {
                    main.style.maxHeight = Math.max(120, target - diff) + 'px';
                }
            }
        }
    }

    /**
     * 表格视图根节点
     * @returns {jQuery}
     */
    function viewEl() {
        var $ = jq();
        return $(inst.opts.elem).next('.layui-table-view');
    }

    /**
     * 表格内动态内容的委托事件（每次 done 之后重新绑定一次容器）
     * @returns {void}
     */
    function bindScope() {
        var $ = jq();
        var $view = viewEl();
        if (!$view.length || $view.attr('data-fa-bound') === '1') {
            return;
        }
        $view.attr('data-fa-bound', '1');
        $view.on('click', '.fa-table-thumb', function () {
            FA.modal.photo($(this).attr('data-photo'));
        });
    }

    /**
     * 绑定行内工具事件与排序事件
     * @param {object} opts
     * @returns {void}
     */
    function bindEvents(opts) {
        var tableApi = FA.layui.table;

        tableApi.on('tool(' + opts.filter + ')', function (obj) {
            var event = obj.event;
            var row = obj.data;
            var ctx = {
                name: event,
                row: row,
                el: jq()(obj.tr),
                index: obj.index,
                id: row[opts.pk],
                opts: opts,
                obj: obj,
                where: table.where()
            };
            // 状态列开关
            if (event === 'fa-status') {
                toggleStatus(ctx);
                return;
            }
            if (opts.ops && typeof opts.ops[event] === 'function') {
                opts.ops[event](ctx);
                return;
            }
            if (ops[event]) {
                ops[event](ctx);
                return;
            }
            if (tools[event] && tools[event].handler) {
                tools[event].handler(row, ctx);
                return;
            }
            FA.modal.error('未定义的操作：' + event);
        });

        // 服务端排序
        tableApi.on('sort(' + opts.filter + ')', function (obj) {
            inst.sortWhere = obj && obj.type ? {field: obj.field, order: obj.type} : {};
            FA.layui.table.reload(opts.id, {
                initSort: obj,
                where: table.where(),
                page: {curr: 1}
            });
        });

        // 行内编辑（列配置 edit:'text'，配合 inlineUrl 即时保存）
        if (opts.inlineUrl) {
            tableApi.on('edit(' + opts.filter + ')', function (obj) {
                FA.request.post(opts.inlineUrl, {
                    id: obj.data[opts.pk],
                    field: obj.field,
                    value: obj.value
                }, function (resData, res) {
                    FA.modal.success(res.msg || '已保存');
                }, {
                    error: function () {
                        // 失败回滚显示
                        obj.update(obj.field + '=' + obj.oldValue);
                    }
                });
            });
        }
    }

    /**
     * 状态切换
     * @param {object} ctx
     * @returns {void}
     */
    function toggleStatus(ctx) {
        var opts = ctx.opts;
        var field = ctx.el.find('.fa-status').attr('data-field') || 'status';
        var url = opts.statusUrl || (opts.base + '/status');
        var next = Number(ctx.row[field]) === 1 ? 0 : 1;
        var sign = opts.statusAuth || (opts.authBase + '/status');
        if (!FA.auth.has(sign)) {
            FA.auth.deny(sign);
            return;
        }
        FA.modal.confirm('确认将【' + (ctx.row[opts.titleField || opts.pk]) + '】切换为' + (next === 1 ? '启用' : '禁用') + '？', function () {
            var data = {ids: [ctx.id], status: next};
            if (field !== 'status') {
                data.field = field;
            }
            FA.request.post(url, data, function (resData, res) {
                FA.modal.success(res.msg || '状态已更新');
                if (ctx.obj && ctx.obj.update) {
                    var patch = {};
                    patch[field] = next;
                    ctx.obj.update(patch);
                } else {
                    table.reload(null, inst ? inst.curr : 1);
                }
            });
        });
    }

    /**
     * 搜索表单绑定
     * @param {object} opts
     * @returns {void}
     */
    function bindSearch(opts) {
        if (!opts.searchForm) {
            return;
        }
        var $ = jq();
        var $form = $(opts.searchForm);
        FA.form.onSearch(opts.searchForm, function (field) {
            inst.searchWhere = field || {};
            // 树表带条件查询后自动展开，命中的下级节点才能直接看到
            inst.pendingExpand = !!(opts.tree && field && Object.keys(field).length);
            table.reload(null, 1);
        });
        // 重置按钮：表单恢复默认值后按空条件重新查询（原生 reset 不会刷新列表）
        if ($form.length) {
            $form.off('reset.faTable').on('reset.faTable', function () {
                window.setTimeout(function () {
                    if (FA.layui.form && typeof FA.layui.form.render === 'function') {
                        FA.layui.form.render(null, $form.attr('lay-filter'));
                    }
                    inst.searchWhere = {};
                    inst.pendingExpand = false;
                    table.reload(null, 1);
                }, 0);
            });
        }
    }

    /**
     * 工具栏按钮绑定（按钮留在页面中，不交给 layui 模板）
     * @param {object} opts
     * @returns {void}
     */
    function bindToolbar(opts) {
        var $ = jq();
        if (!opts.toolbar) {
            return;
        }
        var $bar = $(opts.toolbar);
        if (!$bar.length) {
            return;
        }
        $bar.off('click.faTable').on('click.faTable', '[data-fa-op]', function (event) {
            event.preventDefault();
            var el = $(this);
            var name = el.attr('data-fa-op');
            var ctx = {
                name: name,
                el: el,
                ids: table.check(),
                rows: table.checkData(),
                opts: opts,
                where: table.where()
            };
            if (opts.ops && typeof opts.ops[name] === 'function') {
                opts.ops[name](ctx);
                return;
            }
            if (ops[name]) {
                ops[name](ctx);
                return;
            }
            FA.modal.error('未定义的操作：' + name);
        });
    }

    /* ============================ 内置动作 ============================ */

    /**
     * 取 ids，未勾选时提示
     * @param {object} ctx
     * @returns {Array|null}
     */
    function needIds(ctx) {
        if (!ctx.ids || ctx.ids.length === 0) {
            FA.modal.msg('请先勾选要操作的数据', {icon: 0});
            return null;
        }
        return ctx.ids;
    }

    ops.add = function (ctx) {
        var url = ctx.opts.addUrl || (ctx.opts.base + '/add');
        FA.modal.open(url, '新增' + (ctx.opts.title || ''), ctx.opts.addArea ? {area: ctx.opts.addArea} : {});
    };

    ops.edit = function (ctx) {
        var url = ctx.opts.editUrl || (ctx.opts.base + '/edit');
        FA.modal.open(FA.append(url, {id: ctx.id}), '编辑' + (ctx.opts.title || ''));
    };

    ops.delete = function (ctx) {
        var ids = ctx.id ? [ctx.id] : needIds(ctx);
        if (!ids) {
            return;
        }
        var url = ctx.opts.deleteUrl || (ctx.opts.base + '/delete');
        FA.modal.confirm('删除后进入回收站（可在回收站恢复），确认删除 ' + ids.length + ' 条数据？', function () {
            FA.request.batch(url, ids, {}, function () {
                table.reload(null, 1);
            });
        });
    };

    ops.batchDelete = function (ctx) {
        var ids = needIds(ctx);
        if (!ids) {
            return;
        }
        var url = ctx.opts.deleteUrl || (ctx.opts.base + '/delete');
        FA.modal.confirm('确认删除选中的 ' + ids.length + ' 条数据？删除后可在回收站恢复。', function () {
            FA.request.batch(url, ids, {}, function () {
                table.reload(null, 1);
            });
        });
    };

    ops.batchStatus = function (ctx) {
        var ids = needIds(ctx);
        if (!ids) {
            return;
        }
        var url = ctx.opts.statusUrl || (ctx.opts.base + '/status');
        FA.modal.prompt({
            title: '批量修改状态',
            fields: [{name: 'status', label: '目标状态', type: 'radio', options: [{value: 1, label: '启用'}, {value: 0, label: '禁用'}]}],
            onSubmit: function (data, close) {
                FA.request.post(url, {ids: ids, status: data.status}, function (resData, res) {
                    close();
                    FA.modal.success(res.msg || '状态已更新', function () {
                        table.reload(null, inst ? inst.curr : 1);
                    });
                });
            }
        });
    };

    ops.batchRestore = function (ctx) {
        var ids = needIds(ctx);
        if (!ids) {
            return;
        }
        var url = ctx.opts.restoreUrl || (ctx.opts.base + '/restore');
        FA.modal.confirm('确认恢复选中的 ' + ids.length + ' 条数据？', function () {
            FA.request.batch(url, ids, {}, function () {
                table.reload(null, inst ? inst.curr : 1);
            });
        });
    };

    ops.batchDestroy = function (ctx) {
        var ids = needIds(ctx);
        if (!ids) {
            return;
        }
        var url = ctx.opts.destroyUrl || (ctx.opts.base + '/destroy');
        FA.modal.confirm('彻底删除后不可恢复，确认删除 ' + ids.length + ' 条数据？', function () {
            FA.request.batch(url, ids, {}, function () {
                table.reload(null, 1);
            });
        });
    };

    ops.batchUnlock = function (ctx) {
        var ids = needIds(ctx);
        if (!ids) {
            return;
        }
        var url = ctx.opts.unlockUrl || (ctx.opts.base + '/unlock');
        FA.modal.confirm('确认解锁选中的 ' + ids.length + ' 个账号（清空登录失败次数）？', function () {
            FA.request.batch(url, ids, {}, function () {
                table.reload(null, inst ? inst.curr : 1);
            });
        });
    };

    ops.restore = function (ctx) {
        var url = ctx.opts.restoreUrl || (ctx.opts.base + '/restore');
        FA.modal.confirm('确认恢复该条数据？', function () {
            FA.request.batch(url, [ctx.id], {}, function () {
                table.reload(null, inst ? inst.curr : 1);
            });
        });
    };

    ops.destroy = function (ctx) {
        var url = ctx.opts.destroyUrl || (ctx.opts.base + '/destroy');
        FA.modal.confirm('彻底删除后不可恢复，确认继续？', function () {
            FA.request.batch(url, [ctx.id], {}, function () {
                table.reload(null, inst ? inst.curr : 1);
            });
        });
    };

    ops.unlock = function (ctx) {
        var url = ctx.opts.unlockUrl || (ctx.opts.base + '/unlock');
        FA.request.batch(url, [ctx.id], {}, function () {
            table.reload(null, inst ? inst.curr : 1);
        });
    };

    ops.export = function (ctx) {
        var url = ctx.opts.exportUrl || (ctx.opts.base + '/export');
        table.download(url, ctx.where);
    };

    ops.expand = function () {
        table.expandAll(true);
    };

    ops.fold = function () {
        table.expandAll(false);
    };

    ops.reload = function () {
        table.reload(null, 1);
    };

    /**
     * 保存排序（读取表格内 name="sort" 的输入框）
     */
    ops.saveSort = function (ctx) {
        var $ = jq();
        var items = [];
        viewEl().find('input.fa-cell-input[name="sort"]').each(function () {
            var el = $(this);
            items.push({id: el.attr('data-id'), sort: parseInt(el.val(), 10) || 0});
        });
        if (items.length === 0) {
            FA.modal.msg('当前列表没有可排序的输入框', {icon: 0});
            return;
        }
        var url = ctx.opts.sortUrl || (ctx.opts.base + '/save_sort');
        // 附带当前筛选条件（where.app）：独立应用的菜单排在应用自己的菜单表
        FA.request.post(url, {items: items, where: ctx.where || {}}, function (resData, res) {
            FA.modal.success(res.msg || '排序已保存', function () {
                table.reload(null, inst ? inst.curr : 1);
            });
        });
    };

    FA.table = table;
    return table;
});
