<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | 独立权限脚手架：应用内视图模板（管理员/部门/角色/主体绑定）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

/**
 * 独立权限页面视图模板
 * 所有模板由 AppAuthScaffold::files() 写入 app/{app}/view 目录，
 * 变量由生成的控制器通过 BaseAdminController::page() 传入。
 */
class AppAuthScaffoldView
{
    /**
     * 管理员列表页
     * @return string
     */
    public static function adminIndex(): string
    {
        return <<<'HTML'
<!-- 管理员列表页（独立权限体系，由 php think freeadmin:app 生成） -->
<div class="fa-block">
    <form class="layui-form fa-search-form" id="search-form" lay-filter="search-form">
        <div class="layui-form-item">
            <div class="layui-inline">
                <label class="layui-form-label">账号</label>
                <div class="layui-input-inline" style="width:140px">
                    <input type="text" name="username" class="layui-input" placeholder="请输入登录账号" autocomplete="off">
                </div>
            </div>
            <div class="layui-inline">
                <label class="layui-form-label">昵称</label>
                <div class="layui-input-inline" style="width:140px">
                    <input type="text" name="nickname" class="layui-input" placeholder="请输入昵称" autocomplete="off">
                </div>
            </div>
            {if condition="$subject_enabled && $is_super"}
            <div class="layui-inline">
                <label class="layui-form-label">{$subject_title|htmlentities}</label>
                <div class="layui-input-inline" style="width:160px">
                    <select name="subject_id">
                        <option value="">全部</option>
                        {volist name="subjects" id="vo"}
                        <option value="{$vo.id}">{$vo.name|htmlentities}</option>
                        {/volist}
                    </select>
                </div>
            </div>
            {/if}
            <div class="layui-inline">
                <label class="layui-form-label">状态</label>
                <div class="layui-input-inline" style="width:110px">
                    <select name="status">
                        <option value="">全部</option>
                        <option value="1">启用</option>
                        <option value="0">禁用</option>
                    </select>
                </div>
            </div>
            <div class="layui-inline">
                <button type="button" class="layui-btn" lay-submit lay-filter="fa-search"><i class="layui-icon layui-icon-search"></i> 查询</button>
                <button type="reset" class="layui-btn layui-btn-primary">重置</button>
            </div>
        </div>
    </form>

    <div class="fa-toolbar" id="toolbar">
        <button type="button" class="layui-btn layui-btn-sm" data-auth="{$app_name}/admin/add" data-fa-op="add">
            <i class="layui-icon layui-icon-add-1"></i> 新增管理员
        </button>
        <button type="button" class="layui-btn layui-btn-sm layui-btn-danger" data-auth="{$app_name}/admin/delete" data-fa-op="batchDelete">
            <i class="layui-icon layui-icon-delete"></i> 批量删除
        </button>
        <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" data-auth="{$app_name}/admin/status" data-fa-op="batchStatus">
            <i class="layui-icon layui-icon-ok-circle"></i> 批量启用/禁用
        </button>
        <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" data-auth="{$app_name}/admin/unlock" data-fa-op="batchUnlock">
            <i class="layui-icon layui-icon-unlink"></i> 批量解锁
        </button>
    </div>

    <table class="layui-hide" id="table" lay-filter="table"></table>
</div>
<script type="text/javascript">
    window.FA_PAGE = {
        subjectEnabled: {$subject_enabled},
        isSuper: {$is_super},
        subjectTitle: '{$subject_title|htmlentities}'
    };
</script>
HTML;
    }

