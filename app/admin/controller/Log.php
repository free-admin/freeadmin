<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 日志管理控制器（操作日志 / 接口日志）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\library\excel\Excel;
use app\common\model\ApiLog;
use app\common\model\Log as LogModel;
use app\common\service\GeneratedAppService;
use app\common\service\LogService;
use think\Response;

/**
 * 日志管理
 * 只读模块：列表、详情、导出、清理；API 日志独立分页
 */
class Log extends BaseAdminController
{
    /**
     * 操作日志列表
     * @return Response
     */
    #[AuthNode(title: '操作日志', module: '系统管理', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('log/index', [
                'page_title' => '操作日志',
                'apps'       => GeneratedAppService::logApps(),
            ]);
        }
        [$list, $count] = $this->logQuery();

        return $this->table($list, $count);
    }

    /**
     * 日志详情
     * @return Response
     */
    #[AuthNode(title: '日志详情', module: '系统管理')]
    public function detail(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = LogModel::find($id);
        if ($row === null) {
            return $this->error('日志不存在');
        }
        $data           = $row->toArray();
        $data['params'] = (array) $row['params'];
        $data['create_text'] = fa_time($row['create_time']);
        $data['node_title']  = LogService::nodeTitle((string) $row['url']);

        return $this->success($data);
    }

    /**
     * 导出操作日志（CSV）
     * @return Response
     */
    #[AuthNode(title: '导出日志', module: '系统管理')]
    public function export(): Response
    {
        $columns = [
            'id'           => 'ID',
            'admin_name'   => '操作人',
            'app'          => '应用',
            'module'       => '模块',
            'title'        => '操作名称',
            'url'          => '请求地址',
            'method'       => '请求方式',
            'ip'           => '操作IP',
            'params_text'  => '请求参数',
            'code'         => '业务码',
            'msg'          => '提示信息',
            'duration_text' => '耗时',
            'create_text'  => '操作时间',
        ];
        [$list] = $this->logQuery(true);
        $rows = [];
        foreach ($list as $row) {
            $params          = is_array($row['params'] ?? null) ? (array) $row['params'] : [];
            $rows[]          = [
                'id'            => $row['id'] ?? '',
                'admin_name'    => $row['admin_name'] ?? '',
                'app'           => $row['app'] ?? '',
                'module'        => $row['module'] ?? '',
                'title'         => $row['title'] ?? '',
                'url'           => $row['url'] ?? '',
                'method'        => $row['method'] ?? '',
                'ip'            => $row['ip'] ?? '',
                'params_text'   => (string) json_encode(Excel::mask($params), JSON_UNESCAPED_UNICODE),
                'code'          => $row['code'] ?? '',
                'msg'           => $row['msg'] ?? '',
                'duration_text' => (int) ($row['duration'] ?? 0) . ' ms',
                'create_text'   => fa_time(($row['create_time'] ?? 0)),
            ];
        }

        return Excel::export($rows, $columns, 'operation_log_' . date('YmdHis'));
    }

    /**
     * 清理操作日志（按天数，0 表示全部）
     * @return Response
     */
    #[AuthNode(title: '清理日志', module: '系统管理')]
    public function clear(): Response
    {
        $days = (int) $this->request->param('days', 0);
        if ($days < 0) {
            $days = 0;
        }
        $count = LogService::clear($days > 0 ? $days : null);

        return $this->success(['count' => $count], '已清理 ' . $count . ' 条日志');
    }

    /**
     * API 请求日志
     * @return Response
     */
    #[AuthNode(title: '接口日志', module: '系统管理', menu: true)]
    public function api(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('log/api', [
                'page_title' => '接口日志',
            ]);
        }
        [$page, $limit] = $this->pageParam();
        $query = ApiLog::where('1=1');
        $clientId = trim((string) $this->request->param('client_id', ''));
        if ($clientId !== '') {
            $query->where('client_id', '=', $clientId);
        }
        $api = trim((string) $this->request->param('api', ''));
        if ($api !== '') {
            $query->where('api', 'like', '%' . $api . '%');
        }
        $isEncrypt = $this->request->param('is_encrypt', '');
        if ($isEncrypt !== '' && $isEncrypt !== null) {
            $query->where('is_encrypt', '=', (int) $isEncrypt);
        }
        $code = trim((string) $this->request->param('code', ''));
        if ($code !== '') {
            $query->where('code', '=', (int) $code);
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
        foreach ($list as &$row) {
            $row['params']       = (array) $row['params'];
            $row['encrypt_text'] = (int) $row['is_encrypt'] === 1 ? '加密' : '明文';
            $row['create_text']  = fa_time($row['create_time']);
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 清理接口日志
     * @return Response
     */
    #[AuthNode(title: '清理接口日志', module: '系统管理')]
    public function apiClear(): Response
    {
        $days  = (int) $this->request->param('days', 0);
        $query = ApiLog::where('1=1');
        if ($days > 0) {
            $query->where('create_time', '<', time() - $days * 86400);
        }
        $count = $query->delete(true);

        return $this->success(['count' => $count], '已清理 ' . $count . ' 条接口日志');
    }

    /**
     * 操作日志查询构造
     * @param bool $all 为 true 时不分页（导出场景，最多 50000 行由 Excel 控制）
     * @return array{0:array,1:int}
     */
    protected function logQuery(bool $all = false): array
    {
        [$page, $limit] = $this->pageParam();
        $query = LogModel::where('1=1');

        $adminName = trim((string) $this->request->param('admin_name', ''));
        if ($adminName !== '') {
            $query->where('admin_name', 'like', '%' . $adminName . '%');
        }
        $app = trim((string) $this->request->param('app', ''));
        if ($app !== '') {
            $query->where('app', '=', $app);
        }
        $module = trim((string) $this->request->param('module', ''));
        if ($module !== '') {
            $query->where('module', '=', $module);
        }
        $keyword = trim((string) $this->request->param('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('title', 'like', '%' . $keyword . '%')
                    ->whereOr('url', 'like', '%' . $keyword . '%')
                    ->whereOr('ip', 'like', '%' . $keyword . '%');
            });
        }
        $code = $this->request->param('code', '');
        if ($code !== '' && $code !== null) {
            $query->where('code', '=', (int) $code);
        }
        [$start, $end] = $this->timeRange();
        if ($start > 0) {
            $query->where('create_time', '>=', $start);
        }
        if ($end > 0) {
            $query->where('create_time', '<=', $end);
        }

        $count = $query->count();
        $list  = $all
            ? $query->order('id desc')->limit(Excel::MAX_EXPORT)->select()->toArray()
            : $query->order('id desc')->page($page, $limit)->select()->toArray();
        foreach ($list as &$row) {
            $row['params']      = (array) $row['params'];
            $row['create_text'] = fa_time($row['create_time']);
            $row['result_text'] = (int) $row['code'] === 0 ? '成功' : '失败';
        }
        unset($row);

        return [$list, $count];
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
