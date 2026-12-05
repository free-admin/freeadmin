<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 系统升级（检查更新 / 站点绑定 / 执行升级 / 回滚）
// | 契约：freeadmin_service/docs/update-manifest.md
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\service\UpgradeService;
use think\Response;

/**
 * 系统升级
 * 云服务地址内置（Endpoint 混淆存储）；站点标识/密钥在此页绑定，密钥加密入库
 */
class Upgrade extends BaseAdminController
{
    /**
     * 升级管理页
     * @return Response
     */
    #[AuthNode(title: '系统升级', module: '系统管理', menu: true)]
    public function index(): Response
    {
        UpgradeService::ensureRegistered();
        $settings = UpgradeService::settings();
        $checks   = UpgradeService::diagnose();

        return $this->page('upgrade/index', [
            'page_title'      => '系统升级',
            'current_version' => UpgradeService::currentVersion(),
            'ignored_version' => UpgradeService::ignoredVersion(),
            'settings'        => $settings,
            'bound'           => $settings['site_id'] !== '' && $settings['site_secret'] !== '',
            'secret_saved'    => $settings['site_secret'] !== '',
            'hmac_saved'      => $settings['hmac_secret'] !== '',
            'backups'         => UpgradeService::backups(),
            'last_log'        => UpgradeService::lastLog(),
            'checks'          => $checks,
            'fail_count'      => count(array_filter($checks, static fn(array $item): bool => !$item['ok'])),
            'php_version'     => PHP_VERSION,
            'os'              => PHP_OS,
            'zip_loaded'      => class_exists(\ZipArchive::class),
            'sodium_loaded'   => function_exists('sodium_crypto_sign_verify_detached'),
        ]);
    }

    /**
     * 检查更新（POST，返回 manifest）
     * @return Response
     */
    #[AuthNode(title: '检查更新', module: '系统管理')]
    public function check(): Response
    {
        if (!$this->request->isPost()) {
            return $this->error('非法请求');
        }
        try {
            return $this->success(UpgradeService::check());
        } catch (\Throwable $e) {
            return $this->error($e->getMessage());
        }
    }

    /**
     * 保存站点绑定（密钥加密入库；留空保持原值）
     * @return Response
     */
    #[AuthNode(title: '保存升级设置', module: '系统管理')]
    public function save(): Response
    {
        if (!$this->request->isPost()) {
            return $this->error('非法请求');
        }
        try {
            $settings = UpgradeService::saveSettings([
                'site_id'     => (string) $this->request->param('site_id', ''),
                'site_secret' => (string) $this->request->param('site_secret', ''),
                'hmac_secret' => (string) $this->request->param('hmac_secret', ''),
                'channel'     => (string) $this->request->param('channel', 'stable'),
            ]);
        } catch (\Throwable $e) {
            return $this->error($e->getMessage());
        }

        return $this->success([
            'site_id' => $settings['site_id'],
            'channel' => $settings['channel'],
            'endpoint' => $settings['endpoint'],
        ], '设置已保存（密钥类字段已加密入库）');
    }

    /**
     * 执行升级（下载 → 校验 → 备份 → 替换 → 迁移，失败自动回滚）
     * @return Response
     */
    #[AuthNode(title: '执行升级', module: '系统管理')]
    public function run(): Response
    {
        if (!$this->request->isPost()) {
            return $this->error('非法请求');
        }
        set_time_limit(600);
        @ini_set('memory_limit', '512M');

        try {
            $result = UpgradeService::upgrade();
        } catch (\Throwable $e) {
            return $this->error($e->getMessage());
        }

        return $this->success($result, '已升级到 ' . $result['to'] . '，请重新登录验证功能');
    }

    /**
     * 暂时忽略指定版本的更新提醒（出现更高版本时会再次提醒）
     * @return Response
     */
    #[AuthNode(title: '忽略升级版本', module: '系统管理')]
    public function ignore(): Response
    {
        if (!$this->request->isPost()) {
            return $this->error('非法请求');
        }
        try {
            $version = trim((string) $this->request->param('version', ''));
            if ($version === '') {
                $manifest = UpgradeService::check(false);
                $version  = (string) ($manifest['version'] ?? '');
            }
            $version = UpgradeService::ignore($version);
        } catch (\Throwable $e) {
            return $this->error($e->getMessage());
        }

        return $this->success(['version' => $version], '已忽略 v' . $version . ' 的更新提醒，出现更高版本时会再次提醒');
    }

    /**
     * 恢复更新提醒（清除已忽略版本）
     * @return Response
     */
    #[AuthNode(title: '恢复升级提醒', module: '系统管理')]
    public function unignore(): Response
    {
        if (!$this->request->isPost()) {
            return $this->error('非法请求');
        }
        try {
            UpgradeService::clearIgnore();
        } catch (\Throwable $e) {
            return $this->error($e->getMessage());
        }

        return $this->success([], '已恢复更新提醒');
    }

    /**
     * 回滚最近一次升级
     * @return Response
     */
    #[AuthNode(title: '回滚升级', module: '系统管理')]
    public function rollback(): Response
    {
        if (!$this->request->isPost()) {
            return $this->error('非法请求');
        }
        try {
            $result = UpgradeService::rollbackLatest();
        } catch (\Throwable $e) {
            return $this->error($e->getMessage());
        }

        return $this->success($result, '已恢复备份 ' . $result['dir'] . '（' . $result['files'] . ' 个文件）');
    }
}