    /**
     * 管理员表单页（新增/编辑共用）
     * @return string
     */
    public static function adminForm(): string
    {
        return <<<'HTML'
<!-- 管理员表单页（独立权限体系，由 php think freeadmin:app 生成） -->
<div class="fa-block">
    <form class="layui-form" id="fa-form" lay-filter="fa-form" data-url="{$form_url|htmlentities}">
        <input type="hidden" name="id" value="{$row.id}">
        <div class="layui-form-item">
            <label class="layui-form-label"><span class="fa-required">*</span> 登录账号</label>
            <div class="layui-input-block">
                <input type="text" name="username" value="{$row.username|htmlentities}" autocomplete="off" class="layui-input" placeholder="2-50 位字母、数字、下划线" lay-verify="required" {if condition="$row['id'] > 0"}readonly{/if}>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label"><span class="fa-required">*</span> 昵称</label>
            <div class="layui-input-block">
                <input type="text" name="nickname" value="{$row.nickname|htmlentities}" autocomplete="off" class="layui-input" placeholder="请输入昵称" lay-verify="required" maxlength="50">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">{if condition="$row['id'] > 0"}新密码{else}<span class="fa-required">*</span> 密码{/if}</label>
            <div class="layui-input-block">
                <input type="password" name="password" autocomplete="new-password" class="layui-input" placeholder="{if condition="$row['id'] > 0"}留空表示不修改密码{else}5-64 位{/if}">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">手机号</label>
            <div class="layui-input-block">
                <input type="text" name="mobile" value="{$row.mobile|htmlentities}" autocomplete="off" class="layui-input" placeholder="请输入手机号" maxlength="20">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">邮箱</label>
            <div class="layui-input-block">
                <input type="text" name="email" value="{$row.email|htmlentities}" autocomplete="off" class="layui-input" placeholder="请输入邮箱" maxlength="100">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">头像</label>
            <div class="layui-input-block fa-upload-line">
                <input type="text" name="avatar" value="{$row.avatar|htmlentities}" autocomplete="off" class="layui-input" placeholder="点击右侧按钮选择头像">
                <button type="button" class="layui-btn layui-btn-primary" data-fa-choose="input">选择图片</button>
            </div>
        </div>
        {if condition="$subject_visible"}
        <div class="layui-form-item">
            <label class="layui-form-label">{$subject_title|htmlentities}</label>
            <div class="layui-input-block">
                <select name="subject_id">
                    <option value="0" {if condition="$row['subject_id'] == 0"}selected{/if}>平台级（不绑定主体）</option>
                    {volist name="subjects" id="vo"}
                    <option value="{$vo.id}" {if condition="$vo['id'] == $row['subject_id']"}selected{/if}>{$vo.name|htmlentities}</option>
                    {/volist}
                </select>
            </div>
        </div>
        {/if}
        <div class="layui-form-item">
            <label class="layui-form-label">所属部门</label>
            <div class="layui-input-block">
                <select name="dept_id">
                    {volist name="depts" id="dept"}
                    <option value="{$dept.id}" {if condition="$dept['id'] == $row['dept_id']"}selected{/if}>{$dept.name|htmlentities}</option>
                    {/volist}
                </select>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">角色</label>
            <div class="layui-input-block">
                {volist name="roles" id="role"}
                <input type="checkbox" name="role_ids[]" value="{$role.id}" title="{$role.title|htmlentities}">
                {/volist}
                {empty name="roles"}<div class="layui-form-mid layui-word-aux">暂无可用角色，请先在角色管理中创建</div>{/empty}
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">状态</label>
            <div class="layui-input-block">
                <input type="checkbox" name="status" value="1" lay-skin="switch" lay-text="启用|禁用" {if condition="$row['status'] == 1"}checked{/if}>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">备注</label>
            <div class="layui-input-block">
                <textarea name="remark" class="layui-textarea" placeholder="请输入备注" maxlength="255">{$row.remark|htmlentities}</textarea>
            </div>
        </div>
        <input type="hidden" name="__token__" value="{$csrf_token}">
        <div class="layui-form-item fa-form-action">
            <div class="layui-input-block">
                <button type="button" class="layui-btn" lay-submit lay-filter="fa-submit"><i class="layui-icon layui-icon-ok"></i> 保存</button>
                <button type="reset" class="layui-btn layui-btn-primary">重置</button>
            </div>
        </div>
    </form>
</div>
<script type="text/javascript">
    window.FA_ROLE_IDS = {$role_ids_json|raw};
</script>
HTML;
    }

