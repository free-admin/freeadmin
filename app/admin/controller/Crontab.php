<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 定时任务控制器（列表 / 表单 / 启停 / 立即执行 / 日志）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\library\CronExpression;
use app\common\model\Crontab as CrontabModel;
use app\common\model\CrontabLog;
use app\common\service\CrontabService;
use think\Response;

/**
 * 定时任务
 * 执行器：php think freeadmin:crontab（--once=1 单轮）
 */
class Crontab extends BaseAdminController
{
    /**
     * 任务列表
     * @return Response
     */
    #[AuthNode(title: '定时任务', module: '系统管理', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('crontab/index', ['page_title' => '定时任务']);
        }
        [$page, $limit] = $this->pageParam();
        $query = CrontabModel::where('1=1');

        $keyword = trim((string) $this->request->param('keyword', ''));
        if ($keyword !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $keyword) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)->whereOr('task', 'like', $like);
            });
        }
        $status = $this->request->param('status', '');
        if ($status !== '' && $status !== null) {
            $query->where('status', '=', (int) $status);
        }

        $count = $query->count();
        $list  = $query->order('id desc')->page($page, $limit)->select()->toArray();
        foreach ($list as &$row) {
            $row['last_text']   = (int) $row['last_run'] > 0 ? fa_time($row['last_run']) : '从未执行';
            $row['next_text']   = (int) $row['next_run'] > 0 ? fa_time($row['next_run']) : '未排期';
            $row['create_text'] = fa_time($row['create_time']);
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 新增任务
     * @return Response
     */
    #[AuthNode(title: '新增任务', module: '系统管理')]
    public function add(): Response
    {
        if (!$this->request->isPost()) {
            return $this->page('crontab/form', [
                'page_title' => '新增任务',
                'form_url'   => '/admin/crontab/add',
                'row'        => [
                    'id'       => 0,
                    'name'     => '',
                    'task'     => '',
                    'cron'     => '*/5 * * * *',
                    'status'   => 1,
                    'next_run' => 0,
                    'remark'   => '',
                ],
            ]);
        }

        $data = $this->formData();
        $data['next_run'] = (int) $data['status'] === 1
            ? (new CronExpression($data['cron']))->nextRun()
            : 0;
        CrontabModel::create($data);

        return $this->success([], '任务已创建');
    }

    /**
     * 编辑任务
     * @return Response
     */
    #[AuthNode(title: '编辑任务', module: '系统管理')]
    public function edit(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = CrontabModel::find($id);
        if ($row === null) {
            return $this->error('任务不存在');
        }

        if (!$this->request->isPost()) {
            return $this->page('crontab/form', [
                'page_title' => '编辑任务',
                'form_url'   => '/admin/crontab/edit',
                'row'        => $row->toArray(),
            ]);
        }

        $data = $this->formData();
        $data['next_run'] = (int) $data['status'] === 1
            ? (new CronExpression($data['cron']))->nextRun()
            : 0;
        $row->save($data);

        return $this->success([], '任务已保存');
    }

    /**
     * 删除任务（连带执行日志）
     * @return Response
     */
    #[AuthNode(title: '删除任务', module: '系统管理')]
    public function delete(): Response
    {
        $ids = $this->parseIds();
        if ($ids === []) {
            return $this->error('请选择要删除的任务');
        }
        $count = CrontabModel::whereIn('id', $ids)->delete();
        CrontabLog::whereIn('crontab_id', $ids)->delete();

        return $this->success(['count' => $count], '已删除 ' . $count . ' 个任务');
    }

    /**
     * 启用/停用
     * @return Response
     */
    #[AuthNode(title: '修改状态', module: '系统管理')]
    public function status(): Response
    {
        $id     = (int) $this->request->param('id', 0);
        $status = (int) $this->request->param('status', 0) === 1 ? 1 : 0;
        $row    = CrontabModel::find($id);
        if ($row === null) {
            return $this->error('任务不存在');
        }
        $nextRun = $status === 1 ? (new CronExpression((string) $row['cron']))->nextRun() : 0;
        $row->save(['status' => $status, 'next_run' => $nextRun]);

        return $this->success([], $status === 1 ? '任务已启用' : '任务已停用');
    }

    /**
     * 立即执行一次
     * @return Response
     */
    #[AuthNode(title: '立即执行', module: '系统管理')]
    public function run(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = CrontabModel::find($id);
        if ($row === null) {
            return $this->error('任务不存在');
        }

        $result = CrontabService::runTask($row->toArray());
        $output = mb_substr($result['output'], 0, 1000);

        return $result['status'] === 1
            ? $this->success($result, '执行成功，耗时 ' . $result['duration'] . ' ms：' . $output)
            : $this->error('执行失败：' . $output);
    }

    /**
     * 执行日志（GET 打开页面，AJAX 返回列表）
     * @return Response
     */
    #[AuthNode(title: '执行日志', module: '系统管理')]
    public function logs(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = $id > 0 ? CrontabModel::find($id) : null;

        if (!$this->request->isAjax()) {
            return $this->page('crontab/logs', [
                'page_title' => $row !== null ? '执行日志 - ' . $row['name'] : '执行日志',
                'crontab_id' => $id,
                'task_name'  => $row !== null ? (string) $row['name'] : '全部任务',
            ]);
        }

        [$page, $limit] = $this->pageParam();
        $query = CrontabLog::where('1=1');
        if ($id > 0) {
            $query->where('crontab_id', '=', $id);
        }
        $status = $this->request->param('status', '');
        if ($status !== '' && $status !== null) {
            $query->where('status', '=', (int) $status);
        }

        $count  = $query->count();
        $list   = $query->order('id desc')->page($page, $limit)->select()->toArray();
        $names  = CrontabModel::column('name', 'id');
        foreach ($list as &$item) {
            $item['task_name']   = (string) ($names[$item['crontab_id']] ?? '已删除任务');
            $item['status_text'] = (int) $item['status'] === 1 ? '成功' : '失败';
            $item['start_text']  = fa_time($item['start_time']);
            $item['output_text'] = mb_substr(trim((string) $item['output']), 0, 200);
        }
        unset($item);

        return $this->table($list, $count);
    }

    /**
     * 表单数据校验与归一化
     * @return array
     */
    protected function formData(): array
    {
        $data = $this->only(['name', 'task', 'cron', 'status', 'remark']);

        $data['name'] = trim((string) ($data['name'] ?? ''));
        $data['task'] = trim((string) ($data['task'] ?? ''));
        $data['cron'] = trim((string) ($data['cron'] ?? ''));
        if ($data['name'] === '' || mb_strlen($data['name']) > 50) {
            throw new \app\common\exception\ApiException(1, '请输入 1-50 个字符的任务名称');
        }
        if ($data['task'] === '' || mb_strlen($data['task']) > 500) {
            throw new \app\common\exception\ApiException(1, '请输入执行目标（命令 / url: / shell: / Class@method）');
        }
        if (!CronExpression::isValid($data['cron'])) {
            throw new \app\common\exception\ApiException(1, 'cron 表达式不合法，需为 5 段：分 时 日 月 周');
        }
        $data['status'] = (int) ($data['status'] ?? 0) === 1 ? 1 : 0;
        $data['remark'] = mb_substr(trim((string) ($data['remark'] ?? '')), 0, 255);

        return $data;
    }
}