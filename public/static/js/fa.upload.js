/*
 +----------------------------------------------------------------------
 | FA.upload —— 上传与附件选择封装（基于 layui.upload）
 | 依赖：FA、FA.modal、FA.request、FA.form
 | 后端契约：
 |   POST /admin/upload/upload   参数 type=image|file, module, fieldName, file → {id,url,path,name,size,ext}
 |   POST /admin/upload/remove   参数 ids[]                                   → {count}
 |   GET  /admin/upload/chooser  附件选择器页面（AJAX 时返回表格数据）
 | 视图约定：
 |   <div data-upload="image|images|file" data-target="val_xxx" data-module="avatar" data-text="头像"></div>
 |   <button data-fa-choose="input|file"></button>
 |   window.FA_UPLOAD = {image_ext,file_ext,max_size,upload_url,remove_url,list_url,chooser_url}
 | 样式约定（public/static/css/freeadmin.css）：
 |   单图 .fa-upload-preview>img；多图 .fa-upload-images>.fa-image-item>img+i.fa-image-del
 |   选择器 .fa-upload-grid>.fa-upload-item>img+span.fa-file-name，选中 .fa-upload-on
 +----------------------------------------------------------------------
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
define(['FA', 'fa.modal', 'fa.request', 'fa.form'], function (FA) {
    'use strict';

    var upload = {};

    /** 选择器回调登记（挂在真正打开弹层的 FA 实例上） */
    upload._pending = {};
    upload._index = {};

    /**
     * 页面注入的上传配置
     * @returns {object}
     */
    upload.config = function () {
        var cfg = window.FA_UPLOAD || {};
        return {
            image_ext: cfg.image_ext || 'jpg,jpeg,png,gif,webp,bmp',
            file_ext: cfg.file_ext || 'zip,rar,7z,gz,tar,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv',
            max_size: parseInt(cfg.max_size, 10) || 10485760,
            upload_url: cfg.upload_url || '/admin/upload/upload',
            remove_url: cfg.remove_url || '/admin/upload/remove',
            list_url: cfg.list_url || '/admin/upload/index',
            chooser_url: cfg.chooser_url || '/admin/upload/chooser'
        };
    };

    /**
     * 核心上传（layui upload 组件）
     * @param {object} options
     *   elem      触发元素选择器
     *   type      image|file，默认 image
     *   url       上传地址
     *   module    业务模块名（决定保存目录）
     *   fieldName 文件字段名，默认 file
     *   multiple  是否多选
     *   number    单次最大文件数
     *   exts/accept/size 覆盖默认限制
     *   before/progress/error 透传钩子
     *   onSuccess function(item, res) item={id,url,path,name,size,ext}
     * @returns {boolean}
     */
    upload.run = function (options) {
        var opts = options || {};
        var cfg = upload.config();
        var $ = FA.$;
        var isImage = (opts.type || 'image') !== 'file';
        if (!$ || !opts.elem || !$(opts.elem).length) {
            return false;
        }

        FA.layui.upload.render({
            elem: opts.elem,
            url: FA.url(opts.url || cfg.upload_url),
            accept: opts.accept || (isImage ? 'images' : 'file'),
            exts: opts.exts || String(isImage ? cfg.image_ext : cfg.file_ext).replace(/,/g, '|'),
            size: opts.size || Math.floor(cfg.max_size / 1024),
            multiple: !!opts.multiple,
            number: opts.number || (opts.multiple ? 10 : 1),
            field: opts.fieldName || 'file',
            auto: opts.auto !== false,
            data: {
                type: isImage ? 'image' : 'file',
                module: opts.module || 'default',
                fieldName: opts.fieldName || 'file',
                __token__: FA.config.csrf
            },
            headers: {'X-CSRF-TOKEN': FA.config.csrf},
            before: function (obj) {
                this.faLoad = FA.modal.loading('上传中...');
                if (opts.before) {
                    opts.before(obj);
                }
            },
            progress: function (number) {
                if (opts.progress) {
                    opts.progress(number);
                }
            },
            done: function (res) {
                if (this.faLoad) {
                    this.faLoad();
                }
                if (!res || res.code !== 0) {
                    FA.modal.error((res && res.msg) || '上传失败');
                    if (opts.onFail) {
                        opts.onFail(res || {});
                    }
                    return;
                }
                if (opts.onSuccess) {
                    opts.onSuccess(res.data || {}, res);
                    return;
                }
                FA.modal.success(res.msg || '上传成功');
            },
            error: function () {
                if (this.faLoad) {
                    this.faLoad();
                }
                FA.modal.error('上传请求失败，请检查网络或文件类型');
                if (opts.error) {
                    opts.error();
                }
            }
        });
        return true;
    };

    /**
     * 图片上传
     * @param {object} options
     * @returns {boolean}
     */
    upload.image = function (options) {
        return upload.run(FA.util.extend({type: 'image'}, options || {}));
    };

    /**
     * 文件上传
     * @param {object} options
     * @returns {boolean}
     */
    upload.file = function (options) {
        return upload.run(FA.util.extend({type: 'file'}, options || {}));
    };

    /**
     * 删除附件记录
     * @param {number|string} id
     * @param {Function} [callback]
     * @returns {void}
     */
    upload.remove = function (id, callback) {
        FA.request.post(upload.config().remove_url, {ids: [id]}, function (data, res) {
            FA.modal.success(res.msg || '已删除');
            if (callback) {
                callback(data, res);
            }
        });
    };

    /**
     * 读取/写入目标隐藏域
     * @param {object} opts
     * @returns {jQuery}
     */
    function targetInput(opts) {
        var $ = FA.$;
        if (opts.target) {
            return $('#' + opts.target);
        }
        var $box = $(opts.elem);
        if ($box.find('input[type=hidden]').length) {
            return $box.find('input[type=hidden]').first();
        }
        return $box.prev('input');
    }

    /**
     * 单图上传控件
     * @param {object} options {elem,target,module,text,onChange}
     * @returns {void}
     */
    upload.single = function (options) {
        var opts = options || {};
        var $ = FA.$;
        var $box = $(opts.elem);
        if (!$box.length) {
            return;
        }
        var $input = targetInput(opts);

        /**
         * 写值并重绘预览
         * @param {string} url
         * @returns {void}
         */
        function fill(url) {
            $input.val(url || '');
            $box.find('.fa-upload-preview').html(url === '' ? ''
                : '<img src="' + FA.util.escape(FA.url(url)) + '" data-photo="' + FA.util.escape(FA.url(url)) + '" alt="">'
                + '<i class="layui-icon layui-icon-delete fa-upload-del" title="移除"></i>');
            if (opts.onChange) {
                opts.onChange(url);
            }
        }

        $box.addClass('fa-upload fa-upload-image').html(''
            + '<div class="fa-upload-preview"></div>'
            + '<div class="fa-upload-line">'
            + '<button type="button" class="layui-btn layui-btn-sm layui-btn-primary fa-upload-btn">'
            + '<i class="layui-icon layui-icon-upload-drag"></i> ' + FA.util.escape(opts.text || '选择图片') + '</button>'
            + '</div>'
            + '<input type="file" name="faUploadFile" class="fa-upload-input" accept="image/*">');

        if ($input.val()) {
            fill($input.val());
        }

        $box.on('click', '.fa-upload-btn', function () {
            $box.find('.fa-upload-input').trigger('click');
        });
        $box.on('change', '.fa-upload-input', function () {
            var file = this.files && this.files[0];
            if (!file) {
                return;
            }
            upload.singleRun(file, FA.util.extend({type: 'image'}, opts), function (item) {
                fill(item.url || '');
            });
            $(this).val('');
        });
        $box.on('click', '.fa-upload-del', function () {
            fill('');
        });
        $box.on('click', '.fa-upload-preview img', function () {
            FA.modal.photo($(this).attr('data-photo'));
        });
    };

    /**
     * 直接提交选中的文件（input[type=file] 场景，免按钮绑定）
     * @param {File} file
     * @param {object} opts
     * @param {Function} callback function(item)
     * @param {Function} [fail] 失败回调 function(res)，保证批量上传链路不中断
     * @returns {void}
     */
    upload.singleRun = function (file, opts, callback, fail) {
        var cfg = upload.config();
        var fd = new FormData();
        fd.append('file', file);
        fd.append('type', opts.type || 'image');
        fd.append('module', opts.module || 'default');
        fd.append('fieldName', 'file');
        fd.append('__token__', FA.config.csrf);
        var load = FA.modal.loading('上传中...');
        FA.$.ajax({
            url: FA.url(opts.url || cfg.upload_url),
            type: 'POST',
            data: fd,
            processData: false,
            contentType: false,
            dataType: 'json',
            headers: {'X-CSRF-TOKEN': FA.config.csrf},
            success: function (res) {
                load();
                if (res && res.code === 0) {
                    callback(res.data || {});
                    return;
                }
                FA.modal.error((res && res.msg) || '上传失败');
                if (fail) {
                    fail(res || {});
                }
            },
            error: function () {
                load();
                FA.modal.error('上传请求失败，请检查网络或文件类型');
                if (fail) {
                    fail({code: -1, msg: '上传请求失败'});
                }
            }
        });
    };

    /**
     * 多图上传控件
     * @param {object} options {elem,target,module,text,max,onChange}
     * @returns {void}
     */
    upload.multiple = function (options) {
        var opts = options || {};
        var $ = FA.$;
        var $box = $(opts.elem);
        if (!$box.length) {
            return;
        }
        var $input = targetInput(opts);
        var max = opts.max || 10;

        /**
         * 当前地址数组
         * @returns {Array}
         */
        function urls() {
            return ($input.val() || '').split(',').filter(function (v) {
                return v !== '';
            });
        }

        /**
         * 重绘
         * @returns {void}
         */
        function paint() {
            var html = '';
            urls().forEach(function (url) {
                html += '<div class="fa-image-item" data-url="' + FA.util.escape(url) + '">'
                    + '<img src="' + FA.util.escape(FA.url(url)) + '" alt="" data-photo="' + FA.util.escape(FA.url(url)) + '">'
                    + '<i class="layui-icon layui-icon-close fa-image-del" title="移除"></i>'
                    + '</div>';
            });
            html += '<div class="fa-image-item fa-image-add"><i class="layui-icon layui-icon-add-1"></i></div>';
            $box.find('.fa-upload-images').html(html);
        }

        /**
         * 写值
         * @param {Array} list
         * @returns {void}
         */
        function save(list) {
            $input.val(list.join(','));
            paint();
            if (opts.onChange) {
                opts.onChange(list);
            }
        }

        $box.addClass('fa-upload fa-upload-multiple').html(''
            + '<div class="fa-upload-images"></div>'
            + '<input type="file" name="faUploadFile" class="fa-upload-input" accept="image/*" multiple>');
        paint();

        $box.on('click', '.fa-image-add', function () {
            $box.find('.fa-upload-input').trigger('click');
        });
        $box.on('change', '.fa-upload-input', function () {
            var files = Array.prototype.slice.call(this.files || []);
            var i = 0;
            var next = function () {
                if (i >= files.length) {
                    return;
                }
                if (urls().length >= max) {
                    FA.modal.msg('最多上传 ' + max + ' 张图片', {icon: 0});
                    return;
                }
                upload.singleRun(files[i], FA.util.extend({type: 'image'}, opts), function (item) {
                    if (item.url) {
                        save(urls().concat([item.url]));
                    }
                    i++;
                    next();
                }, function () {
                    // 单个文件失败不阻塞其余文件
                    i++;
                    next();
                });
            };
            next();
            $(this).val('');
        });
        $box.on('click', '.fa-image-del', function () {
            var url = $(this).closest('.fa-image-item').attr('data-url');
            save(urls().filter(function (v) {
                return v !== url;
            }));
        });
        $box.on('click', '.fa-image-item img', function () {
            FA.modal.photo($(this).attr('data-photo'));
        });
    };

    /**
     * 文件上传控件（回填地址 + 下载链接）
     * @param {object} options {elem,target,module,text,onChange}
     * @returns {void}
     */
    upload.box = function (options) {
        var opts = options || {};
        var $ = FA.$;
        var $box = $(opts.elem);
        if (!$box.length) {
            return;
        }
        var $input = targetInput(opts);

        /**
         * 重绘
         * @returns {void}
         */
        function paint() {
            var url = $input.val() || '';
            $box.find('.fa-upload-file').html(url === '' ? '<span class="layui-word-aux">未选择文件</span>'
                : '<a class="fa-table-link" href="' + FA.util.escape(FA.url(url)) + '" target="_blank">'
                + FA.util.escape(url.split('/').pop()) + '</a>'
                + ' <i class="layui-icon layui-icon-close fa-upload-del" title="移除"></i>');
        }

        $box.addClass('fa-upload fa-upload-file-box').html(''
            + '<div class="fa-upload-line">'
            + '<div class="fa-upload-file"></div>'
            + '<button type="button" class="layui-btn layui-btn-sm layui-btn-primary fa-upload-btn">'
            + '<i class="layui-icon layui-icon-upload"></i> ' + FA.util.escape(opts.text || '选择文件') + '</button>'
            + '</div>'
            + '<input type="file" name="faUploadFile" class="fa-upload-input">');
        paint();

        $box.on('click', '.fa-upload-btn', function () {
            $box.find('.fa-upload-input').trigger('click');
        });
        $box.on('change', '.fa-upload-input', function () {
            var file = this.files && this.files[0];
            if (!file) {
                return;
            }
            upload.singleRun(file, FA.util.extend({type: 'file'}, opts), function (item) {
                $input.val(item.url || '');
                paint();
                if (opts.onChange) {
                    opts.onChange(item);
                }
            });
            $(this).val('');
        });
        $box.on('click', '.fa-upload-del', function () {
            $input.val('');
            paint();
            if (opts.onChange) {
                opts.onChange({url: ''});
            }
        });
    };

    /**
     * 打开附件选择器
     * @param {object} options {mime,multiple,module,onDone(items),layer}
     * @returns {boolean}
     */
    upload.choose = function (options) {
        var opts = options || {};
        var cfg = upload.config();
        var host = FA.topFA();
        var token = 'cho_' + String(Date.now()) + String(Math.floor(Math.random() * 100000));

        host.upload._pending[token] = opts;
        var url = FA.append(cfg.chooser_url, {
            mime: opts.mime === undefined ? 'image' : opts.mime,
            multiple: opts.multiple ? 1 : 0,
            module: opts.module || 'default',
            token: token
        });
        host.upload._index[token] = host.modal.open(url, '选择附件', FA.util.extend({
            area: ['900px', '86%'],
            end: function () {
                delete host.upload._pending[token];
                delete host.upload._index[token];
            }
        }, opts.layer || {}));
        return true;
    };

    /**
     * 选择器页面确认（由 iframe 内部调用父窗）
     * @param {string} token
     * @param {Array} items [{id,url,name,ext,size}]
     * @returns {void}
     */
    upload.resolve = function (token, items) {
        var host = FA.topFA();
        var opts = host.upload._pending[token];
        var index = host.upload._index[token];
        delete host.upload._pending[token];
        delete host.upload._index[token];
        if (index !== undefined) {
            host.layui.layer.close(index);
        }
        if (opts && opts.onDone) {
            opts.onDone(items || []);
        }
    };

    /**
     * 选择器：把选中的附件回传给父窗
     * @param {Array} items
     * @returns {void}
     */
    upload.sendBack = function (items) {
        var token = FA.util.query('token');
        try {
            if (window.parent && window.parent.FA && window.parent.FA.upload) {
                window.parent.FA.upload.resolve(token, items);
                return;
            }
        } catch (e) { /* ignore */ }
        FA.modal.error('无法回传选择结果');
    };

    /**
     * 自动初始化容器内的上传控件（[data-upload]）与选择按钮（[data-fa-choose]）
     * @param {string|Element} [scope]
     * @returns {void}
     */
    upload.init = function (scope) {
        var $ = FA.$;
        if (!$) {
            return;
        }
        $(scope || document).find('[data-upload]').each(function () {
            var el = $(this);
            if (el.attr('data-fa-inited') === '1') {
                return;
            }
            el.attr('data-fa-inited', '1');
            var conf = {
                elem: this,
                target: el.attr('data-target') || '',
                module: el.attr('data-module') || 'default',
                text: el.attr('data-text') || '',
                max: parseInt(el.attr('data-max'), 10) || 10
            };
            var kind = el.attr('data-upload') || 'image';
            if (kind === 'images') {
                upload.multiple(conf);
            } else if (kind === 'file') {
                upload.box(conf);
            } else {
                upload.single(conf);
            }
        });

        // 选择按钮：把地址回填进同组输入框
        $(scope || document).find('[data-fa-choose]').each(function () {
            var el = $(this);
            if (el.attr('data-fa-inited') === '1') {
                return;
            }
            el.attr('data-fa-inited', '1');
            el.on('click', function () {
                var $input = el.attr('data-target') ? $('#' + el.attr('data-target'))
                    : el.closest('.layui-input-block,.layui-input-inline').find('input').first();
                var kind = el.attr('data-fa-choose') || 'input';
                upload.choose({
                    mime: kind === 'file' ? '' : 'image',
                    multiple: el.attr('data-multiple') === '1' || $input.attr('data-multiple') === '1',
                    module: el.attr('data-module') || $input.attr('data-module') || 'default',
                    onDone: function (items) {
                        if (!items.length) {
                            return;
                        }
                        $input.val(items.map(function (item) {
                            return item.url;
                        }).join(','));
                        $input.trigger('change');
                        FA.form.render($input.closest('.layui-form').length ? $input.closest('.layui-form') : document);
                    }
                });
            });
        });
    };

    /**
     * CSV / XLSX 导入（CRUD 生成器 --import=1 使用）
     * @param {object} options {elem,result,url,exts,onSuccess}
     * @returns {boolean}
     */
    upload.importRun = function (options) {
        var opts = options || {};
        var $ = FA.$;
        if (!$ || !opts.elem || !$(opts.elem).length) {
            return false;
        }
        var cfg = upload.config();
        var $result = opts.result ? $(opts.result) : $();

        FA.layui.upload.render({
            elem: opts.elem,
            url: FA.url(opts.url),
            accept: 'file',
            exts: opts.exts || 'csv|txt|xlsx',
            size: Math.floor(cfg.max_size / 1024),
            field: 'file',
            data: {__token__: FA.config.csrf, module: 'import', type: 'file', fieldName: 'file'},
            headers: {'X-CSRF-TOKEN': FA.config.csrf},
            choose: function (obj) {
                obj.preview(function (index, file) {
                    $result.html('<div class="fa-form-tip">正在导入 ' + FA.util.escape(file.name) + ' ...</div>');
                });
            },
            done: function (res) {
                if (!res || res.code !== 0) {
                    $result.html('<div class="fa-form-error">' + FA.util.escape((res && res.msg) || '导入失败') + '</div>');
                    FA.modal.error((res && res.msg) || '导入失败');
                    return;
                }
                var data = res.data || {};
                var html = '<div class="fa-form-tip">' + FA.util.escape(res.msg || '导入完成') + '</div>';
                if (data.errors && data.errors.length) {
                    html += '<div class="fa-form-error"><ul>';
                    data.errors.forEach(function (msg) {
                        html += '<li>' + FA.util.escape(msg) + '</li>';
                    });
                    html += '</ul></div>';
                }
                $result.html(html);
                FA.modal.success(res.msg || '导入完成');
                if (opts.onSuccess) {
                    opts.onSuccess(data, res);
                }
            },
            error: function () {
                $result.html('<div class="fa-form-error">上传请求失败，请检查网络或文件格式</div>');
                FA.modal.error('上传请求失败');
            }
        });
        return true;
    };

    // CRUD 生成脚本调用 FA.upload.import({...})，import 为保留字，使用括号写法保证兼容
    upload['import'] = upload.importRun;
    upload.importFile = upload.importRun;

    FA.upload = upload;
    return upload;
});