    /**
     * 部门列表页
     * @return string
     */
    public static function deptIndex(): string
    {
        return <<<'HTML'
<!-- 部门列表页（独立权限体系，由 php think freeadmin:app 生成） -->
<div class="fa-block">
    <form class="layui-form fa-search-form" id="search-form" lay-filter="search-form">
        <div class="layui-form-item">
            <div class="layui-inline">
                <label class="layui-form-label">关键词</label>
                <div class="layui-input-inline" style="width:180px">
                    <input type="text" name="keyword" class="layui-input" placeholder="名称/编码/负责人" autocomplete="off">
                </div>
            </div>
            <div class="layui-inline">
                <label class="layui-form-label">状态</label>
                <div class="layui-input-inline" style="width:110px">
                    <select name="status">
                        <option value="">全部</option>
                        <option value="1">启用</option>
                        <option value="0">禁用</option>
                    </select>
                </div>
            </div>
            <div class="layui-inline">
                <button type="button" class="layui-btn" lay-submit lay-filter="fa-search"><i class="layui-icon layui-icon-search"></i> 查询</button>
                <button type="reset" class="layui-btn layui-btn-primary">重置</button>
            </div>
        </div>
    </form>

    <div class="fa-toolbar" id="toolbar">
        <button type="button" class="layui-btn layui-btn-sm" data-auth="{$app_name}/dept/add" data-fa-op="add">
            <i class="layui-icon layui-icon-add-1"></i> 新增部门
        </button>
        <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" data-fa-op="expand">
            <i class="layui-icon layui-icon-down"></i> 展开/折叠
        </button>
    </div>

    <table class="layui-hide" id="table" lay-filter="table"></table>
</div>
<script type="text/javascript">
    window.FA_PAGE = {
        subjectEnabled: {$subject_enabled},
        isSuper: {$is_super},
        subjectTitle: '{$subject_title|htmlentities}'
    };
</script>
HTML;
    }

    /**
     * 部门表单页（新增/编辑共用）
     * @return string
     */
    public static function deptForm(): string
    {
        return <<<'HTML'
<!-- 部门表单页（独立权限体系，由 php think freeadmin:app 生成） -->
<div class="fa-block">
    <form class="layui-form" id="fa-form" lay-filter="fa-form" data-url="{$form_url|htmlentities}">
        <input type="hidden" name="id" value="{$row.id}">
        <div class="layui-form-item">
            <label class="layui-form-label">上级部门</label>
            <div class="layui-input-block">
                <select name="pid">
                    {volist name="parents" id="vo"}
                    <option value="{$vo.id}" {if condition="$vo['id'] == $row['pid']"}selected{/if}>{$vo.name|htmlentities}</option>
                    {/volist}
                </select>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label"><span class="fa-required">*</span> 部门名称</label>
            <div class="layui-input-block">
                <input type="text" name="name" value="{$row.name|htmlentities}" class="layui-input" placeholder="如：技术部" lay-verify="required" maxlength="50" autocomplete="off">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">部门编码</label>
            <div class="layui-input-block">
                <input type="text" name="code" value="{$row.code|htmlentities}" class="layui-input" placeholder="可选，同一主体内唯一，如 tech" maxlength="50" autocomplete="off">
            </div>
        </div>
        {if condition="$subject_visible"}
        <div class="layui-form-item">
            <label class="layui-form-label">{$subject_title|htmlentities}</label>
            <div class="layui-input-block">
                <select name="subject_id">
                    <option value="0" {if condition="$row['subject_id'] == 0"}selected{/if}>平台级（不绑定主体）</option>
                    {volist name="subjects" id="vo"}
                    <option value="{$vo.id}" {if condition="$vo['id'] == $row['subject_id']"}selected{/if}>{$vo.name|htmlentities}</option>
                    {/volist}
                </select>
            </div>
        </div>
        {/if}
        <div class="layui-form-item">
            <label class="layui-form-label">负责人</label>
            <div class="layui-input-block">
                <input type="text" name="leader" value="{$row.leader|htmlentities}" class="layui-input" maxlength="50" autocomplete="off">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">联系电话</label>
            <div class="layui-input-block">
                <input type="text" name="phone" value="{$row.phone|htmlentities}" class="layui-input" maxlength="20" autocomplete="off">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">排序</label>
            <div class="layui-input-block">
                <input type="number" name="sort" value="{$row.sort}" class="layui-input" placeholder="数值越大越靠前">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">状态</label>
            <div class="layui-input-block">
                <input type="checkbox" name="status" value="1" lay-skin="switch" lay-text="启用|禁用" {if condition="$row['status'] == 1"}checked{/if}>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">备注</label>
            <div class="layui-input-block">
                <textarea name="remark" class="layui-textarea" maxlength="255" placeholder="可选">{$row.remark|htmlentities}</textarea>
            </div>
        </div>
        <input type="hidden" name="__token__" value="{$csrf_token}">
        <div class="layui-form-item fa-form-action">
            <div class="layui-input-block">
                <button type="button" class="layui-btn" lay-submit lay-filter="fa-submit"><i class="layui-icon layui-icon-ok"></i> 保存</button>
                <button type="reset" class="layui-btn layui-btn-primary">重置</button>
            </div>
        </div>
    </form>
</div>
HTML;
    }

