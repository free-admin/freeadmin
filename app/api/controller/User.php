<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin API 管理员接口
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\api\controller;

use app\api\validate\UserValidate;
use app\common\attribute\ApiDoc;
use app\common\attribute\AuthNode;
use app\common\base\BaseApiController;
use app\common\exception\ApiException;
use app\common\model\Admin;
use app\common\model\Role;
use app\common\service\AdminService;
use app\common\service\LayoutService;
use app\common\service\NodeService;
use app\common\service\RoleService;
use think\Response;

/**
 * 管理员接口
 * 路由前缀：/api/v1/user/{action}
 * 两个接口都需要 Token，且 list 会走后台 RBAC 节点校验（api/user/list）
 */
class User extends BaseApiController
{
    /**
     * 当前令牌绑定的管理员信息
     * @return Response
     */
    #[AuthNode(title: '当前管理员信息', module: '管理员')]
    #[ApiDoc(
        title: '当前管理员信息',
        group: '管理员',
        param: '无（使用请求头 Authorization: Bearer {token}）',
        return: '{"id":1,"username":"admin","nickname":"超级管理员","avatar":"","is_super":1,"roles":[{"id":1,"name":"超级管理员","code":"super"}],"nodes":["api/user/list"],"pref":{"layout":"side"}}'
    )]
    public function info(): Response
    {
        $adminId = $this->needAdminId();
        $admin   = $this->findAdmin($adminId);

        return $this->apiSuccess([
            'id'              => (int) $admin['id'],
            'username'        => (string) $admin['username'],
            'nickname'        => (string) $admin['nickname'],
            'avatar'          => (string) $admin['avatar'],
            'mobile'          => (string) $admin['mobile'],
            'email'           => (string) $admin['email'],
            'is_super'        => (int) $admin['is_super'],
            'status'          => (int) $admin['status'],
            'last_login_time' => (string) $admin['last_login_time_text'],
            'last_login_ip'   => (string) $admin['last_login_ip'],
            'roles'           => $this->rolePairs($adminId),
            // 与后台一致：超管输出 ["*"]，客户端据此放开全部按钮
            'nodes'           => (int) $admin['is_super'] === 1
                ? ['*']
                : array_column(NodeService::adminNodeList($adminId), 'sign'),
            'pref'            => (new LayoutService($this->app))->of($adminId),
        ]);
    }

    /**
     * 管理员列表（分页）
     * @return Response
     */
    #[AuthNode(title: '管理员列表', module: '管理员')]
    #[ApiDoc(
        title: '管理员列表',
        group: '管理员',
        param: 'keyword:string:否:账号或昵称关键字|status:int:否:状态 0禁用 1启用|page:int:否:页码，默认1|limit:int:否:每页条数，默认20，最大100',
        return: '{"list":[{"id":1,"username":"admin","nickname":"超级管理员","status":1,"roles":"超级管理员"}],"count":1,"page":1,"limit":20}'
    )]
    public function list(): Response
    {
        $this->needNode('api/user/list');

        $data = $this->only(['keyword', 'status', 'page', 'limit']);
        $this->validate(UserValidate::class, $data, 'list');

        [$page, $limit] = $this->pageParam();
        $keyword = (string) ($data['keyword'] ?? '');
        $status  = (isset($data['status']) && $data['status'] !== '') ? (int) $data['status'] : null;

        $count = $this->buildQuery($keyword, $status)->count();
        $rows  = $this->buildQuery($keyword, $status)
            ->field('id,username,nickname,avatar,mobile,email,is_super,status,last_login_time,create_time')
            ->order('id asc')
            ->page($page, $limit)
            ->select();

        $list = [];
        foreach ($rows as $row) {
            $list[] = [
                'id'              => (int) $row['id'],
                'username'        => (string) $row['username'],
                'nickname'        => (string) $row['nickname'],
                'avatar'          => (string) $row['avatar'],
                'mobile'          => (string) $row['mobile'],
                'email'           => (string) $row['email'],
                'is_super'        => (int) $row['is_super'],
                'status'          => (int) $row['status'],
                'roles'           => AdminService::roleNames((int) $row['id']),
                'last_login_time' => fa_time($row['last_login_time']),
                'create_time'     => fa_time($row['create_time']),
            ];
        }

        return $this->apiTable($list, (int) $count);
    }

    /**
     * 列表查询构造（count 与取数据各用一份，避免 Query 执行后条件被重置）
     * @param string   $keyword
     * @param int|null $status
     * @return \think\db\BaseQuery
     */
    protected function buildQuery(string $keyword, ?int $status): \think\db\BaseQuery
    {
        // db() 会自动附加软删除过滤（BaseModel + SoftDelete）
        $query = (new Admin())->db();
        if ($keyword !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $keyword) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('username', 'like', $like)->whereOr('nickname', 'like', $like);
            });
        }
        if ($status !== null) {
            $query->where('status', '=', $status);
        }
        return $query;
    }

    /**
     * 取管理员（不存在或已禁用时抛 401）
     * @param int $adminId
     * @return Admin
     */
    protected function findAdmin(int $adminId): Admin
    {
        $admin = Admin::find($adminId);
        if ($admin === null || (int) $admin['status'] !== 1) {
            throw new ApiException(401, '令牌关联的管理员不可用');
        }
        return $admin;
    }

    /**
     * 管理员角色键值对
     * @param int $adminId
     * @return array<int,array{id:int,name:string,code:string}>
     */
    protected function rolePairs(int $adminId): array
    {
        $ids = RoleService::adminRoleIds($adminId);
        if ($ids === []) {
            return [];
        }
        $list = [];
        foreach (Role::whereIn('id', $ids)->field('id,name,code')->select() as $row) {
            $list[] = [
                'id'   => (int) $row['id'],
                'name' => (string) $row['name'],
                'code' => (string) $row['code'],
            ];
        }
        return $list;
    }
}
