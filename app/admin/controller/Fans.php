<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 微信粉丝管理控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\library\wechat\OfficialAccountApi;
use app\common\library\wechat\WechatService;
use app\common\model\User as UserModel;
use app\common\model\WechatAccount as WechatAccountModel;
use app\common\model\WechatFans;
use app\common\service\WechatFanService;
use think\Response;

/**
 * 公众号粉丝管理
 * 数据来源：微信服务器回调（关注/取关）与手动同步
 * 备注会同步到微信公众平台（仅公众号，长度上限 30 字）
 */
class Fans extends BaseAdminController
{
    /**
     * 粉丝列表
     * @return Response
     */
    #[AuthNode(title: '粉丝管理', module: '微信管理', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('fans/index', [
                'page_title' => '粉丝管理',
                'accounts'   => $this->accountList(),
            ]);
        }

        [$page, $limit] = $this->pageParam();
        $query = WechatFans::where('1=1');

        $accountId = (int) $this->request->param('account_id', 0);
        if ($accountId > 0) {
            $query->where('account_id', '=', $accountId);
        }
        $keyword = trim((string) $this->request->param('keyword', ''));
        if ($keyword !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $keyword) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('nickname', 'like', $like)
                    ->whereOr('openid', 'like', $like)
                    ->whereOr('unionid', 'like', $like);
            });
        }
        $subscribe = $this->request->param('subscribe', '');
        if ($subscribe !== '' && $subscribe !== null) {
            $query->where('subscribe', '=', (int) $subscribe);
        }

        $count = $query->count();
        $list  = $query->order('id desc')->page($page, $limit)->select()->toArray();

        $accountIds = array_values(array_unique(array_map('intval', array_column($list, 'account_id'))));
        $userIds    = array_values(array_unique(array_filter(array_map('intval', array_column($list, 'user_id')))));
        $accounts   = $accountIds === [] ? [] : WechatAccountModel::whereIn('id', $accountIds)->column('name', 'id');
        $users      = [];
        if ($userIds !== []) {
            foreach (UserModel::whereIn('id', $userIds)->field('id,username,nickname')->select()->toArray() as $user) {
                $users[(int) $user['id']] = trim((string) ($user['nickname'] !== '' ? $user['nickname'] : $user['username']));
            }
        }

        foreach ($list as &$row) {
            $row['account_name']       = (string) ($accounts[$row['account_id']] ?? '-');
            $row['gender_text']        = [1 => '男', 2 => '女'][(int) $row['gender']] ?? '未知';
            $row['subscribe_text']     = (int) $row['subscribe'] === 1 ? '已关注' : '未关注';
            $row['subscribe_time_text'] = (int) $row['subscribe_time'] > 0 ? fa_time($row['subscribe_time']) : '-';
            $row['user_label']         = (int) $row['user_id'] > 0
                ? (string) ($users[(int) $row['user_id']] ?? ('#' . $row['user_id']))
                : '';
            $row['create_text']        = (int) $row['create_time'] > 0 ? fa_time($row['create_time']) : '';
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 同步粉丝（按账号）
     * @return Response
     */
    #[AuthNode(title: '同步粉丝', module: '微信管理')]
    public function sync(): Response
    {
        $accountId = (int) ($this->request->param('account_id') ?: $this->request->param('id', 0));
        $account   = WechatAccountModel::find($accountId);
        if ($account === null) {
            return $this->error('请先选择要同步的公众号账号');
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
     * 修改粉丝备注（同步到微信公众平台）
     * @return Response
     */
    #[AuthNode(title: '修改备注', module: '微信管理')]
    public function remark(): Response
    {
        $row = WechatFans::find((int) $this->request->param('id', 0));
        if ($row === null) {
            return $this->error('粉丝不存在');
        }

        $remark = mb_substr(trim((string) $this->request->param('remark', '')), 0, 30);
        $pushed = false;
        $notice = '';

        $account = WechatAccountModel::find((int) $row->account_id);
        if ($account !== null && (string) $account->type === WechatAccountModel::TYPE_OFFICIAL) {
            try {
                $api = new OfficialAccountApi(WechatService::client($account));
                $api->userRemark((string) $row->openid, $remark);
                $pushed = true;
            } catch (\Throwable $e) {
                $notice = '（微信侧同步失败：' . $e->getMessage() . '）';
            }
        }

        $row->save(['remark' => $remark]);

        return $this->success(['pushed' => $pushed], '备注已保存' . $notice);
    }

    /**
     * 删除粉丝记录（仅删除本地数据，不影响微信侧关注关系）
     * @return Response
     */
    #[AuthNode(title: '删除粉丝', module: '微信管理')]
    public function delete(): Response
    {
        $ids = $this->parseIds(100);
        if ($ids === []) {
            return $this->error('请选择要删除的粉丝');
        }
        $count = WechatFans::whereIn('id', $ids)->delete();

        return $this->success(['count' => $count], '已删除 ' . $count . ' 条粉丝记录');
    }

    /**
     * 公众号账号下拉数据
     * @return array
     */
    protected function accountList(): array
    {
        $list = WechatAccountModel::where('type', '=', WechatAccountModel::TYPE_OFFICIAL)
            ->field('id,name')
            ->order('id asc')
            ->select()
            ->toArray();

        return $list;
    }
}