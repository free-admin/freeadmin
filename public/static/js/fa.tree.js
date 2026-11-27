/*
 +----------------------------------------------------------------------
 | FA.tree —— 树形控件封装（权限节点树 / 菜单树）
 | 依赖：FA、FA.modal、FA.request、FA.form
 | 数据结构（NodeService::nodeTree / MenuService::listTree）：
 |   [{id,title,children:[{id:'g_admin_x',title,children:[{id:12,title,sign}]}]}]
 | 分组节点 id 为字符串，真实节点 id 为数字 → 保存时只取数字
 +----------------------------------------------------------------------
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
define(['FA', 'fa.modal', 'fa.request', 'fa.form'], function (FA) {
    'use strict';

    var tree = {};

    /** 实例登记：elem → {filter, opts} */
    tree.insts = {};

    /**
     * 预处理数据：回填勾选与展开状态
     * @param {Array} data
     * @param {Array} checked
     * @param {boolean} spread
     * @param {string} idKey
     * @returns {Array}
     */
    function prepare(data, checked, spread, idKey) {
        var map = {};
        (checked || []).forEach(function (id) {
            map[String(id)] = true;
        });
        (data || []).forEach(function (node) {
            var key = String(node[idKey || 'id']);
            node.checked = !!map[key] || (node.checked === true);
            if (node.children && node.children.length) {
                node.spread = !!spread;
                prepare(node.children, checked, spread, idKey || 'id');
                // 子节点被勾选时，父节点同步勾选（仅视觉联动，保存仍取数字 id）
                var all = true;
                node.children.forEach(function (child) {
                    if (!child.checked) {
                        all = false;
                    }
                });
                if (all && Object.keys(map).length) {
                    node.checked = true;
                }
            }
        });
        return data;
    }

    /**
     * 渲染树
     * @param {object} options
     *   elem     容器选择器，默认 #fa-node-tree
     *   data     树数据
     *   checked  已勾选 id 数组
     *   spread   是否默认展开全部
     *   checkbox 是否显示复选框，默认 true
     *   showLine 是否显示连接树线，默认 false
     *   onCheck  勾选变化回调 function(ids, numericIds)
     *   onClick  节点点击回调 function(node)
     * @returns {object|null} layui tree 实例
     * 说明：layui 2.11 的 tree 父子勾选始终联动（无 checkStrictly 选项），
     *       因此分组节点（字符串 id）会被自动勾选，保存时统一只取数字 id
     */
    tree.render = function (options) {
        var opts = FA.util.extend({
            elem: '#fa-node-tree',
            data: [],
            checked: [],
            spread: true,
            checkbox: true,
            showLine: false,
            idKey: 'id'
        }, options || {});
        var $ = FA.$;
        if (!$ || !opts.data) {
            return null;
        }
        var $box = $(opts.elem);
        if (!$box.length) {
            return null;
        }
        $box.addClass('fa-tree-box').html('');
        prepare(opts.data, opts.checked, opts.spread, opts.idKey);

        var config = {
            elem: opts.elem,
            data: opts.data,
            showCheckbox: opts.checkbox !== false,
            showLine: !!opts.showLine,
            onlyIconControl: opts.onlyIconControl !== false,
            customName: {id: opts.idKey, title: 'title', children: 'children'},
            oncheck: function () {
                emit(opts);
            }
        };
        if (opts.onClick) {
            config.onclick = function (node) {
                opts.onClick(node && node.data ? node.data : node);
            };
        }
        if (opts.edit) {
            config.edit = opts.edit;
        }
        var inst = FA.layui.tree.render(config);
        tree.insts[opts.elem] = {inst: inst, opts: opts};
        emit(opts);
        return inst;
    };

    /**
     * 触发勾选变化回调
     * @param {object} opts
     * @returns {void}
     */
    function emit(opts) {
        if (!opts.onCheck) {
            return;
        }
        var ids = tree.checked(opts.elem, false);
        opts.onCheck(ids, tree.checked(opts.elem, true), opts);
    }

    /**
     * 取勾选的节点 id
     * @param {string|Element} [elem]
     * @param {boolean} [numericOnly] 仅返回数字 id（真实节点）
     * @returns {Array}
     */
    tree.checked = function (elem, numericOnly) {
        var $ = FA.$;
        var ids = [];
        $(elem || '#fa-node-tree').find('input[same="layuiTreeCheck"]:checked').each(function () {
            var value = String($(this).val());
            if (numericOnly && !/^\d+$/.test(value)) {
                return;
            }
            if (ids.indexOf(value) < 0) {
                ids.push(value);
            }
        });
        return ids;
    };

    /**
     * 全部真实节点 id（数字）
     * @param {string|Element} [elem]
     * @returns {Array}
     */
    tree.allIds = function (elem) {
        var $ = FA.$;
        var ids = [];
        $(elem || '#fa-node-tree').find('input[same="layuiTreeCheck"]').each(function () {
            var value = String($(this).val());
            if (/^\d+$/.test(value)) {
                ids.push(value);
            }
        });
        return ids;
    };

    /**
     * 重新渲染复选框外观（layui 依据 input 的 checked 属性重绘）
     * @param {jQuery} $box
     * @returns {void}
     */
    function repaint($box) {
        var filter = $box.find('.layui-tree').attr('lay-filter');
        if (filter) {
            FA.layui.form.render('checkbox', filter);
            return;
        }
        FA.layui.form.render('checkbox');
    }

    /**
     * 展开 / 收起全部
     * @param {string|Element} [elem]
     * @param {boolean} open
     * @returns {void}
     */
    tree.spreadAll = function (elem, open) {
        var $ = FA.$;
        var $box = $(elem || '#fa-node-tree');
        $box.find('.layui-tree-pack').css('display', open ? 'block' : 'none');
        $box.find('.layui-tree-set').each(function () {
            var el = $(this);
            if (!el.children('.layui-tree-pack').length) {
                return;
            }
            el.toggleClass('layui-tree-spread', !!open);
            var icon = el.children('.layui-tree-entry').find('.layui-tree-iconClick .layui-icon');
            if (!icon.length) {
                return;
            }
            icon.removeClass(open ? 'layui-icon-addition' : 'layui-icon-subtraction')
                .addClass(open ? 'layui-icon-subtraction' : 'layui-icon-addition');
        });
    };

    /**
     * 全选 / 全不选
     * @param {string|Element} [elem]
     * @param {boolean} flag
     * @returns {void}
     */
    tree.setAll = function (elem, flag) {
        var $ = FA.$;
        var $box = $(elem || '#fa-node-tree');
        $box.find('input[same="layuiTreeCheck"]').each(function () {
            var el = $(this);
            if (el.prop('disabled')) {
                return;
            }
            el.prop('checked', !!flag);
        });
        repaint($box);
        if (tree.insts[elem]) {
            emit(tree.insts[elem].opts);
        }
    };

    /**
     * 反选
     * @param {string|Element} [elem]
     * @returns {void}
     */
    tree.invert = function (elem) {
        var $ = FA.$;
        var $box = $(elem || '#fa-node-tree');
        $box.find('input[same="layuiTreeCheck"]').each(function () {
            var el = $(this);
            if (el.prop('disabled')) {
                return;
            }
            el.prop('checked', !el.prop('checked'));
        });
        repaint($box);
        if (tree.insts[elem]) {
            emit(tree.insts[elem].opts);
        }
    };

    /**
     * 勾选指定节点
     * @param {string|Element} elem
     * @param {Array} ids
     * @returns {void}
     */
    tree.setChecked = function (elem, ids) {
        var $ = FA.$;
        var map = {};
        (ids || []).forEach(function (id) {
            map[String(id)] = true;
        });
        var $box = $(elem || '#fa-node-tree');
        $box.find('input[same="layuiTreeCheck"]').each(function () {
            var el = $(this);
            el.prop('checked', !!map[String(el.val())]);
        });
        repaint($box);
        if (tree.insts[elem]) {
            emit(tree.insts[elem].opts);
        }
    };

    /**
     * 统计已选数量（真实节点）
     * @param {string|Element} [elem]
     * @returns {number}
     */
    tree.count = function (elem) {
        return tree.checked(elem, true).length;
    };

    /**
     * 写入隐藏域并更新计数文案
     * @param {object} config {tree:'#fa-node-tree', input:'#fa-node-ids', tip:'#fa-check-count', text:'已选 %s 个节点'}
     * @returns {Array} 数字 id 数组
     */
    tree.sync = function (config) {
        var opts = config || {};
        var $ = FA.$;
        var ids = tree.checked(opts.tree, true).map(function (v) {
            return parseInt(v, 10);
        });
        if (opts.input) {
            $(opts.input).val(ids.join(','));
        }
        if (opts.tip) {
            $(opts.tip).text((opts.text || '已选 %s 个节点').replace('%s', ids.length));
        }
        return ids;
    };

    FA.tree = tree;
    return tree;
});
