<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 省市区管理控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\model\Region as RegionModel;
use app\common\service\RegionService;
use think\App;
use think\db\BaseQuery;
use think\Response;

/**
 * 区域数据（省市区）
 * 数据来源：安装种子（省级）+ CSV 导入（市/区县）
 */
class Region extends BaseAdminController
{
    /** @var RegionModel */
    protected RegionModel $model;

    /** 列表可搜索参数 */
    protected const FILTER_FIELDS = ['keyword', 'level'];

    /** 表单可提交字段 */
    protected const FORM_FIELDS = ['pid', 'name', 'code', 'sort', 'status'];

    /**
     * 构造函数
     * @param App $app
     */
    public function __construct(App $app)
    {
        parent::__construct($app);
        $this->model = new RegionModel();
    }

    /**
     * 区域列表（树形表格，一次返回全部）
     * @return Response
     */
    #[AuthNode(title: '区域数据', module: '系统管理', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('region/index', ['page_title' => '区域数据']);
        }
        $params = $this->only(self::FILTER_FIELDS);
        $list   = $this->withAncestors($this->buildQuery($params)->select()->toArray());

        $names = RegionModel::column('name', 'id');
        foreach ($list as &$row) {
            $row['pid_name']   = (int) $row['pid'] > 0 ? (string) ($names[$row['pid']] ?? '') : '顶级';
            $row['level_text'] = RegionService::LEVELS[(int) $row['level']] ?? '';
            $row['create_text'] = fa_time(($row['create_time'] ?? 0));
        }
        unset($row);

        return $this->table($list, count($list));
    }

    /**
     * 筛选结果补齐祖先节点并按树序排序，保证树形表格父子关系完整
     * 关键词/层级筛选命中子级时，一并返回其省、市父级
     * @param array $rows
     * @return array
     */
    protected function withAncestors(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $selected = [];
        foreach ($rows as $row) {
            $selected[(int) $row['id']] = $row;
        }

        // 一次取全表 pid 映射，逐级向上补齐缺失的父级（区县 → 市 → 省）
        $parentMap = RegionModel::column('pid', 'id');
        $cursor    = array_keys($selected);
        while ($cursor !== []) {
            $missing = [];
            foreach ($cursor as $id) {
                $pid = (int) ($parentMap[$id] ?? 0);
                if ($pid > 0 && !isset($selected[$pid]) && !isset($missing[$pid])) {
                    $missing[$pid] = $pid;
                }
            }
            if ($missing === []) {
                break;
            }
            foreach (RegionModel::whereIn('id', array_values($missing))->select()->toArray() as $row) {
                $selected[(int) $row['id']] = $row;
            }
            $cursor = array_values($missing);
        }

        $list = array_values($selected);
        usort($list, static function (array $a, array $b): int {
            return [(int) $a['level'], (int) $a['sort'], (int) $a['id']]
                <=> [(int) $b['level'], (int) $b['sort'], (int) $b['id']];
        });

        return $list;
    }

    /**
     * 三级联动接口（前端 FA.region 组件）
     * @return Response
     */
    #[AuthNode(title: '区域子级', module: '系统管理')]
    public function children(): Response
    {
        $pid = (int) $this->request->param('pid', 0);
        return $this->success(RegionService::children($pid));
    }

    /**
     * 新增区域
     * @return Response
     */
    #[AuthNode(title: '新增区域', module: '系统管理')]
    public function add(): Response
    {
        if (!$this->request->isPost()) {
            return $this->page('region/form', [
                'page_title' => '新增区域',
                'row'        => ['id' => 0, 'pid' => (int) $this->request->param('pid', 0), 'name' => '', 'code' => '', 'sort' => 0, 'status' => 1],
                'parents'    => RegionService::parentOptions(),
                'form_url'   => '/admin/region/add',
            ]);
        }

        $id = RegionService::save($this->only(self::FORM_FIELDS), 0);

        return $this->success(['id' => $id], '新增成功');
    }

    /**
     * 编辑区域
     * @return Response
     */
    #[AuthNode(title: '编辑区域', module: '系统管理')]
    public function edit(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = RegionModel::find($id);
        if ($row === null) {
            return $this->error('区域不存在');
        }
        if (!$this->request->isPost()) {
            return $this->page('region/form', [
                'page_title' => '编辑区域',
                'row'        => $row->toArray(),
                'parents'    => RegionService::parentOptions($id),
                'form_url'   => '/admin/region/edit',
            ]);
        }

        RegionService::save($this->only(self::FORM_FIELDS), $id);

        return $this->success(['id' => $id], '保存成功');
    }

    /**
     * 删除区域
     * @return Response
     */
    #[AuthNode(title: '删除区域', module: '系统管理')]
    public function delete(): Response
    {
        $id = (int) $this->request->param('id', 0);
        if ($id <= 0) {
            return $this->error('请选择要删除的区域');
        }
        RegionService::remove($id);

        return $this->success(['id' => $id], '已删除');
    }

    /**
     * 导入区域（GET 渲染上传页，POST 处理 CSV）
     * @return Response
     */
    #[AuthNode(title: '导入区域', module: '系统管理')]
    public function import(): Response
    {
        if (!$this->request->isPost()) {
            return $this->page('region/import', ['page_title' => '导入区域']);
        }

        $file = $this->request->file('file');
        if ($file === null) {
            return $this->error('请选择要导入的 CSV 文件');
        }
        $ext = strtolower((string) $file->getOriginalExtension());
        if (!in_array($ext, ['csv', 'txt'], true)) {
            return $this->error('仅支持 CSV 文件（扩展名 .csv）');
        }
        $truncate = (int) $this->request->param('truncate', 0) === 1;
        $result   = RegionService::import($file->getPathname(), $truncate);

        $msg = '导入完成：新增 ' . $result['created'] . ' 条，更新 ' . $result['updated'] . ' 条';
        if ($result['skipped'] > 0) {
            $msg .= '，跳过 ' . $result['skipped'] . ' 条';
        }

        return $this->success($result, $msg);
    }

    /**
     * 列表查询构造
     * @param array $params
     * @return BaseQuery
     */
    protected function buildQuery(array $params): BaseQuery
    {
        $query = $this->model->db();
        $keyword = trim((string) ($params['keyword'] ?? ''));
        if ($keyword !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $keyword) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)->whereOr('code', 'like', $like);
            });
        }
        if (isset($params['level']) && $params['level'] !== '') {
            $query->where('level', '=', (int) $params['level']);
        }
        return $query;
    }
}