    /**
     * 角色列表页
     * @return string
     */
    public static function roleIndex(): string
    {
        return <<<'HTML'
<!-- 角色列表页（独立权限体系，由 php think freeadmin:app 生成） -->
<div class="fa-block">
    <form class="layui-form fa-search-form" id="search-form" lay-filter="search-form">
        <div class="layui-form-item">
            <div class="layui-inline">
                <label class="layui-form-label">角色名称</label>
                <div class="layui-input-inline" style="width:160px">
                    <input type="text" name="name" class="layui-input" placeholder="请输入角色名称" autocomplete="off">
                </div>
            </div>
            {if condition="$subject_enabled && $is_super"}
            <div class="layui-inline">
                <label class="layui-form-label">{$subject_title|htmlentities}</label>
                <div class="layui-input-inline" style="width:160px">
                    <select name="subject_id">
                        <option value="">全部</option>
                        {volist name="subjects" id="vo"}
                        <option value="{$vo.id}">{$vo.name|htmlentities}</option>
                        {/volist}
                    </select>
                </div>
            </div>
            {/if}
            <div class="layui-inline">
                <label class="layui-form-label">状态</label>
                <div class="layui-input-inline" style="width:110px">
                    <select name="status">
                        <option value="">全部</option>
                        <option value="1">启用</option>
                        <option value="0">禁用</option>
                    </select>
                </div>
            </div>
            <div class="layui-inline">
                <button type="button" class="layui-btn" lay-submit lay-filter="fa-search"><i class="layui-icon layui-icon-search"></i> 查询</button>
                <button type="reset" class="layui-btn layui-btn-primary">重置</button>
            </div>
        </div>
    </form>

    <div class="fa-toolbar" id="toolbar">
        <button type="button" class="layui-btn layui-btn-sm" data-auth="{$app_name}/role/add" data-fa-op="add">
            <i class="layui-icon layui-icon-add-1"></i> 新增角色
        </button>
        <button type="button" class="layui-btn layui-btn-sm layui-btn-danger" data-auth="{$app_name}/role/delete" data-fa-op="batchDelete">
            <i class="layui-icon layui-icon-delete"></i> 批量删除
        </button>
        <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" data-auth="{$app_name}/role/status" data-fa-op="batchStatus">
            <i class="layui-icon layui-icon-ok-circle"></i> 批量启用/禁用
        </button>
    </div>

    <table class="layui-hide" id="table" lay-filter="table"></table>
</div>
<script type="text/javascript">
    window.FA_PAGE = {
        subjectEnabled: {$subject_enabled},
        isSuper: {$is_super},
        subjectTitle: '{$subject_title|htmlentities}'
    };
</script>
HTML;
    }

