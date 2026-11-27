<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 部门管理控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\model\Dept as DeptModel;
use app\common\service\DataScopeService;
use app\common\service\DeptService;
use think\App;
use think\Response;

/**
 * 部门管理（树形表格）
 * 部门同时作为角色数据权限与管理员归属的维度
 */
class Dept extends BaseAdminController
{
    /**
     * 构造函数
     * @param App $app
     */
    public function __construct(App $app)
    {
        parent::__construct($app);
    }

    /**
     * 部门列表（树形，一次返回全部）
     * @return Response
     */
    #[AuthNode(title: '部门管理', module: '权限管理', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('dept/index', ['page_title' => '部门管理']);
        }
        $keyword = trim((string) $this->request->param('keyword', ''));
        $status  = $this->request->param('status', '');

        $rows = DeptModel::order('sort desc,id asc')->select()->toArray();
        if ($keyword !== '' || ($status !== '' && $status !== null)) {
            $rows = array_values(array_filter($rows, function (array $row) use ($keyword, $status) {
                if ($keyword !== '' && mb_stripos((string) $row['name'], $keyword) === false
                    && mb_stripos((string) $row['code'], $keyword) === false
                    && mb_stripos((string) $row['leader'], $keyword) === false) {
                    return false;
                }
                if ($status !== '' && $status !== null && (int) $row['status'] !== (int) $status) {
                    return false;
                }
                return true;
            }));
            // 过滤后补齐父节点，保证树能挂住
            $rows = $this->withAncestors($rows);
        }

        $tree  = \app\common\library\Tree::list2tree($rows);
        $names = DeptService::names();
        $this->fillTree($tree, $names, 0);

        return $this->table($tree, count($rows));
    }

    /**
     * 新增部门
     * @return Response
     */
    #[AuthNode(title: '新增部门', module: '权限管理')]
    public function add(): Response
    {
        if (!$this->request->isPost()) {
            return $this->page('dept/form', [
                'page_title' => '新增部门',
                'row'        => ['id' => 0, 'pid' => (int) $this->request->param('pid', 0), 'name' => '', 'code' => '', 'leader' => '', 'phone' => '', 'sort' => 0, 'status' => 1, 'remark' => ''],
                'parents'    => DeptService::parentOptions(),
                'form_url'   => '/admin/dept/add',
            ]);
        }

        $id = DeptService::save($this->only(['pid', 'name', 'code', 'leader', 'phone', 'sort', 'status', 'remark']), 0);

        return $this->success(['id' => $id], '新增成功');
    }

    /**
     * 编辑部门
     * @return Response
     */
    #[AuthNode(title: '编辑部门', module: '权限管理')]
    public function edit(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = DeptModel::find($id);
        if ($row === null) {
            return $this->error('部门不存在');
        }
        if (!$this->request->isPost()) {
            return $this->page('dept/form', [
                'page_title' => '编辑部门',
                'row'        => $row->toArray(),
                'parents'    => DeptService::parentOptions($id),
                'form_url'   => '/admin/dept/edit',
            ]);
        }

        DeptService::save($this->only(['pid', 'name', 'code', 'leader', 'phone', 'sort', 'status', 'remark']), $id);

        return $this->success(['id' => $id], '保存成功');
    }

    /**
     * 删除部门
     * @return Response
     */
    #[AuthNode(title: '删除部门', module: '权限管理')]
    public function delete(): Response
    {
        $id = (int) $this->request->param('id', 0);
        if ($id <= 0) {
            return $this->error('请选择要删除的部门');
        }
        DeptService::remove($id, (string) ($this->admin['nickname'] ?? ''));

        return $this->success(['id' => $id], '已删除');
    }

    /**
     * 修改状态
     * @return Response
     */
    #[AuthNode(title: '修改部门状态', module: '权限管理')]
    public function status(): Response
    {
        $ids    = $this->parseIds();
        $status = (int) $this->request->param('status', 0) === 1 ? 1 : 0;
        if ($ids === []) {
            return $this->error('请选择要操作的部门');
        }
        $count = DeptModel::whereIn('id', $ids)->update(['status' => $status, 'update_time' => time()]);
        DataScopeService::clearCache();

        return $this->success(['count' => $count], $status === 1 ? '已启用' : '已禁用');
    }

    /**
     * 部门树接口（管理员/角色表单用）
     * @return Response
     */
    #[AuthNode(title: '部门树', module: '权限管理')]
    public function tree(): Response
    {
        return $this->success([
            'tree'    => DataScopeService::deptTree(),
            'options' => DeptService::parentOptions(),
        ]);
    }

    /**
     * 补全父节点（关键字过滤后）
     * @param array $rows
     * @return array
     */
    protected function withAncestors(array $rows): array
    {
        $all = DeptModel::select()->toArray();
        $map = [];
        foreach ($all as $row) {
            $map[(int) $row['id']] = $row;
        }
        $keep = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            while ($id > 0 && isset($map[$id]) && !isset($keep[$id])) {
                $keep[$id] = $map[$id];
                $id        = (int) $map[$id]['pid'];
            }
        }
        return array_values($keep);
    }

    /**
     * 递归补全展示字段
     * @param array $nodes
     * @param array $names
     * @param int   $level
     * @return void
     */
    protected function fillTree(array &$nodes, array $names, int $level): void
    {
        foreach ($nodes as &$node) {
            $node['pid_name'] = (int) $node['pid'] > 0 ? (string) ($names[$node['pid']] ?? '') : '顶级部门';
            $node['level']    = $level;
            $node['create_text'] = fa_time(($node['create_time'] ?? 0));
            if (!empty($node['children'])) {
                $this->fillTree($node['children'], $names, $level + 1);
            }
        }
    }
}