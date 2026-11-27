/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 附件管理页面脚本
 | 覆盖动作：index（附件列表 + 上传）、chooser（附件选择器弹窗）
 | 后端契约（动作名逐字匹配）：
 |   GET  /admin/upload/index      分页列表（keyword/mime/ext/module/app/create_time_start/_end）
 |   POST /admin/upload/upload     type=image|file, module, fieldName, file → {id,url,path,name,size,ext}
 |   POST /admin/upload/remove     ids[]（记录 + 物理文件，先登记回收站）
 |   GET  /admin/upload/chooser    弹窗页面；AJAX 时返回同一份列表数据
 | 页面注入：window.FA_UPLOAD（列表页）、window.FA_CHOOSER（选择器）
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request', 'fa.upload'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/upload';
    var cfg = FA.upload.config();

    /** 图片后缀表（用于列表缩略与选择器展示） */
    var IMAGE_EXTS = String(cfg.image_ext).split(',').map(function (v) {
        return v.replace(/^\s+|\s+$/g, '').toLowerCase();
    });

    /**
     * 是否图片附件
     * @param {string} ext
     * @returns {boolean}
     */
    function isImage(ext) {
        return IMAGE_EXTS.indexOf(String(ext || '').toLowerCase()) >= 0;
    }

    /**
     * 客户端预检：后缀与大小（服务端仍执行后缀/MIME/目录穿越三重校验）
     * @param {File} file
     * @param {string} type image|file
     * @returns {boolean}
     */
    function checkFile(file, type) {
        var list = type === 'file' ? String(cfg.file_ext).split(',') : IMAGE_EXTS;
        var ext = String(file.name || '').split('.').pop().toLowerCase();
        if (list.indexOf(ext) < 0) {
            FA.modal.error('【' + file.name + '】格式不符，仅允许：' + list.join('、'));
            return false;
        }
        if (file.size > cfg.max_size) {
            FA.modal.error('【' + file.name + '】超出大小限制（' + Math.floor(cfg.max_size / 1048576) + 'MB）');
            return false;
        }
        return true;
    }

    /**
     * 依次上传文件列表
     * @param {Array} files File 列表
     * @param {string} type image|file
     * @param {string} module 业务模块
     * @param {Function} done function(items)
     * @returns {void}
     */
    function uploadFiles(files, type, module, done) {
        var i = 0;
        var items = [];

        /**
         * 处理下一个文件
         * @returns {void}
         */
        function next() {
            if (i >= files.length) {
                done(items);
                return;
            }
            var file = files[i];
            i++;
            if (!checkFile(file, type)) {
                next();
                return;
            }
            FA.upload.singleRun(file, {type: type, module: module}, function (item) {
                if (item && item.url) {
                    items.push(item);
                }
                next();
            }, function () {
                next();
            });
        }

        next();
    }

    /**
     * 调起系统文件选择框并上传
     * @param {string} type image|file
     * @param {string} module 业务模块
     * @param {boolean} multiple 是否多选
     * @param {Function} done function(items)
     * @returns {void}
     */
    function pickFiles(type, module, multiple, done) {
        var $ = FA.$;
        var input = document.createElement('input');
        input.type = 'file';
        input.name = 'file';
        input.style.display = 'none';
        if (type !== 'file') {
            input.accept = 'image/*';
        }
        if (multiple) {
            input.multiple = 'multiple';
        }
        document.body.appendChild(input);
        $(input).on('change', function () {
            var files = Array.prototype.slice.call(this.files || []);
            if (input.parentNode) {
                input.parentNode.removeChild(input);
            }
            uploadFiles(files, type, module, done);
        });
        input.click();
    }

    /* ---------------------------- 附件列表 ---------------------------- */

    function renderList() {
        // 删除接口名为 remove，同步行按钮的权限标识（默认推导为 admin/upload/delete）
        FA.table.tool('delete', {auth: FA.config.app + '/upload/remove'});

        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '附件',
            pk: 'id',
            titleField: 'origin_name',
            deleteUrl: base + '/remove',
            cols: [
                {type: 'checkbox'},
                {field: 'id', title: 'ID', width: 80},
                {
                    field: 'url', title: '预览', width: 110, align: 'center', templet: function (row) {
                        var url = row.url || row.path;
                        if (!url) {
                            return '<span class="layui-word-aux">-</span>';
                        }
                        if (isImage(row.ext)) {
                            return '<img class="fa-table-thumb" src="' + FA.util.escape(FA.url(url))
                                + '" data-photo="' + FA.util.escape(FA.url(url)) + '" alt="">';
                        }
                        return '<a class="fa-table-link" href="' + FA.util.escape(FA.url(url))
                            + '" target="_blank">' + FA.util.escape(row.ext || '下载') + '</a>';
                    }
                },
                {field: 'origin_name', title: '原始文件名', minWidth: 220, cut: 32},
                {field: 'ext', title: '后缀', width: 80, align: 'center'},
                {field: 'size_text', title: '大小', width: 100, align: 'center'},
                {field: 'module', title: '模块', width: 110, align: 'center'},
                {field: 'app', title: '应用', width: 90, align: 'center'},
                {field: 'storage', title: '存储方式', width: 100, align: 'center'},
                {field: 'create_text', title: '上传时间', width: 170}
            ],
            operate: ['delete'],
            operateWidth: 90,
            ops: {
                uploadImage: function () {
                    pickFiles('image', 'default', true, function (items) {
                        finishUpload(items);
                    });
                },
                uploadFile: function () {
                    pickFiles('file', 'default', false, function (items) {
                        finishUpload(items);
                    });
                }
            }
        });
    }

    /**
     * 上传完成后的统一处理
     * @param {Array} items
     * @returns {void}
     */
    function finishUpload(items) {
        if (!items.length) {
            return;
        }
        FA.modal.success('已上传 ' + items.length + ' 个附件', function () {
            FA.table.reload(null, 1);
        });
    }

    /* ---------------------------- 附件选择器 ---------------------------- */

    function renderChooser() {
        var $ = FA.$;
        var conf = window.FA_CHOOSER || {};
        var multiple = Number(conf.multiple) === 1;
        var state = {page: 1, limit: 12, count: 0, keyword: ''};
        var picked = {};
        var order = [];

        /**
         * 已选条目
         * @returns {Array}
         */
        function selected() {
            return order.map(function (id) {
                return picked[id];
            });
        }

        /**
         * 更新底部计数与确定按钮状态
         * @returns {void}
         */
        function refreshTip() {
            var list = selected();
            $('#fa-chooser-tip').text('已选 ' + list.length + ' 个' + (multiple ? '' : '（单选）'));
            $('#fa-chooser-confirm').toggleClass('layui-btn-disabled', list.length === 0);
        }

        /**
         * 渲染网格
         * @param {Array} rows
         * @returns {void}
         */
        function paint(rows) {
            var html = '';
            rows.forEach(function (row) {
                var url = row.url || row.path;
                var name = row.origin_name || row.save_name || url;
                html += '<div class="fa-upload-item' + (picked[row.id] ? ' fa-upload-on' : '')
                    + '" data-id="' + FA.util.escape(row.id) + '" data-url="' + FA.util.escape(url)
                    + '" data-name="' + FA.util.escape(name) + '" data-ext="' + FA.util.escape(row.ext)
                    + '" data-size="' + FA.util.escape(row.size) + '" title="' + FA.util.escape(name) + '">';
                if (isImage(row.ext)) {
                    html += '<img src="' + FA.util.escape(FA.url(url)) + '" alt="">';
                } else {
                    html += '<div class="fa-chooser-file"><i class="layui-icon layui-icon-file"></i></div>';
                }
                html += '<span class="fa-file-name">' + FA.util.escape(name) + '</span></div>';
            });
            $('#fa-chooser-grid').html(html === ''
                ? '<div class="layui-word-aux" style="padding:20px;">没有可选附件，可直接上传新文件</div>' : html);
            paintPage();
            refreshTip();
        }

        /**
         * 渲染分页
         * @returns {void}
         */
        function paintPage() {
            if (state.count <= state.limit) {
                $('#fa-chooser-pager').html('');
                return;
            }
            FA.layui.laypage.render({
                elem: 'fa-chooser-pager',
                count: state.count,
                curr: state.page,
                limit: state.limit,
                layout: ['count', 'prev', 'page', 'next'],
                jump: function (obj, first) {
                    if (first) {
                        return;
                    }
                    state.page = obj.curr;
                    load();
                }
            });
        }

        /**
         * 拉取附件数据
         * @returns {void}
         */
        function load() {
            FA.request.get(conf.list_url || (base + '/chooser'), {
                page: state.page,
                limit: state.limit,
                mime: conf.mime || '',
                keyword: state.keyword
            }, function (data, res) {
                paint(data || []);
            });
        }

        /**
         * 勾选/取消勾选
         * @param {jQuery} el 条目节点
         * @returns {void}
         */
        function toggle(el) {
            var id = el.attr('data-id');
            var item = {
                id: parseInt(id, 10),
                url: el.attr('data-url'),
                name: el.attr('data-name'),
                ext: el.attr('data-ext'),
                size: parseInt(el.attr('data-size'), 10) || 0
            };
            if (picked[id]) {
                delete picked[id];
                order = order.filter(function (v) {
                    return v !== id;
                });
                el.removeClass('fa-upload-on');
            } else {
                if (!multiple) {
                    Object.keys(picked).forEach(function (key) {
                        delete picked[key];
                    });
                    order = [];
                    $('#fa-chooser-grid').find('.fa-upload-on').removeClass('fa-upload-on');
                }
                picked[id] = item;
                order.push(id);
                el.addClass('fa-upload-on');
            }
            refreshTip();
        }

        $('#fa-chooser-grid').on('click', '.fa-upload-item', function () {
            toggle($(this));
        });
        $('#fa-chooser-grid').on('dblclick', '.fa-upload-item', function () {
            toggle($(this));
            var list = selected();
            if (list.length) {
                confirm();
            }
        });

        /**
         * 回传选中结果并关闭弹层
         * @returns {void}
         */
        function confirm() {
            var list = selected();
            if (!list.length) {
                FA.modal.msg('请先选择附件', {icon: 0});
                return;
            }
            FA.upload.sendBack(list);
        }

        $('#fa-chooser-confirm').on('click', confirm);

        FA.form.onSearch('#search-form', function (field) {
            state.keyword = field.keyword || '';
            state.page = 1;
            load();
        });

        $(document).on('click', '.fa-chooser-head [data-fa-op="uploadImage"]', function () {
            pickFiles(conf.mime === 'file' ? 'file' : 'image', conf.module || 'default', multiple, function (items) {
                if (!items.length) {
                    return;
                }
                // 新上传的附件直接选中，减少一次查找
                state.page = 1;
                load();
                items.forEach(function (item) {
                    var id = String(item.id);
                    if (!picked[id]) {
                        picked[id] = {
                            id: item.id,
                            url: item.url,
                            name: item.name || item.origin_name || '',
                            ext: item.ext || '',
                            size: parseInt(item.size, 10) || 0
                        };
                        order.push(id);
                    }
                    if (!multiple) {
                        Object.keys(picked).forEach(function (key) {
                            if (key !== id) {
                                delete picked[key];
                            }
                        });
                        order = [id];
                    }
                });
                refreshTip();
            });
        });

        load();
    }

    /* ---------------------------- 入口 ---------------------------- */

    if (FA.config.action === 'chooser') {
        renderChooser();
    } else if (FA.config.action !== 'upload' && FA.config.action !== 'remove') {
        renderList();
    }

    return {base: base};
});
