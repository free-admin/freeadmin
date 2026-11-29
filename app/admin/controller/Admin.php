<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 管理员管理控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\admin\validate\AdminValidate;
use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\model\Admin as AdminModel;
use app\common\model\LoginLog;
use app\common\model\Role as RoleModel;
use app\common\service\AdminService;
use app\common\service\DataScopeService;
use app\common\service\DeptService;
use app\common\service\NodeService;
use app\common\service\RoleService;
use think\App;
use think\db\BaseQuery;
use think\Response;

/**
 * 管理员管理
 * 模型类与控制器同名，统一以 AdminModel 别名导入，避免类名冲突
 */
class Admin extends BaseAdminController
{
    /** @var AdminModel */
    protected AdminModel $model;

    /** 列表可搜索参数 */
    protected const FILTER_FIELDS = ['username', 'nickname', 'mobile', 'status', 'create_time_start', 'create_time_end'];

    /** 表单可提交字段 */
    protected const FORM_FIELDS = ['username', 'nickname', 'password', 'avatar', 'mobile', 'email', 'dept_id', 'status', 'ip_whitelist', 'remark', 'role_ids'];

    /** 可排序字段 */
    protected const SORT_FIELDS = ['id', 'username', 'status', 'last_login_time', 'create_time'];

    /**
     * 构造函数
     * @param App $app
     */
    public function __construct(App $app)
    {
        parent::__construct($app);
        $this->model = new AdminModel();
    }

