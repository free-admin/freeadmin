<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 管理员服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use app\common\model\Admin;
use app\common\model\AdminPref;
use app\common\model\AdminRole;
use app\common\model\LoginLog;
use think\facade\Config;
use think\facade\Session;

/**
 * 管理员服务
 * 承载登录认证、暴力锁定、会话写入、账号删除连带清理等跨模块逻辑
 */
class AdminService
{
    /**
     * 账号是否可用（存在、未软删、状态启用）
     * @param int $adminId
     * @return bool
     */
    public static function checkAlive(int $adminId): bool
    {
        if ($adminId <= 0) {
            return false;
        }
        $admin = Admin::find($adminId);
        return $admin !== null && (int) $admin['status'] === 1;
    }

    /**
     * 登录校验主流程
     * @param string $username
     * @param string $password
     * @param string $captcha   图形验证码
     * @return array 登录成功后的 session 数据
     */
    public static function login(string $username, string $password, string $captcha = ''): array
    {
        // 1) 验证码校验（可由配置 site_captcha 关闭，默认开启）
        if ((int) ConfigService::get('login_captcha', '1') === 1) {
            self::checkCaptcha($captcha);
        }

        // 2) 账号密码校验（含锁定 / IP 白名单 / 失败计数）
        $admin = self::authenticate($username, $password);

        $now = time();
        $ip  = fa_ip();

        // 3) 写会话（防固定会话：先 regenerate）
        Session::regenerate(true);
        $token = md5(uniqid((string) mt_rand(), true));
        $admin->save(['login_token' => $token]);
        $sessionData = [
            'id'           => (int) $admin['id'],
            'username'     => (string) $admin['username'],
            'nickname'     => (string) $admin['nickname'],
            'avatar'       => (string) $admin['avatar'],
            'is_super'     => (int) $admin['is_super'],
            'dept_id'      => (int) $admin['dept_id'],
            'ip_whitelist' => (string) $admin['ip_whitelist'],
            'login_time'   => $now,
            'login_ip'     => $ip,
        ];
        Session::set('admin', $sessionData);
        Session::set('admin_lock', 0);
        Session::set('login_token', $token);

        // 生成表单令牌
        Session::set('__token__', md5(uniqid((string) mt_rand(), true)));

        return $sessionData;
    }

    /**
     * 账号密码校验（不写会话、不校验证码）
     * 后台登录与 API 登录共用，保证失败计数与锁定策略只有一套实现
     * @param string $username
     * @param string $password
     * @return Admin 登录成功的管理员模型
     * @throws ApiException
     */
    public static function authenticate(string $username, string $password): Admin
    {
        /** @var Admin|null $admin */
        $admin = Admin::where('username', '=', $username)->find();
        if ($admin === null) {
            // 统一提示，避免暴露账号是否存在
            self::writeLoginLog($username, 0, '账号或密码错误');
            throw new ApiException(1, '账号或密码错误');
        }

        if ((int) $admin['status'] === 0) {
            self::writeLoginLog($username, 0, '账号已禁用');
            throw new ApiException(1, '账号已禁用');
        }

        // 1) 锁定检查
        $lockUntil = (int) $admin['lock_until'];
        if ($lockUntil > time()) {
            $minutes = (int) ceil(($lockUntil - time()) / 60);
            self::writeLoginLog($username, 0, '账号锁定期内尝试登录');
            throw new ApiException(1, '账号已锁定，请 ' . $minutes . ' 分钟后重试');
        }

        // 2) IP 白名单检查
        $white = (string) $admin['ip_whitelist'];
        if ($white !== '' && !self::ipInWhitelist($white, fa_ip())) {
            self::writeLoginLog($username, 0, 'IP 不在白名单');
            throw new ApiException(1, '当前 IP 不允许登录该账号');
        }

        // 3) 密码校验与失败计数
        if ($password === '' || !$admin->verifyPassword($password)) {
            $limit = (int) Config::get('freeadmin.admin.login_fail_limit', 5);
            $lock  = (int) Config::get('freeadmin.admin.login_lock_time', 1800);
            $fail  = (int) $admin['login_fail'] + 1;
            $data  = ['login_fail' => $fail];
            $msg   = '账号或密码错误';
            if ($fail >= $limit) {
                $data['lock_until'] = time() + $lock;
                $data['login_fail'] = 0;
                $msg                = '账号已锁定，请 ' . (int) ceil($lock / 60) . ' 分钟后重试';
            }
            $admin->save($data);
            self::writeLoginLog($username, 0, $msg);
            throw new ApiException(1, $msg);
        }

        // 4) 登录成功：重置计数、写最后登录信息
        $admin->save([
            'login_fail'      => 0,
            'lock_until'      => 0,
            'last_login_time' => time(),
            'last_login_ip'   => fa_ip(),
        ]);
        self::writeLoginLog($username, 1, '登录成功');

        return $admin;
    }

