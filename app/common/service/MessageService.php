<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 站内消息服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use app\common\model\Admin;
use app\common\model\Message;

/**
 * 站内消息服务
 * 负责发送、未读统计、标记已读与删除
 * 消息类型：1=系统 2=公告 3=任务
 */
class MessageService
{
    /** 类型文案 */
    public const TYPES = [1 => '系统消息', 2 => '公告', 3 => '任务通知'];

    /**
     * 发送消息（每个接收人一条记录）
     * @param array $data   title/content/type/link/receiver_ids[]/send_all
     * @param array $sender 发送人（会话 admin）
     * @return int 发送条数
     */
    public static function send(array $data, array $sender): int
    {
        $title    = trim((string) ($data['title'] ?? ''));
        $content  = trim((string) ($data['content'] ?? ''));
        $type     = (int) ($data['type'] ?? 1);
        $link     = trim((string) ($data['link'] ?? ''));
        $sendAll  = (int) ($data['send_all'] ?? 0) === 1;
        $sendSelf = (int) ($data['send_self'] ?? 1) === 1;

        if ($title === '' || mb_strlen($title) > 100) {
            throw new ApiException(1, '请输入 1-100 个字符的消息标题');
        }
        if ($content === '') {
            throw new ApiException(1, '请输入消息内容');
        }
        // 敏感词处理：block 模式命中即拒绝，replace 模式自动替换
        $title   = SensitiveService::audit($title, '消息标题');
        $content = SensitiveService::audit($content, '消息内容');
        if (!isset(self::TYPES[$type])) {
            $type = 1;
        }

        if ($sendAll) {
            $receiverIds = Admin::where('status', '=', 1)->column('id');
        } else {
            $ids = $data['receiver_ids'] ?? [];
            if (is_string($ids)) {
                $ids = explode(',', $ids);
            }
            $receiverIds = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
        }
        if (!$sendSelf && isset($sender['id'])) {
            $receiverIds = array_values(array_diff($receiverIds, [(int) $sender['id']]));
        }
        $receiverIds = array_values(array_filter($receiverIds, static fn($id) => $id > 0));
        if ($receiverIds === []) {
            throw new ApiException(1, '请选择接收人');
        }

        $rows = [];
        foreach ($receiverIds as $receiverId) {
            $rows[] = [
                'sender_id'   => (int) ($sender['id'] ?? 0),
                'receiver_id' => $receiverId,
                'title'       => $title,
                'content'     => $content,
                'type'        => $type,
                'is_read'     => 0,
                'read_time'   => 0,
                'link'        => mb_substr($link, 0, 255),
            ];
        }
        (new Message())->saveAll($rows);

        return count($rows);
    }

    /**
     * 未读数量
     * @param int $adminId
     * @return int
     */
    public static function unreadCount(int $adminId): int
    {
        if ($adminId <= 0) {
            return 0;
        }
        return Message::where('receiver_id', '=', $adminId)->where('is_read', '=', 0)->count();
    }

    /**
     * 最新未读消息（顶栏提醒）
     * @param int $adminId
     * @param int $limit
     * @return array
     */
    public static function latestUnread(int $adminId, int $limit = 8): array
    {
        if ($adminId <= 0) {
            return [];
        }
        $list = Message::where('receiver_id', '=', $adminId)
            ->where('is_read', '=', 0)
            ->order('id desc')
            ->limit($limit)
            ->field('id,title,type,link,create_time')
            ->select()
            ->toArray();
        foreach ($list as &$row) {
            $row['type_text'] = self::TYPES[(int) $row['type']] ?? '';
            $row['time_text'] = fa_time($row['create_time']);
        }
        unset($row);
        return $list;
    }

    /**
     * 标记已读（仅限本人的消息）
     * @param array<int> $ids
     * @param int        $adminId
     * @return int
     */
    public static function markRead(array $ids, int $adminId): int
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === [] || $adminId <= 0) {
            return 0;
        }
        return Message::whereIn('id', $ids)
            ->where('receiver_id', '=', $adminId)
            ->where('is_read', '=', 0)
            ->update(['is_read' => 1, 'read_time' => time(), 'update_time' => time()]);
    }

    /**
     * 全部标记已读
     * @param int $adminId
     * @return int
     */
    public static function markAllRead(int $adminId): int
    {
        if ($adminId <= 0) {
            return 0;
        }
        return Message::where('receiver_id', '=', $adminId)
            ->where('is_read', '=', 0)
            ->update(['is_read' => 1, 'read_time' => time(), 'update_time' => time()]);
    }

    /**
     * 删除本人的消息（软删除）
     * @param array<int> $ids
     * @param int        $adminId
     * @return int
     */
    public static function remove(array $ids, int $adminId): int
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === [] || $adminId <= 0) {
            return 0;
        }
        return Message::whereIn('id', $ids)
            ->where('receiver_id', '=', $adminId)
            ->update(['delete_time' => time(), 'update_time' => time()]);
    }
}