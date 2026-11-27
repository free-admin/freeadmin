<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 短信管理控制器（发送记录 / 测试发送）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\model\Admin;
use app\common\model\SmsLog;
use app\common\service\SmsService;
use think\Response;

/**
 * 短信管理
 * 配置在系统配置 → 短信设置，本模块只读日志 + 测试发送
 */
class Sms extends BaseAdminController
{
    /**
     * 短信发送记录
     * @return Response
     */
    #[AuthNode(title: '短信记录', module: '消息中心', menu: true)]
    public function log(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('sms/log', [
                'page_title'  => '短信记录',
                'drivers'     => SmsService::DRIVERS,
                'driver'      => SmsService::driverName(),
                'driver_text' => SmsService::DRIVERS[SmsService::driverName()] ?? '',
            ]);
        }
        [$page, $limit] = $this->pageParam();
        $query = SmsLog::where('1=1');

        $mobile = trim((string) $this->request->param('mobile', ''));
        if ($mobile !== '') {
            $query->where('mobile', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], $mobile) . '%');
        }
        $driver = trim((string) $this->request->param('driver', ''));
        if ($driver !== '') {
            $query->where('driver', '=', $driver);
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
            $row['driver_text']     = SmsService::DRIVERS[(string) $row['driver']] ?? (string) $row['driver'];
            $row['status_text']     = (int) $row['status'] === 1 ? '成功' : '失败';
            $row['admin_name']      = (int) $row['admin_id'] > 0 ? (string) ($names[$row['admin_id']] ?? '') : '系统';
            $row['content_summary'] = mb_substr((string) $row['content'], 0, 80);
            $row['create_text']     = fa_time($row['create_time']);
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 测试发送短信
     * @return Response
     */
    #[AuthNode(title: '测试发送短信', module: '消息中心')]
    public function send_test(): Response
    {
        $driver = SmsService::driverName();
        if (!$this->request->isPost()) {
            return $this->page('sms/send_test', [
                'page_title'  => '短信测试',
                'driver'      => $driver,
                'driver_text' => SmsService::DRIVERS[$driver] ?? '',
            ]);
        }

        $mobile     = trim((string) $this->request->param('mobile', ''));
        $content    = trim((string) $this->request->param('content', ''));
        $scene      = trim((string) $this->request->param('scene', 'test'));
        $paramsJson = trim((string) $this->request->param('params', ''));

        $params = [];
        if ($paramsJson !== '') {
            $decoded = json_decode($paramsJson, true);
            if (!is_array($decoded)) {
                return $this->error('模板参数必须是 JSON 对象，如 {"code":"1234"}');
            }
            $params = $decoded;
        }

        $result = SmsService::send($mobile, $content, $scene, $params, (int) ($this->admin['id'] ?? 0));
        if ((int) $result['status'] !== 1) {
            return $this->error('发送失败：' . $result['result']);
        }

        return $this->success($result, '发送成功（' . (SmsService::DRIVERS[$driver] ?? $driver) . '）');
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