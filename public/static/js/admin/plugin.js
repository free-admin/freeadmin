/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
/*
 +----------------------------------------------------------------------
 | 本地插件页面脚本
 | 覆盖动作：index（插件列表）、settings（插件设置表单）
 | 后端契约：
 |   GET  /admin/plugin/index       分页列表（keyword/status）
 |   POST /admin/plugin/install     上传安装（file=zip）
 |   POST /admin/plugin/upgrade     上传升级（file=zip）
 |   POST /admin/plugin/status      ids[]/code + status（FA.table 状态开关自动调用）
 |   POST /admin/plugin/uninstall   code + purge（0 保留数据 / 1 清理数据）
 |   GET  /admin/plugin/settings    设置页；POST 保存
 +----------------------------------------------------------------------
 */
define(['FA', 'fa.table', 'fa.form', 'fa.modal', 'fa.request', 'fa.upload'], function (FA) {
    'use strict';

    var base = '/' + FA.config.app + '/plugin';

    /**
     * 卸载插件（可选是否清理业务数据）
     * @param {object} row
     * @returns {void}
     */
    function uninstall(row) {
        FA.modal.prompt({
            title: '卸载插件「' + row.name + '」',
            fields: [{
                name: 'purge',
                label: '业务数据',
                type: 'radio',
                options: [
                    {value: 0, label: '保留数据（推荐）'},
                    {value: 1, label: '同时清理（执行插件 uninstall.sql）'}
                ]
            }],
            onSubmit: function (data, close) {
                FA.request.post(base + '/uninstall', {code: row.code, purge: data.purge}, function (resData, res) {
                    close();
                    FA.modal.success(res.msg || '插件已卸载', function () {
                        FA.table.reload(null, 1);
                    });
                });
            }
        });
    }

    function renderList() {
        FA.table.tool('settings', {
            text: '设置',
            className: 'layui-btn-primary',
            icon: 'layui-icon-set',
            auth: FA.config.app + '/plugin/settings',
            handler: function (row) {
                if (!Number(row.has_settings)) {
                    FA.modal.msg('该插件没有可配置的设置项', {icon: 0});
                    return;
                }
                FA.modal.open(base + '/settings?code=' + encodeURIComponent(row.code), '插件设置 - ' + row.name);
            }
        });
        FA.table.tool('uninstall', {
            text: '卸载',
            className: 'layui-btn-danger',
            icon: 'layui-icon-delete',
            auth: FA.config.app + '/plugin/uninstall',
            handler: function (row) {
                uninstall(row);
            }
        });

        FA.table.render({
            elem: '#table',
            url: base + '/index',
            searchForm: '#search-form',
            toolbar: '#toolbar',
            title: '插件',
            pk: 'code',
            titleField: 'name',
            cols: [
                {field: 'code', title: '插件标识', width: 170},
                {field: 'name', title: '名称', width: 160, cut: 20},
                {field: 'version', title: '版本', width: 90, align: 'center'},
                {
                    field: 'license_text', title: '授权', width: 80, align: 'center',
                    tag: true, colors: {'商业': 'layui-bg-orange', '免费': 'layui-bg-green'}
                },
                {
                    field: 'status', title: '状态', width: 90, align: 'center',
                    switch: true, options: {1: '启用', 0: '停用'}
                },
                {field: 'source_text', title: '来源', width: 90, align: 'center'},
                {field: 'installed_text', title: '安装时间', width: 170},
                {field: 'description', title: '描述', minWidth: 220, cut: 40}
            ],
            operate: ['settings', 'uninstall'],
            operateWidth: 190
        });
    }

    /**
     * 上传安装/升级
     * @param {string} elem 按钮
     * @param {string} url  接口
     * @param {string} tip  成功提示
     * @returns {void}
     */
    function bindUpload(elem, url, tip) {
        FA.upload.run({
            elem: elem,
            type: 'file',
            url: url,
            exts: 'zip',
            size: 51200,
            onSuccess: function (data, res) {
                FA.modal.success(res.msg || tip, function () {
                    FA.table.reload(null, 1);
                });
            }
        });
    }

    var action = FA.config.action;
    if (action === 'settings') {
        FA.form.submit({url: base + '/settings', elem: '#settings-form'});
    } else {
        bindUpload('#fa-install-btn', base + '/install', '安装成功');
        bindUpload('#fa-upgrade-btn', base + '/upgrade', '升级成功');
        renderList();
    }

    return {base: base};
});
