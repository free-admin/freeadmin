<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 微信账号管理控制器（公众号 / 小程序）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\exception\ApiException;
use app\common\library\wechat\MiniProgramApi;
use app\common\library\wechat\OfficialAccountApi;
use app\common\library\wechat\WechatException;
use app\common\library\wechat\WechatService;
use app\common\model\UserSocial;
use app\common\model\WechatAccount as WechatAccountModel;
use app\common\model\WechatFans;
use app\common\service\WechatFanService;
use think\facade\Db;
use think\facade\Log;
use think\Response;

/**
 * 公众号 / 小程序账号管理
 * 支持个人、企业等主体类型，AppSecret 使用 AesCrypto 加密存储
 * 账号列表提供：连通性检测、粉丝同步、自定义菜单、接口调试
 */
class Wechat extends BaseAdminController
{
    /**
     * 账号列表
     * @return Response
     */
    #[AuthNode(title: '公众号/小程序', module: '微信管理', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('wechat/index', [
                'page_title' => '公众号/小程序',
            ]);
        }

        [$page, $limit] = $this->pageParam();
        $query = WechatAccountModel::where('1=1');

        $keyword = trim((string) $this->request->param('keyword', ''));
        if ($keyword !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $keyword) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)->whereOr('appid', 'like', $like);
            });
        }
        $type = trim((string) $this->request->param('type', ''));
        if ($type !== '') {
            $query->where('type', '=', $type);
        }
        $status = $this->request->param('status', '');
        if ($status !== '' && $status !== null) {
            $query->where('status', '=', (int) $status);
        }

        $count = $query->count();
        $list  = $query->order('id asc')->page($page, $limit)->select()->toArray();
        $ids   = array_column($list, 'id');

        // AppSecret 是否已配置（字段默认隐藏，单独查询原始值）
        $secrets = $ids === [] ? [] : WechatAccountModel::whereIn('id', $ids)->column('appsecret', 'id');
        // 粉丝数统计
        $fanCounts = [];
        if ($ids !== []) {
            $fanRows = Db::name('wechat_fans')
                ->whereIn('account_id', $ids)
                ->field('account_id, COUNT(*) AS total')
                ->group('account_id')
                ->select()
                ->toArray();
            $fanCounts = array_column($fanRows, 'total', 'account_id');
        }

        $domain = rtrim((string) $this->request->domain(), '/');
        foreach ($list as &$row) {
            $rowType = (string) $row['type'];
            $row['type_text']        = $rowType === WechatAccountModel::TYPE_MINI ? '小程序' : '公众号';
            $row['account_type_text'] = WechatAccountModel::ACCOUNT_TYPES[(string) $row['account_type']] ?? (string) $row['account_type'];
            $row['verify_type_text']  = WechatAccountModel::VERIFY_TYPES[(string) $row['verify_type']] ?? '其他';
            $row['appsecret_set']     = trim((string) ($secrets[$row['id']] ?? '')) !== '' ? 1 : 0;
            $row['fans_count']        = (int) ($fanCounts[$row['id']] ?? 0);
            $row['webhook_url']       = $rowType === WechatAccountModel::TYPE_OFFICIAL
                ? $domain . '/api/wechatserver/serve?account_id=' . (int) $row['id']
                : '';
            $row['create_text']       = (int) $row['create_time'] > 0 ? fa_time($row['create_time']) : '';
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 新增账号
     * @return Response
     */
    #[AuthNode(title: '新增账号', module: '微信管理')]
    public function add(): Response
    {
        if (!$this->request->isPost()) {
            return $this->page('wechat/form', [
                'page_title' => '新增微信账号',
                'form_url'   => '/admin/wechat/add',
                'has_secret' => false,
                'row'        => [
                    'id'           => 0,
                    'name'         => '',
                    'type'         => WechatAccountModel::TYPE_OFFICIAL,
                    'account_type' => 'service',
                    'verify_type'  => 'personal',
                    'appid'        => '',
                    'token'        => '',
                    'aes_key'      => '',
                    'original_id'  => '',
                    'qrcode'       => '',
                    'remark'       => '',
                    'status'       => 1,
                    'create_time'  => 0,
                ],
            ]);
        }

        WechatAccountModel::create($this->formData());

        return $this->success([], '微信账号已添加');
    }

    /**
     * 编辑账号
     * @return Response
     */
    #[AuthNode(title: '编辑账号', module: '微信管理')]
    public function edit(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = WechatAccountModel::find($id);
        if ($row === null) {
            return $this->error('微信账号不存在');
        }

        if (!$this->request->isPost()) {
            $domain = rtrim((string) $this->request->domain(), '/');
            return $this->page('wechat/form', [
                'page_title' => '编辑微信账号',
                'form_url'   => '/admin/wechat/edit',
                'has_secret' => trim((string) $row->getAttr('appsecret')) !== '',
                'row'        => $row->toArray(),
                'webhook_url' => (string) $row->type === WechatAccountModel::TYPE_OFFICIAL
                    ? $domain . '/api/wechatserver/serve?account_id=' . $id
                    : '',
            ]);
        }

        $row->save($this->formData($id));

        return $this->success([], '微信账号已保存');
    }

    /**
     * 删除账号（同时清理该账号的粉丝与用户绑定）
     * @return Response
     */
    #[AuthNode(title: '删除账号', module: '微信管理')]
    public function delete(): Response
    {
        $ids = $this->parseIds(50);
        if ($ids === []) {
            return $this->error('请选择要删除的账号');
        }

        $count = $this->transaction(function () use ($ids) {
            $count = WechatAccountModel::whereIn('id', $ids)->delete();
            WechatFans::whereIn('account_id', $ids)->delete();
            UserSocial::whereIn('account_id', $ids)->delete();
            return $count;
        });

        return $this->success(['count' => $count], '已删除 ' . $count . ' 个账号及其粉丝、绑定数据');
    }

    /**
     * 启用/停用
     * @return Response
     */
    #[AuthNode(title: '修改状态', module: '微信管理')]
    public function status(): Response
    {
        $ids = $this->parseIds(100);
        if ($ids === []) {
            return $this->error('请选择要操作的账号');
        }
        $status = (int) $this->request->param('status', 0) === 1 ? 1 : 0;
        $count  = WechatAccountModel::whereIn('id', $ids)->update([
            'status'      => $status,
            'update_time' => time(),
        ]);

        return $this->success(['count' => $count], $status === 1 ? '已启用 ' . $count . ' 个账号' : '已停用 ' . $count . ' 个账号');
    }

    /**
     * 连通性检测（强制刷新 access_token / jsapi_ticket）
     * @return Response
     */
    #[AuthNode(title: '连通性检测', module: '微信管理')]
    public function test(): Response
    {
        $account = WechatAccountModel::find((int) $this->request->param('id', 0));
        if ($account === null) {
            return $this->error('微信账号不存在');
        }

        try {
            $client = WechatService::client($account);
            $token  = $client->accessToken(true);
            $ticket = false;
            if ((string) $account->type === WechatAccountModel::TYPE_OFFICIAL) {
                try {
                    $client->jssdkTicket(true);
                    $ticket = true;
                } catch (WechatException) {
                    // 未认证订阅号可能无 jsapi_ticket 权限，不影响账号可用性
                }
            }
            Log::info('[freeadmin] 微信账号连通性检测成功：' . (string) $account->name);

            return $this->success([
                'token_length' => strlen($token),
                'ticket_ok'    => $ticket,
            ], '连接成功：access_token 正常' . ($ticket ? '，jsapi_ticket 正常' : ''));
        } catch (\Throwable $e) {
            return $this->error('连接失败：' . $e->getMessage());
        }
    }

    /**
     * 同步公众号粉丝
     * @return Response
     */
    #[AuthNode(title: '同步粉丝', module: '微信管理')]
    public function sync_fans(): Response
    {
        $account = WechatAccountModel::find((int) $this->request->param('id', 0));
        if ($account === null) {
            return $this->error('微信账号不存在');
        }
        if ((string) $account->type !== WechatAccountModel::TYPE_OFFICIAL) {
            return $this->error('仅公众号支持同步粉丝');
        }

        try {
            $result = WechatFanService::syncAccount($account);
        } catch (\Throwable $e) {
            return $this->error('同步失败：' . $e->getMessage());
        }

        $msg = '同步完成：拉取 ' . $result['pulled'] . ' 个粉丝，写入 ' . $result['synced'] . ' 条';
        if ($result['unsubscribed'] > 0) {
            $msg .= '，标记取关 ' . $result['unsubscribed'] . ' 条';
        }
        if (!$result['complete']) {
            $msg .= '（粉丝量较大，本次仅同步前 10000 个）';
        }

        return $this->success($result, $msg);
    }

    /**
     * 自定义菜单（查看 / 发布 / 删除）
     * @return Response
     */
    #[AuthNode(title: '自定义菜单', module: '微信管理')]
    public function menu(): Response
    {
        $id      = (int) ($this->request->param('id') ?: $this->request->param('account_id', 0));
        $account = WechatAccountModel::find($id);
        if ($account === null) {
            return $this->error('微信账号不存在');
        }
        if ((string) $account->type !== WechatAccountModel::TYPE_OFFICIAL) {
            return $this->error('仅公众号支持自定义菜单');
        }

        $api = null;
        try {
            $api = new OfficialAccountApi(WechatService::client($account));
        } catch (\Throwable $e) {
            if (!$this->request->isPost()) {
                return $this->error('无法连接微信接口：' . $e->getMessage());
            }
            return $this->error('无法连接微信接口：' . $e->getMessage());
        }

        if (!$this->request->isPost()) {
            $menu  = [];
            $error = '';
            try {
                $res  = $api->menuGet();
                $menu = (array) ($res['menu'] ?? []);
            } catch (WechatException $e) {
                // 46003 = 菜单不存在，属正常状态
                if ($e->getWechatCode() !== 46003) {
                    $error = $e->getMessage();
                }
            }
            $menuJson = $menu === []
                ? "{\n    \"button\": []\n}"
                : (string) json_encode($menu, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return $this->page('wechat/menu', [
                'page_title' => '自定义菜单 - ' . (string) $account->name,
                'account'    => $account->toArray(),
                'menu_json'  => $menuJson,
                'error'      => $error,
            ]);
        }

        $op = (string) $this->request->param('op', 'save');
        try {
            if ($op === 'delete') {
                $api->menuDelete();
                return $this->success([], '自定义菜单已删除');
            }

            $raw  = trim((string) $this->request->param('menu', ''));
            $menu = json_decode($raw, true);
            if (!is_array($menu) || !isset($menu['button']) || !is_array($menu['button'])) {
                throw new ApiException(1, '菜单 JSON 格式不正确：必须包含 button 数组');
            }
            $api->menuCreate($menu);

            return $this->success([], '自定义菜单已发布');
        } catch (WechatException $e) {
            return $this->error('微信返回错误（' . $e->getWechatCode() . '）：' . $e->getMessage());
        } catch (ApiException $e) {
            return $this->error($e->getMessage());
        }
    }

    /**
     * 接口调试（通用调用微信任意接口，自动追加 access_token）
     * @return Response
     */
    #[AuthNode(title: '接口调试', module: '微信管理')]
    public function api(): Response
    {
        if (!$this->request->isPost()) {
            return $this->page('wechat/api', [
                'page_title' => '微信接口调试',
                'accounts'   => $this->accountList(),
                'default_id' => (int) $this->request->param('id', 0),
            ]);
        }

        $account = WechatAccountModel::find((int) $this->request->param('account_id', 0));
        if ($account === null) {
            return $this->error('请选择要调试的微信账号');
        }

        $path = trim((string) $this->request->param('path', ''));
        if ($path === '' || !str_starts_with($path, '/')) {
            return $this->error('接口路径必须以 / 开头，例如 /cgi-bin/user/get');
        }

        try {
            $query  = $this->jsonParam('query');
            $data   = $this->jsonParam('data', true);
            $client = WechatService::client($account);
            $api    = (string) $account->type === WechatAccountModel::TYPE_MINI
                ? new MiniProgramApi($client)
                : new OfficialAccountApi($client);
            $result = $api->call($path, $query, $data);

            return $this->success($result, '接口调用成功');
        } catch (WechatException $e) {
            return $this->error('微信返回错误（' . $e->getWechatCode() . '）：' . $e->getMessage());
        } catch (ApiException $e) {
            return $this->error($e->getMessage());
        } catch (\Throwable $e) {
            return $this->error('调用失败：' . $e->getMessage());
        }
    }

    /**
     * 账号下拉数据（含类型标识）
     * @return array
     */
    protected function accountList(): array
    {
        $list = WechatAccountModel::field('id,name,type,account_type')->order('id asc')->select()->toArray();
        foreach ($list as &$row) {
            $row['label'] = (string) $row['name'] . ((string) $row['type'] === WechatAccountModel::TYPE_MINI ? '（小程序）' : '（公众号）');
        }
        unset($row);

        return $list;
    }

    /**
     * 解析 JSON 参数
     * @param string $name          参数名
     * @param bool   $nullWhenEmpty 空串时返回 null（用于区分 GET / POST）
     * @return array|null
     */
    protected function jsonParam(string $name, bool $nullWhenEmpty = false): ?array
    {
        $raw = trim((string) $this->request->param($name, ''));
        if ($raw === '') {
            return $nullWhenEmpty ? null : [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new ApiException(1, $name . ' 必须是合法的 JSON 对象/数组');
        }

        return $data;
    }

    /**
     * 表单数据校验与归一化
     * @param int $excludeId 编辑时排除自身
     * @return array
     */
    protected function formData(int $excludeId = 0): array
    {
        $data = $this->only(['name', 'type', 'account_type', 'verify_type', 'appid', 'appsecret', 'token', 'aes_key', 'original_id', 'qrcode', 'remark', 'status']);

        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 100) {
            throw new ApiException(1, '请输入 1-100 个字符的账号名称');
        }

        $type = trim((string) ($data['type'] ?? ''));
        if (!in_array($type, [WechatAccountModel::TYPE_OFFICIAL, WechatAccountModel::TYPE_MINI], true)) {
            throw new ApiException(1, '账号类型不正确');
        }

        $appid = trim((string) ($data['appid'] ?? ''));
        if ($appid === '' || !preg_match('/^[A-Za-z0-9]{6,64}$/', $appid)) {
            throw new ApiException(1, '请填写正确的 AppID（6-64 位字母或数字）');
        }
        $exists = WechatAccountModel::where('appid', '=', $appid)->where('id', '<>', $excludeId)->count();
        if ($exists > 0) {
            throw new ApiException(1, '该 AppID 已被其他账号使用');
        }

        $verifyType = trim((string) ($data['verify_type'] ?? 'personal'));
        if (!isset(WechatAccountModel::VERIFY_TYPES[$verifyType])) {
            $verifyType = 'personal';
        }

        $accountType = trim((string) ($data['account_type'] ?? ''));
        if ($type === WechatAccountModel::TYPE_MINI) {
            $accountType = 'mini';
        } elseif (!in_array($accountType, ['subscribe', 'service'], true)) {
            $accountType = 'service';
        }

        $token = trim((string) ($data['token'] ?? ''));
        if ($token !== '' && !preg_match('/^[A-Za-z0-9_\-]{3,64}$/', $token)) {
            throw new ApiException(1, '服务器配置 Token 仅支持字母、数字、下划线和中划线（3-64 位）');
        }

        $aesKey = trim((string) ($data['aes_key'] ?? ''));
        if ($aesKey !== '' && strlen($aesKey) !== 43) {
            throw new ApiException(1, '消息加解密密钥 EncodingAESKey 必须为 43 位');
        }

        $row = [
            'name'         => $name,
            'type'         => $type,
            'account_type' => $accountType,
            'verify_type'  => $verifyType,
            'appid'        => $appid,
            'token'        => $token,
            'aes_key'      => $aesKey,
            'original_id'  => mb_substr(trim((string) ($data['original_id'] ?? '')), 0, 64),
            'qrcode'       => mb_substr(trim((string) ($data['qrcode'] ?? '')), 0, 255),
            'remark'       => mb_substr(trim((string) ($data['remark'] ?? '')), 0, 255),
            'status'       => (int) ($data['status'] ?? 0) === 1 ? 1 : 0,
        ];

        // 留空表示不修改（编辑场景）；新增时必须填写
        $secret = trim((string) ($data['appsecret'] ?? ''));
        if ($secret !== '') {
            if (strlen($secret) < 16 || strlen($secret) > 128) {
                throw new ApiException(1, 'AppSecret 长度不正确');
            }
            $row['appsecret'] = $secret;
        } elseif ($excludeId === 0) {
            throw new ApiException(1, '请填写 AppSecret');
        }

        return $row;
    }
}