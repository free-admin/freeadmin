<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | 独立权限体系管理员认证服务（应用独立管理员/角色/部门表）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use app\common\model\AuthNode;
use think\facade\Config;
use think\facade\Session;

/**
 * 独立权限管理员认证
 * 适用 auth.mode=independent 的生成应用：
 * 管理员、部门、角色均为应用独立表（{prefix}{app}_admin 等），与总后台 fa_admin 完全隔离；
 * 菜单表（{app}_menu）与权限节点均由总后台统一维护，应用内只维护管理员/部门/角色。
 */
class AppAuthService
{
    /**
     * 登录（独立管理员表）
     * @param string $app
     * @param string $username
     * @param string $password
     * @param string $captcha
     * @return array 登录成功后的 session 数据
     */
    public static function login(string $app, string $username, string $password, string $captcha = ''): array
    {
        $profile = AppProfile::get($app);
        if (!$profile['independent']) {
            return AdminService::login($username, $password, $captcha);
        }

        // 1) 验证码校验（与总后台同一开关）
        if ((int) ConfigService::get('login_captcha', '1') === 1) {
            AdminService::checkCaptcha($captcha);
        }

        // 2) 账号密码校验（含锁定 / 失败计数）
        $admin = self::authenticate($app, $username, $password);

        $now  = time();
        $ip   = fa_ip();
        $table = $profile['auth']['admin_table'];

        // 3) 写会话（防固定会话：先 regenerate）
        Session::regenerate(true);
        $token = md5(uniqid((string) mt_rand(), true));
        \think\facade\Db::table($table)->where('id', (int) $admin['id'])->update([
            'login_token'     => $token,
            'last_login_time' => $now,
            'last_login_ip'   => $ip,
            'login_fail'      => 0,
            'lock_until'      => 0,
            'update_time'     => $now,
        ]);

        $sessionData = [
            'id'           => (int) $admin['id'],
            'username'     => (string) $admin['username'],
            'nickname'     => (string) $admin['nickname'],
            'avatar'       => (string) $admin['avatar'],
            'is_super'     => (int) $admin['is_super'],
            'dept_id'      => (int) $admin['dept_id'],
            'subject_id'   => (int) ($admin['subject_id'] ?? 0),
            'ip_whitelist' => '',
            'login_time'   => $now,
            'login_ip'     => $ip,
            'app'          => $profile['name'],
        ];
        Session::set('admin', $sessionData);
        Session::set('admin_lock', 0);
        Session::set('login_token', $token);
        Session::set('__token__', md5(uniqid((string) mt_rand(), true)));

        AdminService::writeLoginLog('[' . $app . '] ' . $username, 1, '登录成功');

        return $sessionData;
    }

    /**
     * 账号密码校验（不写会话、不校验证码）
     * @param string $app
     * @param string $username
     * @param string $password
     * @return array 管理员记录
     * @throws ApiException
     */
    public static function authenticate(string $app, string $username, string $password): array
    {
        $profile = AppProfile::get($app);
        $table   = $profile['auth']['admin_table'];

        $admin = \think\facade\Db::table($table)->where('username', $username)->find();
        if ($admin === null) {
            AdminService::writeLoginLog('[' . $app . '] ' . $username, 0, '账号或密码错误');
            throw new ApiException(1, '账号或密码错误');
        }
        if ((int) $admin['status'] === 0) {
            AdminService::writeLoginLog('[' . $app . '] ' . $username, 0, '账号已禁用');
            throw new ApiException(1, '账号已禁用');
        }
        $lockUntil = (int) $admin['lock_until'];
        if ($lockUntil > time()) {
            $minutes = (int) ceil(($lockUntil - time()) / 60);
            AdminService::writeLoginLog('[' . $app . '] ' . $username, 0, '账号锁定期内尝试登录');
            throw new ApiException(1, '账号已锁定，请 ' . $minutes . ' 分钟后重试');
        }
        if ($password === '' || !password_verify($password, (string) $admin['password'])) {
            $limit = (int) Config::get('freeadmin.admin.login_fail_limit', 5);
            $lock  = (int) Config::get('freeadmin.admin.login_lock_time', 1800);
            $fail  = (int) $admin['login_fail'] + 1;
            $data  = ['login_fail' => $fail, 'update_time' => time()];
            $msg   = '账号或密码错误';
            if ($fail >= $limit) {
                $data['lock_until'] = time() + $lock;
                $data['login_fail'] = 0;
                $msg                = '账号已锁定，请 ' . (int) ceil($lock / 60) . ' 分钟后重试';
            }
            \think\facade\Db::table($table)->where('id', (int) $admin['id'])->update($data);
            AdminService::writeLoginLog('[' . $app . '] ' . $username, 0, $msg);
            throw new ApiException(1, $msg);
        }
        return $admin;
    }

