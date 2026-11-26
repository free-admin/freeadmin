<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 角色管理控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\admin\validate\RoleValidate;
use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\library\Tree;
use app\common\model\AdminRole;
use app\common\model\Role as RoleModel;
use app\common\service\DataScopeService;
use app\common\service\DeptService;
use app\common\service\NodeService;
use app\common\service\RoleService;
use think\App;
use think\db\BaseQuery;
use think\Response;

/**
 * 角色管理（含权限节点分配）
 */
class Role extends BaseAdminController
{
    /** @var RoleModel */
    protected RoleModel $model;

    /** 列表可搜索参数 */
    protected const FILTER_FIELDS = ['name', 'status'];

    /** 表单可提交字段 */
    protected const FORM_FIELDS = ['pid', 'name', 'remark', 'sort', 'status', 'data_scope', 'dept_ids'];

    /**
     * 构造函数
     * @param App $app
     */
    public function __construct(App $app)
    {
        parent::__construct($app);
        $this->model = new RoleModel();
    }

    /**
     * 角色列表
     * @return Response
     */
    #[AuthNode(title: '角色列表', module: '权限管理', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('role/index', ['page_title' => '角色管理']);
        }
        [$page, $limit] = $this->pageParam();
        $params = $this->only(self::FILTER_FIELDS);
        $count  = $this->buildQuery($params)->count();
        $list   = $this->buildQuery($params)->order('sort desc,id asc')->page($page, $limit)->select()->toArray();

        $names = RoleModel::column('name', 'id');
        foreach ($list as &$row) {
            $row['pid_name']    = (int) $row['pid'] > 0 ? (string) ($names[$row['pid']] ?? '') : '';
            $row['node_count']  = count(RoleService::roleNodeIds((int) $row['id']));
            $row['admin_count'] = AdminRole::where('role_id', '=', (int) $row['id'])->count();
            $row['data_scope_text'] = DataScopeService::label((int) ($row['data_scope'] ?? 0));
            $row['create_text'] = fa_time($row['create_time']);
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 新增角色
     * @return Response
     */
    #[AuthNode(title: '新增角色', module: '权限管理')]
    public function add(): Response
    {
        if (!$this->request->isPost()) {
            return $this->page('role/add', [
                'page_title' => '新增角色',
                'parents'    => Tree::tree2select(RoleService::tree(), 'name'),
                'depts'      => Tree::tree2select(DeptService::tree(), 'name'),
            ]);
        }
        $data = $this->formData();
        $this->validate(RoleValidate::class, $data, 'add');

        $model = new RoleModel();
        $model->save($data);
        DataScopeService::clearCache();

        return $this->success(['id' => (int) $model->id], '新增成功');
    }

    /**
     * 编辑角色
     * @return Response
     */
    #[AuthNode(title: '编辑角色', module: '权限管理')]
    public function edit(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = RoleModel::find($id);
        if ($row === null) {
            return $this->error('角色不存在');
        }
        if (!$this->request->isPost()) {
            return $this->page('role/edit', [
                'page_title'   => '编辑角色',
                'row'          => $row->toArray(),
                'parents'      => Tree::tree2select(RoleService::tree($id), 'name'),
                'depts'        => Tree::tree2select(DeptService::tree(), 'name'),
                'dept_ids_json' => $this->jsonForView(array_map('intval', array_filter(explode(',', (string) $row['dept_ids'])))),
            ]);
        }

        $data = $this->formData();
        $this->validate(RoleValidate::class, array_merge($data, ['id' => $id]), 'edit');
        if ((int) ($data['pid'] ?? 0) === $id) {
            return $this->error('上级角色不能选择自己');
        }

        $row->save($data);
        NodeService::clearCache();
        DataScopeService::clearCache();

        return $this->success(['id' => $id], '保存成功');
    }

    /**
     * 删除角色（存在下级或已分配管理员时由服务层拒绝）
     * @return Response
     */
    #[AuthNode(title: '删除角色', module: '权限管理')]
    public function delete(): Response
    {
        $ids = $this->parseIds();
        if ($ids === []) {
            return $this->error('请选择要删除的角色');
        }
        $count = 0;
        foreach ($ids as $id) {
            RoleService::removeRole((int) $id);
            $count++;
        }
        DataScopeService::clearCache();

        return $this->success(['count' => $count], '已删除 ' . $count . ' 个角色');
    }

    /**
     * 修改状态
     * @return Response
     */
    #[AuthNode(title: '修改角色状态', module: '权限管理')]
    public function status(): Response
    {
        $ids    = $this->parseIds();
        $status = (int) $this->request->param('status', 0) === 1 ? 1 : 0;
        if ($ids === []) {
            return $this->error('请选择要操作的角色');
        }
        $updated = RoleModel::whereIn('id', $ids)->update(['status' => $status, 'update_time' => time()]);
        NodeService::clearCache();
        DataScopeService::clearCache();

        return $this->success(['count' => $updated], $status === 1 ? '已启用' : '已禁用');
    }

    /**
     * 权限分配页 / 提交
     * @return Response
     */
    #[AuthNode(title: '权限分配', module: '权限管理')]
    public function auth(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = RoleModel::find($id);
        if ($row === null) {
            return $this->error('角色不存在');
        }

        if (!$this->request->isPost()) {
            $app     = trim((string) $this->request->param('app', ''));
            $nodes   = NodeService::nodeTree($app);
            $checked = RoleService::roleNodeIds($id);

            return $this->page('role/auth', [
                'page_title'  => '权限分配 - ' . $row['name'],
                'row'         => $row->toArray(),
                'app'         => $app,
                'nodes'       => $nodes,
                'checked'     => $checked,
                'apps'        => NodeService::scanApps(),
                'nodes_json'  => $this->jsonForView($nodes),
                'checked_json' => $this->jsonForView($checked),
            ]);
        }

        $nodeIds = $this->request->param('node_ids', []);
        if (is_string($nodeIds)) {
            $nodeIds = array_filter(explode(',', $nodeIds));
        }
        $count = RoleService::saveAuth($id, array_map('intval', (array) $nodeIds));

        return $this->success(['count' => $count], '权限已保存');
    }

    /**
     * 角色树（下拉数据）
     * @return Response
     */
    #[AuthNode(title: '角色树', module: '权限管理')]
    public function tree(): Response
    {
        return $this->success(Tree::toLayuiTree(RoleService::tree(), 'name'));
    }

    /**
     * 表单数据归一化（部门多选数组转逗号串，数据范围限定 0-4）
     * @return array
     */
    protected function formData(): array
    {
        $data  = $this->only(self::FORM_FIELDS);
        $scope = (int) ($data['data_scope'] ?? 0);
        $data['data_scope'] = in_array($scope, [0, 1, 2, 3, 4], true) ? $scope : 0;

        $ids = $data['dept_ids'] ?? [];
        if (is_string($ids)) {
            $ids = explode(',', $ids);
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
        $data['dept_ids'] = $ids === [] ? '' : implode(',', array_slice($ids, 0, 200));
        return $data;
    }

    /**
     * 列表查询构造
     * @param array $params
     * @return BaseQuery
     */
    protected function buildQuery(array $params): BaseQuery
    {
        $query = $this->model->db();
        if (!empty($params['name'])) {
            $query->where('name', 'like', '%' . $params['name'] . '%');
        }
        if (isset($params['status']) && $params['status'] !== '') {
            $query->where('status', '=', (int) $params['status']);
        }
        return $query;
    }
}
