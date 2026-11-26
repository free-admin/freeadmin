/*
 +----------------------------------------------------------------------
 | FA.region —— 省市区三级联动组件
 | 依赖：FA、FA.request、FA.form
 | 后端契约：GET /{app}/region/children?pid=0 → [{id,pid,name,code,level}]
 | 用法一（声明式）：
 |   <div data-fa-region data-names="province,city,district" data-value='["330000","330100","330106"]'></div>
 | 用法二（JS）：
 |   FA.region.cascade({elem:'#region-box', value:['330000','330100',''], onChange:function(values){}});
 +----------------------------------------------------------------------
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
define(['FA', 'fa.request', 'fa.form'], function (FA) {
    'use strict';

    var region = {};

    /** pid => 子级列表缓存 */
    region.cache = {};

    /**
     * 加载某区域的启用下级
     * @param {number} pid
     * @param {Function} callback function(list)
     * @returns {void}
     */
    region.load = function (pid, callback) {
        pid = parseInt(pid, 10) || 0;
        if (region.cache[pid]) {
            callback(region.cache[pid]);
            return;
        }
        FA.request.get('/' + FA.config.app + '/region/children', {pid: pid}, function (data) {
            region.cache[pid] = data || [];
            callback(region.cache[pid]);
        }, {silent: true});
    };

    /**
     * 填充单个下拉
     * @param {string|Element} elem
     * @param {number} pid
     * @param {string|number} value
     * @param {string} placeholder
     * @param {Function} [callback]
     * @returns {void}
     */
    region.fill = function (elem, pid, value, placeholder, callback) {
        var $ = FA.$;
        var el = $(elem);
        if (!el.length) {
            return;
        }
        region.load(pid, function (list) {
            var html = '<option value="">' + FA.util.escape(placeholder || '请选择') + '</option>';
            (list || []).forEach(function (item) {
                html += '<option value="' + FA.util.escape(item.id) + '">' + FA.util.escape(item.name) + '</option>';
            });
            el.html(html);
            if (value !== undefined && value !== null && value !== '') {
                el.val(String(value));
            }
            FA.form.render(el, 'select');
            if (callback) {
                callback(list || []);
            }
        });
    };

    /**
     * 渲染三级联动
     * @param {object} options
     *   elem     容器选择器
     *   names    三个下拉的字段名，默认 ['province','city','district']
     *   labels   三个下拉的占位文案，默认 ['省/直辖市','市','区/县']
     *   value    回显值（区域 ID 数组），如 ['330000','330100','330106']
     *   onChange 选择变化回调 function(values)
     * @returns {void}
     */
    region.cascade = function (options) {
        var opts = options || {};
        var $ = FA.$;
        var $box = $(opts.elem);
        if (!$box.length) {
            return;
        }
        var names  = opts.names || ['province', 'city', 'district'];
        var labels = opts.labels || ['省/直辖市', '市', '区/县'];
        var chosen = ['', '', ''];
        var html = '';

        for (var i = 0; i < 3; i++) {
            html += '<div class="layui-input-inline fa-region-item" style="width:32%;margin-right:1%">'
                + '<select name="' + FA.util.escape(names[i]) + '" data-level="' + (i + 1) + '"></select>'
                + '</div>';
        }
        $box.addClass('fa-region').html(html);

        /**
         * 第 i 级下拉（0 基）
         * @param {number} i
         * @returns {object}
         */
        function sel(i) {
            return $box.find('select[data-level="' + (i + 1) + '"]');
        }

        /**
         * 通知变化
         * @returns {void}
         */
        function emit() {
            $box.attr('data-value', JSON.stringify(chosen.slice()));
            if (opts.onChange) {
                opts.onChange(chosen.slice());
            }
        }

        /**
         * 重置第 i 级之后的层级
         * @param {number} i
         * @returns {void}
         */
        function reset(i) {
            for (var k = i; k < 3; k++) {
                sel(k).html('<option value="">' + FA.util.escape(labels[k]) + '</option>');
                FA.form.render(sel(k), 'select');
                chosen[k] = '';
            }
        }

        /**
         * 加载第 i 级选项
         * @param {number} i
         * @param {number} pid
         * @param {string} value
         * @returns {void}
         */
        function loadLevel(i, pid, value) {
            region.fill(sel(i), pid, value, labels[i], function () {
                chosen[i] = sel(i).val() || '';
                emit();
                reset(i + 1);
                if (chosen[i] !== '' && i < 2) {
                    loadLevel(i + 1, chosen[i], '');
                }
            });
        }

        sel(0).on('change', function () {
            chosen[0] = $(this).val() || '';
            reset(1);
            emit();
            if (chosen[0] !== '') {
                loadLevel(1, chosen[0], '');
            }
        });
        sel(1).on('change', function () {
            chosen[1] = $(this).val() || '';
            reset(2);
            emit();
            if (chosen[1] !== '') {
                loadLevel(2, chosen[1], '');
            }
        });
        sel(2).on('change', function () {
            chosen[2] = $(this).val() || '';
            emit();
        });

        // 初始回显：逐级加载
        var values = Array.isArray(opts.value) ? opts.value : [];
        reset(0);
        (function init(i) {
            var pid = i === 0 ? 0 : chosen[i - 1];
            if (i > 0 && pid === '') {
                reset(i);
                return;
            }
            region.fill(sel(i), pid, values[i] || '', labels[i], function () {
                chosen[i] = sel(i).val() || '';
                if (i < 2) {
                    init(i + 1);
                } else {
                    emit();
                }
            });
        })(0);
    };

    /**
     * 自动初始化 [data-fa-region] 容器
     * @param {string|Element} [scope]
     * @returns {void}
     */
    region.init = function (scope) {
        var $ = FA.$;
        $(scope || document).find('[data-fa-region]').each(function () {
            var el = $(this);
            if (el.data('fa-region-init')) {
                return;
            }
            el.data('fa-region-init', 1);
            var names = (el.attr('data-names') || 'province,city,district').split(',');
            var value = [];
            try {
                value = JSON.parse(el.attr('data-value') || '[]');
            } catch (e) {
                value = [];
            }
            region.cascade({elem: el, names: names, value: value});
        });
    };

    /**
     * 清空联动缓存（区域维护后调用）
     * @returns {void}
     */
    region.clear = function () {
        region.cache = {};
    };

    FA.region = region;

    FA.$(function () {
        region.init(document);
    });

    return region;
});