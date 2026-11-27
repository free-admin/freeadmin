<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 邮件管理控制器（发送记录 / 测试发送）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\model\Admin;
use app\common\model\MailLog;
use app\common\service\MailService;
use think\Response;

/**
 * 邮件管理
 * 配置在系统配置 → 邮件设置，本模块只读日志 + 测试发送
 */
class Mail extends BaseAdminController
{
    /**
     * 邮件发送记录
     * @return Response
     */
    #[AuthNode(title: '邮件记录', module: '消息中心', menu: true)]
    public function log(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('mail/log', [
                'page_title'  => '邮件记录',
                'driver'      => MailService::driverName(),
                'driver_text' => MailService::DRIVERS[MailService::driverName()] ?? '',
            ]);
        }
        [$page, $limit] = $this->pageParam();
        $query = MailLog::where('1=1');

        $toAddr = trim((string) $this->request->param('to_addr', ''));
        if ($toAddr !== '') {
            $query->where('to_addr', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], $toAddr) . '%');
        }
        $subject = trim((string) $this->request->param('subject', ''));
        if ($subject !== '') {
            $query->where('subject', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], $subject) . '%');
        }
        $scene = trim((string) $this->request->param('scene', ''));
        if ($scene !== '') {
            $query->where('scene', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], $scene) . '%');
        }
        $status = $this->request->param('status', '');
        if ($status !== '' && $status !== null) {
            $query->where('status', '=', (int) $status);
        }
        [$start, $end] = $this->timeRange();
        if ($start > 0) {
            $query->where('create_time', '>=', $start);
        }
        if ($end > 0) {
            $query->where('create_time', '<=', $end);
        }

        $count = $query->count();
        $list  = $query->order('id desc')->page($page, $limit)->select()->toArray();
        $names = Admin::column('nickname', 'id');
        foreach ($list as &$row) {
            $row['status_text']     = (int) $row['status'] === 1 ? '成功' : '失败';
            $row['admin_name']      = (int) $row['admin_id'] > 0 ? (string) ($names[$row['admin_id']] ?? '') : '系统';
            $row['content_summary'] = mb_substr((string) $row['content'], 0, 500);
            $row['create_text']     = fa_time($row['create_time']);
            unset($row['content']);
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 测试发送邮件
     * @return Response
     */
    #[AuthNode(title: '测试发送邮件', module: '消息中心')]
    public function send_test(): Response
    {
        $driver = MailService::driverName();
        if (!$this->request->isPost()) {
            return $this->page('mail/send_test', [
                'page_title'  => '邮件测试',
                'driver'      => $driver,
                'driver_text' => MailService::DRIVERS[$driver] ?? '',
            ]);
        }

        $to      = trim((string) $this->request->param('to', ''));
        $subject = trim((string) $this->request->param('subject', ''));
        $content = (string) $this->request->param('content', '');
        $scene   = trim((string) $this->request->param('scene', 'test'));

        $result = MailService::send($to, $subject, $content, $scene, (int) ($this->admin['id'] ?? 0));
        if ((int) $result['status'] !== 1) {
            return $this->error('发送失败：' . $result['error']);
        }

        return $this->success($result, '发送成功（' . (MailService::DRIVERS[$driver] ?? $driver) . '）');
    }

    /**
     * 时间范围参数解析
     * @return array{0:int,1:int}
     */
    protected function timeRange(): array
    {
        $start = trim((string) $this->request->param('create_time_start', ''));
        $end   = trim((string) $this->request->param('create_time_end', ''));
        $ts    = $start !== '' ? (int) strtotime($start) : 0;
        $te    = $end !== '' ? (int) strtotime($end . ' 23:59:59') : 0;
        if ($ts <= 0 || $ts > 4102416000) {
            $ts = 0;
        }
        if ($te <= 0 || $te > 4102416000) {
            $te = 0;
        }

        return [$ts, $te];
    }
}