    /**
     * 管理员列表
     * @return Response
     */
    #[AuthNode(title: '管理员列表', module: '权限管理', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('admin/index', ['page_title' => '管理员管理']);
        }
        [$page, $limit] = $this->pageParam();
        $params = $this->only(self::FILTER_FIELDS);
        $count  = $this->buildQuery($params)->count();
        $list   = $this->buildQuery($params)->order($this->sortParam())->page($page, $limit)->select()->toArray();

        foreach ($list as &$row) {
            $row['role_names']    = AdminService::roleNames((int) $row['id']);
            $row['dept_name']     = (int) ($row['dept_id'] ?? 0) > 0 ? (string) (DeptService::names()[$row['dept_id']] ?? '') : '';
            $row['is_super_text'] = (int) $row['is_super'] === 1 ? '超级管理员' : '普通管理员';
            $row['lock_text']     = (int) $row['lock_until'] > time()
                ? '锁定中（剩余 ' . (int) ceil(((int) $row['lock_until'] - time()) / 60) . ' 分钟）'
                : '';
            $row['last_login_text'] = fa_time($row['last_login_time']);
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 新增管理员
     * @return Response
     */
    #[AuthNode(title: '新增管理员', module: '权限管理')]
    public function add(): Response
    {
        if (!$this->request->isPost()) {
            return $this->page('admin/add', [
                'page_title' => '新增管理员',
                'roles'      => $this->roleOptions(),
                'depts'      => $this->deptOptions(),
            ]);
        }
        $data    = $this->only(self::FORM_FIELDS);
        $roleIds = array_map('intval', (array) ($data['role_ids'] ?? []));
        unset($data['role_ids']);
        $this->validate(AdminValidate::class, $data, 'add');

        $id = $this->transaction(function () use ($data, $roleIds) {
            $model = new AdminModel();
            $model->save($data);
            AdminService::saveRoles((int) $model->id, $roleIds);
            return (int) $model->id;
        });

        return $this->success(['id' => $id], '新增成功');
    }

    /**
     * 编辑管理员
     * @return Response
     */
    #[AuthNode(title: '编辑管理员', module: '权限管理')]
    public function edit(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = AdminModel::find($id);
        if ($row === null) {
            return $this->error('管理员不存在');
        }
        if (!$this->request->isPost()) {
            $data = $this->detailRow($row);
            return $this->page('admin/edit', [
                'page_title'    => '编辑管理员',
                'row'           => $data,
                'roles'         => $this->roleOptions(),
                'depts'         => $this->deptOptions(),
                'role_ids_json' => (string) json_encode(array_map('intval', (array) $data['role_ids'])),
            ]);
        }

        $data    = $this->only(self::FORM_FIELDS);
        $roleIds = array_map('intval', (array) ($data['role_ids'] ?? []));
        unset($data['role_ids']);
        // 留空表示不修改密码
        if (empty($data['password'])) {
            unset($data['password']);
        }
        // 超级管理员状态不允许改动
        if ((int) $row['is_super'] === 1) {
            unset($data['status']);
        }
        $this->validate(AdminValidate::class, array_merge($data, ['id' => $id]), 'edit');

        $this->transaction(function () use ($row, $data, $roleIds) {
            $row->save($data);
            AdminService::saveRoles((int) $row['id'], $roleIds);
        });

        return $this->success(['id' => $id], '保存成功');
    }

    /**
     * 删除管理员（软删除 + 回收站，连带清理角色与个性化配置）
     * @return Response
     */
    #[AuthNode(title: '删除管理员', module: '权限管理')]
    public function delete(): Response
    {
        $ids = $this->parseIds();
        if ($ids === []) {
            return $this->error('请选择要删除的管理员');
        }
        if (in_array($this->adminId(), $ids, true)) {
            return $this->error('不能删除当前登录账号');
        }

        $count = 0;
        foreach ($ids as $id) {
            AdminService::removeAdmin((int) $id, (string) ($this->admin['username'] ?? ''));
            $count++;
        }

        return $this->success(['count' => $count], '已删除 ' . $count . ' 个管理员');
    }

    /**
     * 修改状态（超管不可被禁用）
     * @return Response
     */
    #[AuthNode(title: '修改管理员状态', module: '权限管理')]
    public function status(): Response
    {
        $ids    = $this->parseIds();
        $status = (int) $this->request->param('status', 0) === 1 ? 1 : 0;
        if ($ids === []) {
            return $this->error('请选择要操作的管理员');
        }
        if ($status === 0 && in_array($this->adminId(), $ids, true)) {
            return $this->error('不能禁用当前登录账号');
        }

        $super = AdminModel::whereIn('id', $ids)->where('is_super', '=', 1)->column('id');
        $query = AdminModel::whereIn('id', $ids);
        if ($super !== []) {
            $query->whereNotIn('id', $super);
        }
        $updated = $query->update(['status' => $status, 'update_time' => time()]);
        if ($status === 0) {
            // 禁用时清空登录令牌，重新启用后旧会话不会自动恢复
            AdminModel::whereIn('id', $ids)->where('is_super', '<>', 1)->update(['login_token' => '']);
        }
        foreach ($ids as $id) {
            NodeService::clearCache((int) $id);
        }

        return $this->success(['count' => $updated], $status === 1 ? '已启用' : '已禁用');
    }

    /**
     * 重置密码
     * @return Response
     */
    #[AuthNode(title: '重置密码', module: '权限管理')]
    public function reset_pwd(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = AdminModel::find($id);
        if ($row === null) {
            return $this->error('管理员不存在');
        }
        if (!$this->request->isPost()) {
            return $this->page('admin/reset', [
                'page_title' => '重置密码',
                'row'        => ['id' => (int) $row['id'], 'username' => (string) $row['username'], 'nickname' => (string) $row['nickname']],
            ]);
        }

        $password = (string) $this->request->param('password', '');
        $this->validate(AdminValidate::class, ['password' => $password], 'password');
        $row->save(['password' => $password, 'login_fail' => 0, 'lock_until' => 0, 'login_token' => '']);

        return $this->success([], '密码已重置，该账号需重新登录');
    }

    /**
     * 解锁账号（清除登录失败锁定）
     * @return Response
     */
    #[AuthNode(title: '解锁账号', module: '权限管理')]
    public function unlock(): Response
    {
        $ids = $this->parseIds();
        if ($ids === []) {
            return $this->error('请选择要解锁的管理员');
        }
        foreach ($ids as $id) {
            AdminService::unlock((int) $id);
        }

        return $this->success([], '已解锁');
    }

    /**
     * 管理员登录日志
     * @return Response
     */
    #[AuthNode(title: '登录日志', module: '权限管理', menu: true)]
    public function log(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('admin/log', [
                'page_title' => '登录日志',
                'username'   => trim((string) $this->request->param('username', '')),
            ]);
        }
        [$page, $limit] = $this->pageParam();
        $username = trim((string) $this->request->param('username', ''));
        $status   = $this->request->param('status', '');
        $start    = trim((string) $this->request->param('create_time_start', ''));
        $end      = trim((string) $this->request->param('create_time_end', ''));

        $query = LoginLog::order('id desc');
        if ($username !== '') {
            $query->where('username', 'like', '%' . $username . '%');
        }
        if ($status !== '' && $status !== null) {
            $query->where('status', '=', (int) $status);
        }
        if ($start !== '') {
            $query->where('create_time', '>=', strtotime($start . ' 00:00:00') ?: 0);
        }
        if ($end !== '') {
            $query->where('create_time', '<=', strtotime($end . ' 23:59:59') ?: time());
        }
        $count = $query->count();
        $list  = $query->page($page, $limit)->select()->toArray();
        foreach ($list as &$row) {
            $row['status_text']  = (int) $row['status'] === 1 ? '成功' : '失败';
            $row['create_text']  = fa_time($row['create_time']);
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 列表查询构造（条件全部走参数绑定，禁止拼接 SQL）
     * @param array $params
     * @return BaseQuery
     */
    protected function buildQuery(array $params): BaseQuery
    {
        $query = $this->model->db();
        if (!empty($params['username'])) {
            $query->where('username', 'like', '%' . $params['username'] . '%');
        }
        if (!empty($params['nickname'])) {
            $query->where('nickname', 'like', '%' . $params['nickname'] . '%');
        }
        if (!empty($params['mobile'])) {
            $query->where('mobile', 'like', '%' . $params['mobile'] . '%');
        }
        if (isset($params['status']) && $params['status'] !== '') {
            $query->where('status', '=', (int) $params['status']);
        }
        $start = (string) ($params['create_time_start'] ?? '');
        $end   = (string) ($params['create_time_end'] ?? '');
        if ($start !== '') {
            $query->where('create_time', '>=', strtotime($start . ' 00:00:00') ?: 0);
        }
        if ($end !== '') {
            $query->where('create_time', '<=', strtotime($end . ' 23:59:59') ?: time());
        }

        // 数据权限：非超管只能看到自己部门（及下级）或本人
        DataScopeService::apply($query, $this->admin, 'dept_id', 'id');

        return $query;
    }

    /**
     * 部门下拉（含未分配）
     * @return array
     */
    protected function deptOptions(): array
    {
        $list = [['id' => 0, 'name' => '未分配部门', 'level' => 0]];
        foreach (DeptService::parentOptions() as $item) {
            if ((int) $item['id'] === 0) {
                continue;
            }
            $list[] = $item;
        }
        return $list;
    }

    /**
     * 强制下线（清空登录令牌，目标账号下次请求即失效）
     * @return Response
     */
    #[AuthNode(title: '强制下线', module: '权限管理')]
    public function kick(): Response
    {
        $ids = $this->parseIds();
        if ($ids === []) {
            return $this->error('请选择要下线的管理员');
        }
        $count = AdminModel::whereIn('id', $ids)->update(['login_token' => '', 'update_time' => time()]);

        return $this->success(['count' => $count], '已强制下线 ' . $count . ' 个账号');
    }

    /**
     * 排序参数（字段白名单）
     * @return string
     */
    protected function sortParam(): string
    {
        $field = trim((string) $this->request->param('field', ''));
        $dir   = strtolower((string) $this->request->param('order', '')) === 'asc' ? 'asc' : 'desc';
        if ($field !== '' && in_array($field, self::SORT_FIELDS, true)) {
            return $field . ' ' . $dir;
        }
        return 'id desc';
    }

    /**
     * 启用状态的角色下拉
     * 角色按应用归属，名称后附加应用标题区分同名角色
     * @return array
     */
    protected function roleOptions(): array
    {
        $roles = RoleModel::where('status', '=', 1)
            ->order('app asc, sort desc, id asc')
            ->field('id,name,app')
            ->select()
            ->toArray();
        $titles = [];
        foreach (\app\common\service\GeneratedAppService::all() as $app) {
            $titles[(string) $app['name']] = (string) $app['title'];
        }
        foreach ($roles as &$role) {
            $appName        = (string) $role['app'];
            $role['title']  = $role['name'] . '（' . ($titles[$appName] ?? $appName) . '）';
        }
        unset($role);
        return $roles;
    }

    /**
     * 编辑回显（附带已分配角色 ID）
     * @param AdminModel $row
     * @return array
     */
    protected function detailRow(AdminModel $row): array
    {
        $data = $row->hidden(['password', 'salt'])->toArray();
        $data['role_ids']  = RoleService::adminRoleIds((int) $data['id']);
        $data['last_login_text'] = (int) $data['last_login_time'] > 0 ? fa_time($data['last_login_time']) : '从未登录';
        return $data;
    }
}