    /**
     * 角色表单页（新增/编辑共用）
     * @return string
     */
    public static function roleForm(): string
    {
        return <<<'HTML'
<!-- 角色表单页（独立权限体系，由 php think freeadmin:app 生成） -->
<div class="fa-block">
    <form class="layui-form" id="fa-form" lay-filter="fa-form" data-url="{$form_url|htmlentities}">
        <input type="hidden" name="id" value="{$row.id}">
        <div class="layui-form-item">
            <label class="layui-form-label">上级角色</label>
            <div class="layui-input-block">
                <select name="pid">
                    {volist name="parents" id="vo"}
                    <option value="{$vo.id}" {if condition="$vo['id'] == $row['pid']"}selected{/if}>{$vo.name|htmlentities}</option>
                    {/volist}
                </select>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label"><span class="fa-required">*</span> 角色名称</label>
            <div class="layui-input-block">
                <input type="text" name="name" value="{$row.name|htmlentities}" autocomplete="off" class="layui-input" placeholder="2-50 个字符" lay-verify="required" maxlength="50">
            </div>
        </div>
        {if condition="$subject_visible"}
        <div class="layui-form-item">
            <label class="layui-form-label">{$subject_title|htmlentities}</label>
            <div class="layui-input-block">
                <select name="subject_id">
                    <option value="0" {if condition="$row['subject_id'] == 0"}selected{/if}>平台级（不绑定主体）</option>
                    {volist name="subjects" id="vo"}
                    <option value="{$vo.id}" {if condition="$vo['id'] == $row['subject_id']"}selected{/if}>{$vo.name|htmlentities}</option>
                    {/volist}
                </select>
            </div>
        </div>
        {/if}
        <div class="layui-form-item">
            <label class="layui-form-label">排序</label>
            <div class="layui-input-block">
                <input type="number" name="sort" value="{$row.sort}" class="layui-input" placeholder="数值越大越靠前">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">状态</label>
            <div class="layui-input-block">
                <input type="checkbox" name="status" value="1" lay-skin="switch" lay-text="启用|禁用" {if condition="$row['status'] == 1"}checked{/if}>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">备注</label>
            <div class="layui-input-block">
                <textarea name="remark" class="layui-textarea" placeholder="角色职责说明" maxlength="255">{$row.remark|htmlentities}</textarea>
            </div>
        </div>
        <input type="hidden" name="__token__" value="{$csrf_token}">
        <div class="layui-form-item fa-form-action">
            <div class="layui-input-block">
                <button type="button" class="layui-btn" lay-submit lay-filter="fa-submit"><i class="layui-icon layui-icon-ok"></i> 保存</button>
                <button type="reset" class="layui-btn layui-btn-primary">重置</button>
            </div>
        </div>
    </form>
</div>
HTML;
    }

    /**
     * 角色权限分配页
     * @return string
     */
    public static function roleAuth(): string
    {
        return <<<'HTML'
<!-- 角色权限分配页（独立权限体系，由 php think freeadmin:app 生成） -->
<div class="fa-block">
    <div class="fa-auth-head">
        <div class="layui-inline">
            <label class="layui-form-label">所属应用</label>
            <div class="layui-input-inline" style="width:auto">
                <div class="layui-form-mid">{$app_title|htmlentities}</div>
            </div>
        </div>
        <div class="layui-inline">
            <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="fa-tree-expand">展开全部</button>
            <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="fa-tree-fold">收起全部</button>
            <button type="button" class="layui-btn layui-btn-sm" id="fa-tree-check">全选</button>
            <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="fa-tree-uncheck">清空已选</button>
        </div>
        <div class="layui-inline fa-auth-role">
            当前角色：<b>{$row.name|htmlentities}</b>
        </div>
    </div>

    <form class="layui-form" id="fa-auth-form" lay-filter="fa-auth-form">
        <input type="hidden" name="id" value="{$row.id}">
        <input type="hidden" name="node_ids" id="fa-node-ids" value="">
        <input type="hidden" name="__token__" value="{$csrf_token}">
        <div class="fa-tree-box" id="fa-node-tree"></div>
        <div class="layui-form-item fa-form-action">
            <div class="layui-input-block">
                <button type="button" class="layui-btn" lay-submit lay-filter="fa-auth-submit"><i class="layui-icon layui-icon-ok"></i> 保存权限</button>
                <span class="layui-word-aux" id="fa-check-count">已选 0 个节点</span>
            </div>
        </div>
    </form>
</div>

<script type="text/javascript">
    window.FA_ROLE_AUTH = {
        roleId: {$row.id},
        app: '{$app|htmlentities}',
        treeUrl: '/{$app|htmlentities}/role/auth',
        nodes: {$nodes_json|raw},
        checked: {$checked_json|raw}
    };
</script>
HTML;
    }