    /**
     * 校验会话是否仍然有效（账号状态 + 登录令牌）
     * 返回空字符串表示有效，否则为失效原因
     * @param int    $adminId
     * @param string $token 会话中的登录令牌
     * @return string
     */
    public static function verifySession(int $adminId, string $token): string
    {
        if ($adminId <= 0) {
            return '登录状态已失效，请重新登录';
        }
        /** @var Admin|null $admin */
        $admin = Admin::find($adminId);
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
     * 退出登录
     * @return void
     */
    public static function logout(): void
    {
        Session::delete('admin');
        Session::delete('admin_lock');
        Session::clear();
    }

    /**
     * 校验图形验证码（不区分大小写，校验后立即销毁）
     * @param string $input
     * @return void
     */
    public static function checkCaptcha(string $input): void
    {
        $right = (string) Session::get('captcha', '');
        Session::delete('captcha');
        if ($input === '' || $right === '' || strtolower($input) !== strtolower($right)) {
            throw new ApiException(1, '验证码错误');
        }
    }

    /**
     * IP 是否命中白名单（支持 192.168.1.* 前缀通配）
     * @param string $white 逗号分隔
     * @param string $ip
     * @return bool
     */
    public static function ipInWhitelist(string $white, string $ip): bool
    {
        foreach (array_filter(array_map('trim', explode(',', $white))) as $rule) {
            if ($rule === $ip) {
                return true;
            }
            if (str_ends_with($rule, '*') && str_starts_with($ip, rtrim($rule, '*'))) {
                return true;
            }
        }
        return false;
    }

    /**
     * 写登录日志
     * @param string $username
     * @param int    $status 1 成功 / 0 失败
     * @param string $msg
     * @return void
     */
    public static function writeLoginLog(string $username, int $status, string $msg): void
    {
        try {
            LoginLog::create([
                'username'    => mb_substr($username, 0, 50),
                'ip'          => fa_ip(),
                'ua'          => mb_substr((string) request()->header('user-agent', ''), 0, 255),
                'status'      => $status,
                'msg'         => mb_substr($msg, 0, 255),
                'create_time' => time(),
            ]);
        } catch (\Throwable $e) {
            try {
                \think\facade\Log::error('[freeadmin] login log write failed: ' . $e->getMessage());
            } catch (\Throwable $ignore) {
            }
        }
    }

    /**
     * 删除管理员：连带清理角色关联与个性化配置（软删除 + 回收站）
     * @param int    $adminId
     * @param string $adminName 操作人（写入回收站）
     * @return bool
     */
    public static function removeAdmin(int $adminId, string $adminName = ''): bool
    {
        /** @var Admin|null $admin */
        $admin = Admin::find($adminId);
        if ($admin === null) {
            throw new ApiException(1, '管理员不存在');
        }
        if ((int) $admin['is_super'] === 1) {
            throw new ApiException(1, '超级管理员禁止删除');
        }

        return (bool) \think\facade\Db::transaction(function () use ($admin, $adminId, $adminName) {
            TrashService::softDelete($admin, 'admin', $adminId, $adminName);
            AdminRole::where('admin_id', '=', $adminId)->delete(true);
            AdminPref::where('admin_id', '=', $adminId)->delete(true);
            NodeService::clearCache($adminId);
            return true;
        });
    }

    /**
     * 保存管理员角色关联（全量覆盖）
     * @param int        $adminId
     * @param array<int> $roleIds
     * @return void
     */
    public static function saveRoles(int $adminId, array $roleIds): void
    {
        AdminRole::where('admin_id', '=', $adminId)->delete(true);
        $roleIds = array_values(array_unique(array_filter(array_map('intval', $roleIds))));
        if ($roleIds !== []) {
            $rows = [];
            foreach ($roleIds as $roleId) {
                $rows[] = ['admin_id' => $adminId, 'role_id' => $roleId];
            }
            (new AdminRole())->saveAll($rows);
        }
        NodeService::clearCache($adminId);
        DataScopeService::clearCache();
    }

    /**
     * 取管理员的角色名称拼接（列表展示）
     * @param int $adminId
     * @return string
     */
    public static function roleNames(int $adminId): string
    {
        $ids   = RoleService::adminRoleIds($adminId);
        if ($ids === []) {
            return '';
        }
        return implode(',', \app\common\model\Role::whereIn('id', $ids)->column('name'));
    }

    /**
     * 解锁账号
     * @param int $adminId
     * @return void
     */
    public static function unlock(int $adminId): void
    {
        Admin::where('id', '=', $adminId)->update([
            'login_fail' => 0,
            'lock_until' => 0,
            'update_time' => time(),
        ]);
    }
}
