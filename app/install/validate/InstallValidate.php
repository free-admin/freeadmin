<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 安装向导验证器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\install\validate;

use think\Validate;

/**
 * 安装参数验证
 * sceneDb：数据库连接参数；sceneRun：正式提交安装（数据库 + 超级管理员）
 * 说明：安装阶段数据库不可用，故不使用 unique 等依赖连接的规则
 */
class InstallValidate extends Validate
{
    protected $rule = [
        'hostname'       => 'require|length:1,128',
        'hostport'       => 'require|integer|between:1,65535',
        'database'       => ['require', 'length:1,64', 'regex' => '/^[A-Za-z0-9_\-]+$/'],
        'username'       => 'require|length:1,64',
        'prefix'         => ['require', 'length:1,20', 'regex' => '/^[A-Za-z][A-Za-z0-9_]*$/'],
        'charset'        => 'in:utf8mb4,utf8,gbk',
        'admin_user'     => ['require', 'length:3,32', 'regex' => '/^[a-z][a-z0-9_]*$/'],
        'admin_password' => 'require|length:6,64',
        'admin_nickname' => 'max:50',
    ];

    protected $message = [
        'hostname.require'        => '请输入数据库地址',
        'hostname.length'         => '数据库地址长度不能超过 128 个字符',
        'hostport.require'        => '请输入数据库端口',
        'hostport.integer'        => '数据库端口必须是整数',
        'hostport.between'        => '数据库端口范围为 1-65535',
        'database.require'        => '请输入数据库名称',
        'database.length'         => '数据库名称长度不能超过 64 个字符',
        'database.regex'          => '数据库名称仅允许字母、数字、下划线与短横线',
        'username.require'        => '请输入数据库账号',
        'username.length'         => '数据库账号长度不能超过 64 个字符',
        'prefix.require'          => '请输入数据表前缀',
        'prefix.length'           => '表前缀长度为 1-20 个字符',
        'prefix.regex'            => '表前缀必须以字母开头，仅允许字母、数字与下划线',
        'charset.in'              => '字符集仅支持 utf8mb4 / utf8 / gbk，推荐使用 utf8mb4',
        'admin_user.require'      => '请输入超级管理员账号',
        'admin_user.length'       => '管理员账号长度为 3-32 个字符',
        'admin_user.regex'        => '管理员账号必须以小写字母开头，仅含小写字母、数字与下划线',
        'admin_password.require'  => '请输入超级管理员密码',
        'admin_password.length'   => '管理员密码长度为 6-64 个字符',
        'admin_nickname.max'      => '管理员昵称长度不能超过 50 个字符',
    ];

    protected $field = [
        'hostname'       => '数据库地址',
        'hostport'       => '数据库端口',
        'database'       => '数据库名称',
        'username'       => '数据库账号',
        'password'       => '数据库密码',
        'prefix'         => '表前缀',
        'charset'        => '字符集',
        'admin_user'     => '管理员账号',
        'admin_password' => '管理员密码',
        'admin_nickname' => '管理员昵称',
    ];

    /**
     * 仅校验数据库连接（测试连接、环境复检）
     * @return static
     */
    public function sceneDb(): static
    {
        return $this->only(['hostname', 'hostport', 'database', 'username', 'prefix', 'charset']);
    }

    /**
     * 完整安装参数（数据库 + 超级管理员）
     * @return static
     */
    public function sceneRun(): static
    {
        return $this->only(['hostname', 'hostport', 'database', 'username', 'prefix', 'charset', 'admin_user', 'admin_password', 'admin_nickname']);
    }
}