    /**
     * 校验会话是否仍然有效（独立管理员表）
     * @param string $app
     * @param int    $adminId
     * @param string $token
     * @return string 空字符串表示有效
     */
    public static function verifySession(string $app, int $adminId, string $token): string
    {
        $profile = AppProfile::get($app);
        if ($adminId <= 0) {
            return '登录状态已失效，请重新登录';
        }
        $admin = \think\facade\Db::table($profile['auth']['admin_table'])->where('id', $adminId)->find();
        if ($admin === null) {
            return '账号不存在或已被删除';
        }
        if ((int) $admin['status'] === 0) {
            return '账号已被禁用，请联系管理员';
        }
        if ($token !== '') {
            $dbToken = (string) $admin['login_token'];
            if ($dbToken === '') {
                return '账号已被强制下线，请重新登录';
            }
            if (!hash_equals($dbToken, $token) && (int) ConfigService::get('login_single', '0') === 1) {
                return '账号已在其他设备登录，当前会话已失效';
            }
        }
        return '';
    }

    /**
     * 独立管理员是否拥有节点权限
     * @param string $app
     * @param int    $adminId
     * @param string $sign
     * @return bool
     */
    public static function hasNode(string $app, int $adminId, string $sign): bool
    {
        $sign = strtolower($sign);
        $node = AuthNode::where('sign', '=', $sign)->find();
        if ($node === null || (int) $node['status'] === 0) {
            return true;
        }
        return in_array((int) $node['id'], self::nodeIds($app, $adminId), true);
    }

    /**
     * 独立管理员拥有的节点 ID（角色并集，缓存 5 分钟）
     * @param string $app
     * @param int    $adminId
     * @return array<int>
     */
    public static function nodeIds(string $app, int $adminId): array
    {
        $profile = AppProfile::get($app);
        $key     = 'fa_appnode_' . $profile['name'] . '_' . $adminId;
        $expire  = (int) Config::get('freeadmin.permission.cache_expire', 300);
        $ids     = \think\facade\Cache::get($key);
        if (is_array($ids)) {
            return $ids;
        }
        $admin = \think\facade\Db::table($profile['auth']['admin_table'])->where('id', $adminId)->find();
        // 应用内超管：拥有本应用全部启用节点（与总后台 fa_admin 的超管标记完全独立）
        if ($admin !== null && (int) ($admin['is_super'] ?? 0) === 1) {
            $ids = AuthNode::where('app', '=', $profile['name'])->where('status', '=', 1)->column('id');
            $ids = array_values(array_unique(array_map('intval', $ids)));
            \think\facade\Cache::set($key, $ids, $expire);
            return $ids;
        }
        // 只统计启用角色，且角色属于平台级（subject_id=0）或管理员所属主体
        $subjectId = (int) ($admin['subject_id'] ?? 0);
        $roleQuery = \think\facade\Db::table($profile['auth']['role_table'])->where('status', 1);
        if ($subjectId > 0) {
            $roleQuery->whereIn('subject_id', [0, $subjectId]);
        } else {
            $roleQuery->where('subject_id', 0);
        }
        $roleIds = $roleQuery->column('id');
        $adminRoleIds = \think\facade\Db::table($profile['auth']['admin_role_table'])
            ->where('admin_id', $adminId)
            ->column('role_id');
        $roleIds = array_values(array_intersect(array_map('intval', $roleIds), array_map('intval', $adminRoleIds)));
        $ids = $roleIds === [] ? [] : \think\facade\Db::table($profile['auth']['role_node_table'])
            ->whereIn('role_id', $roleIds)
            ->column('node_id');
        $ids = array_values(array_unique(array_map('intval', $ids)));
        \think\facade\Cache::set($key, $ids, $expire);
        return $ids;
    }

    /**
     * 清除独立权限缓存
     * @param string $app
     * @param int    $adminId 0 表示该应用全部管理员
     * @return void
     */
    public static function clearCache(string $app, int $adminId = 0): void
    {
        if ($adminId > 0) {
            \think\facade\Cache::delete('fa_appnode_' . $app . '_' . $adminId);
            return;
        }
        \think\facade\Cache::clear();
    }

    /**
     * 退出登录
     * @return void
     */
    public static function logout(): void
    {
        Session::delete('admin');
        Session::delete('admin_lock');
        Session::clear();
    }
}