    /**
     * 主体绑定列表页
     * @return string
     */
    public static function bindIndex(): string
    {
        return <<<'HTML'
<!-- 主体绑定列表页（继承权限 + 主体绑定，由 php think freeadmin:app 生成） -->
<div class="fa-block">
    <form class="layui-form fa-search-form" id="search-form" lay-filter="search-form">
        <div class="layui-form-item">
            <div class="layui-inline">
                <label class="layui-form-label">关键词</label>
                <div class="layui-input-inline" style="width:200px">
                    <input type="text" name="keyword" class="layui-input" placeholder="管理员账号 / 主体名称" autocomplete="off">
                </div>
            </div>
            <div class="layui-inline">
                <button type="button" class="layui-btn" lay-submit lay-filter="fa-search"><i class="layui-icon layui-icon-search"></i> 查询</button>
                <button type="reset" class="layui-btn layui-btn-primary">重置</button>
            </div>
        </div>
    </form>

    <div class="fa-toolbar" id="toolbar">
        <button type="button" class="layui-btn layui-btn-sm" data-auth="{$app_name}/bind/add" data-fa-op="add">
            <i class="layui-icon layui-icon-add-1"></i> 新增绑定
        </button>
        <button type="button" class="layui-btn layui-btn-sm layui-btn-danger" data-auth="{$app_name}/bind/delete" data-fa-op="batchDelete">
            <i class="layui-icon layui-icon-delete"></i> 批量删除
        </button>
    </div>

    <table class="layui-hide" id="table" lay-filter="table"></table>
</div>
<script type="text/javascript">
    window.FA_PAGE = {subjectTitle: '{$subject_title|htmlentities}'};
</script>
HTML;
    }

    /**
     * 主体绑定表单页（新增/编辑共用）
     * @return string
     */
    public static function bindForm(): string
    {
        return <<<'HTML'
<!-- 主体绑定表单页（继承权限 + 主体绑定，由 php think freeadmin:app 生成） -->
<div class="fa-block">
    <form class="layui-form" id="fa-form" lay-filter="fa-form" data-url="{$form_url|htmlentities}">
        <input type="hidden" name="id" value="{$row.id}">
        <div class="layui-form-item">
            <label class="layui-form-label"><span class="fa-required">*</span> 管理员</label>
            <div class="layui-input-block">
                <select name="admin_id" lay-verify="required">
                    <option value="">请选择总后台管理员</option>
                    {volist name="admins" id="vo"}
                    <option value="{$vo.id}" {if condition="$vo['id'] == $row['admin_id']"}selected{/if}>{$vo.name|htmlentities}</option>
                    {/volist}
                </select>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label"><span class="fa-required">*</span> {$subject_title|htmlentities}</label>
            <div class="layui-input-block">
                <select name="subject_id" lay-verify="required">
                    <option value="">请选择{$subject_title|htmlentities}</option>
                    {volist name="subjects" id="vo"}
                    <option value="{$vo.id}" {if condition="$vo['id'] == $row['subject_id']"}selected{/if}>{$vo.name|htmlentities}</option>
                    {/volist}
                </select>
            </div>
        </div>
        <input type="hidden" name="__token__" value="{$csrf_token}">
        <div class="layui-form-item fa-form-action">
            <div class="layui-input-block">
                <button type="button" class="layui-btn" lay-submit lay-filter="fa-submit"><i class="layui-icon layui-icon-ok"></i> 保存</button>
                <button type="reset" class="layui-btn layui-btn-primary">重置</button>
            </div>
        </div>
    </form>
</div>
HTML;
    }
}
