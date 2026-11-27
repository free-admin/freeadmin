<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 站内消息控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\model\Admin;
use app\common\model\Message as MessageModel;
use app\common\service\MarkdownService;
use app\common\service\MessageService;
use think\App;
use think\db\BaseQuery;
use think\Response;

/**
 * 站内消息
 * 收件箱 / 发件箱 / 发送 / 详情 / 已读 / 删除
 */
class Message extends BaseAdminController
{
    /** @var MessageModel */
    protected MessageModel $model;

    /** 列表可搜索参数 */
    protected const FILTER_FIELDS = ['keyword', 'type', 'is_read', 'box'];

    /**
     * 构造函数
     * @param App $app
     */
    public function __construct(App $app)
    {
        parent::__construct($app);
        $this->model = new MessageModel();
    }

    /**
     * 我的消息（收件箱/发件箱）
     * @return Response
     */
    #[AuthNode(title: '我的消息', module: '消息中心', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('message/index', ['page_title' => '我的消息']);
        }
        [$page, $limit] = $this->pageParam();
        $params = $this->only(self::FILTER_FIELDS);
        $count  = $this->buildQuery($params)->count();
        $list   = $this->buildQuery($params)->order('id desc')->page($page, $limit)->select()->toArray();

        $names = Admin::column('nickname', 'id');
        foreach ($list as &$row) {
            $row['sender_name']   = (int) $row['sender_id'] > 0 ? (string) ($names[$row['sender_id']] ?? '') : '系统';
            $row['receiver_name'] = (string) ($names[$row['receiver_id']] ?? '');
            $row['type_text']     = MessageService::TYPES[(int) $row['type']] ?? '';
            $row['create_text']   = fa_time($row['create_time']);
            $row['read_text']     = (int) $row['is_read'] === 1 ? '已读' : '未读';
            $row['summary']       = MarkdownService::plain((string) $row['content'], 60);
            unset($row['content'], $row['delete_time']);
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 发送消息
     * @return Response
     */
    #[AuthNode(title: '发送消息', module: '消息中心', menu: true)]
    public function send(): Response
    {
        if (!$this->request->isPost()) {
            $admins = Admin::where('status', '=', 1)
                ->order('id asc')
                ->field('id,username,nickname')
                ->select()
                ->toArray();
            return $this->page('message/send', [
                'page_title' => '发送消息',
                'admins'     => $admins,
                'types'      => MessageService::TYPES,
            ]);
        }

        $count = MessageService::send($this->only(['title', 'content', 'type', 'link', 'receiver_ids', 'send_all', 'send_self']), (array) $this->admin);

        return $this->success(['count' => $count], '已发送给 ' . $count . ' 个用户');
    }

    /**
     * 消息详情（自动标记已读）
     * @return Response
     */
    #[AuthNode(title: '消息详情', module: '消息中心')]
    public function detail(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = MessageModel::find($id);
        if ($row === null || (int) $row['receiver_id'] !== (int) ($this->admin['id'] ?? 0)) {
            return $this->error('消息不存在或无权查看');
        }
        if ((int) $row['is_read'] !== 1) {
            MessageService::markRead([$id], (int) $this->admin['id']);
            $row['is_read'] = 1;
        }

        $names  = Admin::column('nickname', 'id');
        $sender = (int) $row['sender_id'] > 0 ? (string) ($names[$row['sender_id']] ?? '') : '系统';

        return $this->page('message/detail', [
            'page_title' => $row['title'],
            'row'        => $row->toArray(),
            'sender'     => $sender,
            'type_text'  => MessageService::TYPES[(int) $row['type']] ?? '',
            'create_text' => fa_time($row['create_time']),
            'content_html' => MarkdownService::render((string) $row['content']),
        ]);
    }

    /**
     * 标记已读
     * @return Response
     */
    #[AuthNode(title: '标记已读', module: '消息中心')]
    public function read(): Response
    {
        $ids = $this->parseIds();
        $count = MessageService::markRead($ids, (int) ($this->admin['id'] ?? 0));

        return $this->success(['count' => $count], '已标记 ' . $count . ' 条为已读');
    }

    /**
     * 全部已读
     * @return Response
     */
    #[AuthNode(title: '全部已读', module: '消息中心')]
    public function read_all(): Response
    {
        $count = MessageService::markAllRead((int) ($this->admin['id'] ?? 0));

        return $this->success(['count' => $count], '已全部标记为已读');
    }

    /**
     * 删除消息（仅本人）
     * @return Response
     */
    #[AuthNode(title: '删除消息', module: '消息中心')]
    public function delete(): Response
    {
        $ids = $this->parseIds();
        if ($ids === []) {
            return $this->error('请选择要删除的消息');
        }
        $count = MessageService::remove($ids, (int) ($this->admin['id'] ?? 0));

        return $this->success(['count' => $count], '已删除 ' . $count . ' 条消息');
    }

    /**
     * 未读消息（顶栏提醒）
     * 注意：不加 #[AuthNode]，所有登录用户均可访问
     * @return Response
     */
    public function unread(): Response
    {
        $adminId = (int) ($this->admin['id'] ?? 0);

        return $this->success([
            'count' => MessageService::unreadCount($adminId),
            'list'  => MessageService::latestUnread($adminId, 8),
        ]);
    }

    /**
     * 列表查询构造（默认收件箱）
     * @param array $params
     * @return BaseQuery
     */
    protected function buildQuery(array $params): BaseQuery
    {
        $query   = $this->model->db();
        $adminId = (int) ($this->admin['id'] ?? 0);
        $box     = (string) ($params['box'] ?? 'inbox');
        if ($box === 'sent') {
            $query->where('sender_id', '=', $adminId);
        } else {
            $query->where('receiver_id', '=', $adminId);
        }

        $keyword = trim((string) ($params['keyword'] ?? ''));
        if ($keyword !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $keyword) . '%';
            $query->where('title', 'like', $like);
        }
        if (isset($params['type']) && $params['type'] !== '') {
            $query->where('type', '=', (int) $params['type']);
        }
        if (isset($params['is_read']) && $params['is_read'] !== '') {
            $query->where('is_read', '=', (int) $params['is_read']);
        }
        return $query;
    }
}