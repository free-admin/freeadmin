<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | 独立权限脚手架（建表 + 生成应用内管理员/部门/角色管理代码）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use think\facade\Db;

/**
 * 独立权限脚手架
 * 1) tables()：独立权限表 DDL（{prefix}{app}_admin/_dept/_role/_admin_role/_role_node/_menu）
 * 2) files() ：生成应用内权限管理页面（控制器/视图/JS），权限节点仍由总后台统一管理
 * 3) bindTable()：继承权限 + 主体绑定时所需的管理员主体映射表
 */
class AppAuthScaffold
{
    /**
     * 独立权限表结构（表名 => DDL），已存在时由调用方跳过
     * @param array  $profile AppProfile::get() 结果
     * @param string $title   应用标题
     * @return array<string,string>
     */
    public static function tables(array $profile, string $title): array
    {
        $auth  = (array) ($profile['auth'] ?? []);
        $quote = static fn(string $name): string => '`' . preg_replace('/[^A-Za-z0-9_]/', '', $name) . '`';
        $comment = static fn(string $suffix): string => " COMMENT='" . addslashes($title . $suffix) . "'";

        $admin = $quote((string) ($auth['admin_table'] ?? ''));
        $dept  = $quote((string) ($auth['dept_table'] ?? ''));
        $role  = $quote((string) ($auth['role_table'] ?? ''));
        $adminRole = $quote((string) ($auth['admin_role_table'] ?? ''));
        $roleNode  = $quote((string) ($auth['role_node_table'] ?? ''));
        $menu      = $quote((string) ($auth['menu_table'] ?? ''));

        $sql = [];
        $sql[(string) $auth['admin_table']] = 'CREATE TABLE IF NOT EXISTS ' . $admin . ' (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `subject_id` int unsigned NOT NULL DEFAULT 0 COMMENT \'主体ID，0=平台级\',
  `dept_id` int unsigned NOT NULL DEFAULT 0 COMMENT \'部门ID\',
  `username` varchar(50) NOT NULL COMMENT \'登录账号\',
  `password` varchar(255) NOT NULL COMMENT \'密码哈希（bcrypt）\',
  `nickname` varchar(50) NOT NULL DEFAULT \'\' COMMENT \'昵称\',
  `avatar` varchar(255) NOT NULL DEFAULT \'\' COMMENT \'头像\',
  `mobile` varchar(20) NOT NULL DEFAULT \'\' COMMENT \'手机号\',
  `email` varchar(100) NOT NULL DEFAULT \'\' COMMENT \'邮箱\',
  `is_super` tinyint unsigned NOT NULL DEFAULT 0 COMMENT \'1=应用超管\',
  `status` tinyint unsigned NOT NULL DEFAULT 1 COMMENT \'1=启用 0=禁用\',
  `login_fail` smallint unsigned NOT NULL DEFAULT 0 COMMENT \'连续登录失败次数\',
  `lock_until` int unsigned NOT NULL DEFAULT 0 COMMENT \'锁定截止时间\',
  `login_token` varchar(64) NOT NULL DEFAULT \'\' COMMENT \'登录令牌\',
  `last_login_time` int unsigned NOT NULL DEFAULT 0 COMMENT \'最后登录时间\',
  `last_login_ip` varchar(64) NOT NULL DEFAULT \'\' COMMENT \'最后登录IP\',
  `remark` varchar(255) NOT NULL DEFAULT \'\' COMMENT \'备注\',
  `create_time` int unsigned NOT NULL DEFAULT 0 COMMENT \'创建时间\',
  `update_time` int unsigned NOT NULL DEFAULT 0 COMMENT \'更新时间\',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_admin_username` (`username`),
  KEY `idx_admin_subject` (`subject_id`),
  KEY `idx_admin_dept` (`dept_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci' . $comment('管理员表') . ';';

        $sql[(string) $auth['dept_table']] = 'CREATE TABLE IF NOT EXISTS ' . $dept . ' (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `subject_id` int unsigned NOT NULL DEFAULT 0 COMMENT \'主体ID，0=平台级\',
  `pid` int unsigned NOT NULL DEFAULT 0 COMMENT \'上级部门ID，0=顶级\',
  `name` varchar(50) NOT NULL COMMENT \'部门名称\',
  `code` varchar(50) NOT NULL DEFAULT \'\' COMMENT \'部门编码\',
  `leader` varchar(50) NOT NULL DEFAULT \'\' COMMENT \'负责人\',
  `phone` varchar(20) NOT NULL DEFAULT \'\' COMMENT \'联系电话\',
  `sort` int unsigned NOT NULL DEFAULT 0 COMMENT \'排序，越大越靠前\',
  `status` tinyint unsigned NOT NULL DEFAULT 1 COMMENT \'1=启用 0=禁用\',
  `remark` varchar(255) NOT NULL DEFAULT \'\' COMMENT \'备注\',
  `create_time` int unsigned NOT NULL DEFAULT 0 COMMENT \'创建时间\',
  `update_time` int unsigned NOT NULL DEFAULT 0 COMMENT \'更新时间\',
  PRIMARY KEY (`id`),
  KEY `idx_dept_subject` (`subject_id`),
  KEY `idx_dept_pid` (`pid`),
  KEY `idx_dept_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci' . $comment('部门表') . ';';

        $sql[(string) $auth['role_table']] = 'CREATE TABLE IF NOT EXISTS ' . $role . ' (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `subject_id` int unsigned NOT NULL DEFAULT 0 COMMENT \'主体ID，0=平台级\',
  `pid` int unsigned NOT NULL DEFAULT 0 COMMENT \'上级角色\',
  `name` varchar(50) NOT NULL COMMENT \'角色名称\',
  `remark` varchar(255) NOT NULL DEFAULT \'\' COMMENT \'备注\',
  `sort` int unsigned NOT NULL DEFAULT 0 COMMENT \'排序\',
  `status` tinyint unsigned NOT NULL DEFAULT 1 COMMENT \'1=启用 0=禁用\',
  `create_time` int unsigned NOT NULL DEFAULT 0 COMMENT \'创建时间\',
  `update_time` int unsigned NOT NULL DEFAULT 0 COMMENT \'更新时间\',
  PRIMARY KEY (`id`),
  KEY `idx_role_subject` (`subject_id`),
  KEY `idx_role_pid` (`pid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci' . $comment('角色表') . ';';

        $sql[(string) $auth['admin_role_table']] = 'CREATE TABLE IF NOT EXISTS ' . $adminRole . ' (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `admin_id` int unsigned NOT NULL DEFAULT 0 COMMENT \'管理员ID\',
  `role_id` int unsigned NOT NULL DEFAULT 0 COMMENT \'角色ID\',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_admin_role` (`admin_id`, `role_id`),
  KEY `idx_admin_role_role` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci' . $comment('管理员角色关联表') . ';';

        $sql[(string) $auth['role_node_table']] = 'CREATE TABLE IF NOT EXISTS ' . $roleNode . ' (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `role_id` int unsigned NOT NULL DEFAULT 0 COMMENT \'角色ID\',
  `node_id` int unsigned NOT NULL DEFAULT 0 COMMENT \'权限节点ID（fa_auth_node）\',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_role_node` (`role_id`, `node_id`),
  KEY `idx_role_node_node` (`node_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci' . $comment('角色节点关联表') . ';';

        // 应用菜单表：独立权限体系保留应用菜单表（由总后台【菜单管理】选择应用后统一维护）
        if ((string) ($auth['menu_table'] ?? '') !== '') {
            $sql[(string) $auth['menu_table']] = 'CREATE TABLE IF NOT EXISTS ' . $menu . ' (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `app` varchar(50) NOT NULL DEFAULT \'\' COMMENT \'所属应用\',
  `pid` int unsigned NOT NULL DEFAULT 0 COMMENT \'上级菜单\',
  `type` tinyint unsigned NOT NULL DEFAULT 1 COMMENT \'类型：0=目录 1=页面菜单 2=按钮\',
  `title` varchar(50) NOT NULL DEFAULT \'\' COMMENT \'菜单名称\',
  `icon` varchar(50) NOT NULL DEFAULT \'\' COMMENT \'图标\',
  `url` varchar(255) NOT NULL DEFAULT \'\' COMMENT \'访问地址\',
  `node_sign` varchar(150) NOT NULL DEFAULT \'\' COMMENT \'绑定权限节点\',
  `target` tinyint unsigned NOT NULL DEFAULT 0 COMMENT \'打开方式：0=当前窗口 1=新窗口\',
  `sort` int unsigned NOT NULL DEFAULT 0 COMMENT \'排序\',
  `status` tinyint unsigned NOT NULL DEFAULT 1 COMMENT \'1=显示 0=隐藏\',
  `create_time` int unsigned NOT NULL DEFAULT 0 COMMENT \'创建时间\',
  `update_time` int unsigned NOT NULL DEFAULT 0 COMMENT \'更新时间\',
  PRIMARY KEY (`id`),
  KEY `idx_menu_pid` (`pid`),
  KEY `idx_menu_sign` (`node_sign`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci' . $comment('菜单表') . ';';
        }

        return $sql;
    }

    /**
     * 继承权限 + 主体绑定：管理员主体映射表
     * @param array  $profile
     * @param string $title
     * @return array<string,string>
     */
    public static function bindTable(array $profile, string $title): array
    {
        $table = (string) ($profile['auth']['admin_subject_table'] ?? '');
        if ($table === '') {
            return [];
        }
        $name  = '`' . preg_replace('/[^A-Za-z0-9_]/', '', $table) . '`';
        $sql   = 'CREATE TABLE IF NOT EXISTS ' . $name . ' (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `admin_id` int unsigned NOT NULL DEFAULT 0 COMMENT \'总后台管理员ID\',
  `subject_id` int unsigned NOT NULL DEFAULT 0 COMMENT \'主体ID\',
  `create_time` int unsigned NOT NULL DEFAULT 0 COMMENT \'创建时间\',
  `update_time` int unsigned NOT NULL DEFAULT 0 COMMENT \'更新时间\',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_admin_subject_admin` (`admin_id`),
  KEY `idx_admin_subject_subject` (`subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT=\'' . addslashes($title) . '管理员主体映射表\';';

        return [$table => $sql];
    }

    /**
     * 应用内权限管理文件（相对应用目录）
     * @param string $app
     * @param string $title
     * @param array  $profile
     * @return array<string,string>
     */
    public static function files(string $app, string $title, array $profile): array
    {
        $independent    = ($profile['auth']['mode'] ?? 'inherit') === 'independent';
        $subjectEnabled = !empty($profile['subject']['enabled']);
        $files = [];

        if ($independent) {
            $files['controller/Admin.php'] = self::adminController($app, $title, $profile);
            $files['controller/Dept.php']  = self::deptController($app, $title, $profile);
            $files['controller/Role.php']  = self::roleController($app, $title, $profile);
            $files['view/admin/index.html'] = AppAuthScaffoldView::adminIndex();
            $files['view/admin/form.html']  = AppAuthScaffoldView::adminForm();
            $files['view/dept/index.html']  = AppAuthScaffoldView::deptIndex();
            $files['view/dept/form.html']   = AppAuthScaffoldView::deptForm();
            $files['view/role/index.html']  = AppAuthScaffoldView::roleIndex();
            $files['view/role/form.html']   = AppAuthScaffoldView::roleForm();
            $files['view/role/auth.html']   = AppAuthScaffoldView::roleAuth();
            $files['public/static/js/' . $app . '/admin.js'] = AppAuthScaffoldJs::admin($app);
            $files['public/static/js/' . $app . '/dept.js']  = AppAuthScaffoldJs::dept($app);
            $files['public/static/js/' . $app . '/role.js']  = AppAuthScaffoldJs::role($app);
        } elseif ($subjectEnabled) {
            $files['controller/Bind.php'] = self::bindController($app, $title, $profile);
            $files['view/bind/index.html'] = AppAuthScaffoldView::bindIndex();
            $files['view/bind/form.html']  = AppAuthScaffoldView::bindForm();
            $files['public/static/js/' . $app . '/bind.js'] = AppAuthScaffoldJs::bind($app);
        }

        return $files;
    }

    /**
     * 应用导航菜单定义
     * 独立权限：应用内菜单（管理员/部门/角色，url 为应用内相对路径），写入应用自己的菜单表
     *          此表由总后台【菜单管理】统一维护，应用内不提供菜单管理页面
     * 继承+主体：主体绑定入口（url 带应用前缀），写入总后台菜单表
     * @param string $app
     * @param array  $profile
     * @return array<int,array{title:string,url:string,node_sign:string,icon:string}>
     */
    public static function menus(string $app, array $profile): array
    {
        $independent    = ($profile['auth']['mode'] ?? 'inherit') === 'independent';
        $subjectEnabled = !empty($profile['subject']['enabled']);
        $list = [];
        if ($independent) {
            $list[] = ['title' => '管理员管理', 'url' => 'admin/index', 'node_sign' => $app . '/admin/index', 'icon' => 'layui-icon-user'];
            $list[] = ['title' => '部门管理', 'url' => 'dept/index', 'node_sign' => $app . '/dept/index', 'icon' => 'layui-icon-group'];
            $list[] = ['title' => '角色管理', 'url' => 'role/index', 'node_sign' => $app . '/role/index', 'icon' => 'layui-icon-auz'];
        } elseif ($subjectEnabled) {
            $list[] = ['title' => '主体绑定', 'url' => $app . '/bind/index', 'node_sign' => $app . '/bind/index', 'icon' => 'layui-icon-link'];
        }
        return $list;
    }

    /**
     * 管理员管理控制器
     * @param string $app
     * @param string $title
     * @param array  $profile
     * @return string
     */
    protected static function adminController(string $app, string $title, array $profile): string
    {
        $php = <<<'PHP'
<?php
// +----------------------------------------------------------------------
// | __TITLE__ 管理员管理（由 php think freeadmin:app 生成）
// | 独立权限体系：数据表 __ADMIN_TABLE__，与总后台 fa_admin 完全隔离
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\__NAME__\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\library\Tree;
use app\common\service\AppAuthService;
use app\common\service\AppProfile;
use app\common\service\SubjectService;
use think\db\BaseQuery;
use think\facade\Db;
use think\Response;

/**
 * 应用管理员管理
 * 主体绑定：管理员挂主体 ID，普通管理员只能管理本主体数据
 */
class Admin extends BaseAdminController
{
    /** 列表筛选字段 */
    protected const FILTER_FIELDS = ['username', 'nickname', 'mobile', 'status', 'dept_id', 'subject_id', 'create_time_start', 'create_time_end'];

    /** 表单字段 */
    protected const FORM_FIELDS = ['username', 'nickname', 'password', 'avatar', 'mobile', 'email', 'dept_id', 'status', 'remark', 'role_ids', 'subject_id'];

    /** 可排序字段 */
    protected const SORT_FIELDS = ['id', 'username', 'status', 'last_login_time', 'create_time'];

    /** @var array 应用配置 */
    protected array $profile = [];

    /**
     * 初始化应用配置
     * @return void
     */
    protected function initialize(): void
    {
        $this->profile = AppProfile::get($this->appName);
    }

    /**
     * 管理员列表
     * @return Response
     */
    #[AuthNode(title: '__TITLE__管理员列表', module: '权限管理', app: '__NAME__', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('admin/index', [
                'page_title'      => '管理员管理',
                'subject_enabled' => $this->subjectEnabled() ? 1 : 0,
                'subject_title'   => $this->subjectTitle(),
                'is_super'        => $this->isSuper() ? 1 : 0,
                'subjects'        => $this->subjectEnabled() ? SubjectService::options($this->appName) : [],
            ]);
        }

        [$page, $limit] = $this->pageParam();
        $params = $this->only(self::FILTER_FIELDS);
        $count  = $this->buildQuery($params)->count();
        $list   = $this->buildQuery($params)->order($this->sortParam())->page($page, $limit)->select()->toArray();
        $depts  = $this->deptNames();

        foreach ($list as &$row) {
            unset($row['password']);
            $row['role_names']     = $this->roleNames((int) $row['id']);
            $row['dept_name']      = (int) $row['dept_id'] > 0 ? (string) ($depts[(int) $row['dept_id']] ?? '') : '';
            $row['subject_name']   = $this->subjectEnabled() ? SubjectService::label($this->appName, (int) $row['subject_id']) : '';
            $row['is_super_text']  = (int) $row['is_super'] === 1 ? '应用超管' : '普通管理员';
            $row['last_login_text'] = (int) $row['last_login_time'] > 0 ? fa_time($row['last_login_time']) : '从未登录';
            $row['lock_text']      = (int) $row['lock_until'] > time() ? '锁定中' : '';
            $row['create_text']    = fa_time($row['create_time']);
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 新增管理员
     * @return Response
     */
    #[AuthNode(title: '__TITLE__新增管理员', module: '权限管理', app: '__NAME__')]
    public function add(): Response
    {
        if (!$this->request->isPost()) {
            $subjectId = $this->subjectEnabled() && !$this->isSuper() ? $this->subjectId() : 0;
            return $this->page('admin/form', array_merge($this->formVars(), [
                'page_title' => '新增管理员',
                'row'        => ['id' => 0, 'username' => '', 'nickname' => '', 'avatar' => '', 'mobile' => '', 'email' => '', 'dept_id' => 0, 'status' => 1, 'remark' => '', 'subject_id' => $subjectId],
                'role_ids_json' => '[]',
                'form_url'   => '/__NAME__/admin/add',
            ]));
        }

        $data    = $this->only(self::FORM_FIELDS);
        $roleIds = array_map('intval', (array) ($data['role_ids'] ?? []));
        unset($data['role_ids']);

        $username = trim((string) ($data['username'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        $nickname = trim((string) ($data['nickname'] ?? ''));
        if ($username === '' || preg_match('/^[A-Za-z0-9_]{2,50}$/', $username) !== 1) {
            return $this->error('登录账号为 2-50 位字母、数字或下划线');
        }
        if ($nickname === '') {
            return $this->error('请输入昵称');
        }
        if (strlen($password) < 5 || strlen($password) > 64) {
            return $this->error('密码长度需为 5-64 位');
        }
        if (Db::table($this->tableName('admin'))->where('username', '=', $username)->count() > 0) {
            return $this->error('登录账号已存在');
        }

        $subjectId = $this->subjectInput((int) ($data['subject_id'] ?? 0));
        $payload = [
            'subject_id' => $subjectId,
            'dept_id'    => $this->deptInput((int) ($data['dept_id'] ?? 0), $subjectId),
            'username'   => $username,
            'nickname'   => $nickname,
            'password'   => password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]),
            'avatar'     => mb_substr(trim((string) ($data['avatar'] ?? '')), 0, 255),
            'mobile'     => mb_substr(trim((string) ($data['mobile'] ?? '')), 0, 20),
            'email'      => mb_substr(trim((string) ($data['email'] ?? '')), 0, 100),
            'status'     => (int) ($data['status'] ?? 1) === 1 ? 1 : 0,
            'remark'     => mb_substr(trim((string) ($data['remark'] ?? '')), 0, 255),
            'create_time' => time(),
            'update_time' => time(),
        ];

        $id = $this->transaction(function () use ($payload, $roleIds) {
            $id = (int) Db::table($this->tableName('admin'))->insertGetId($payload);
            $this->saveRoles($id, $roleIds);
            return $id;
        });

        return $this->success(['id' => $id], '新增成功');
    }

    /**
     * 编辑管理员（密码留空表示不修改）
     * @return Response
     */
    #[AuthNode(title: '__TITLE__编辑管理员', module: '权限管理', app: '__NAME__')]
    public function edit(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = Db::table($this->tableName('admin'))->where('id', '=', $id)->find();
        if ($row === null) {
            return $this->error('管理员不存在');
        }
        if (!$this->subjectAllowed($row)) {
            return $this->error('无权操作该管理员', 403);
        }

        if (!$this->request->isPost()) {
            unset($row['password']);
            $roleIds = Db::table($this->tableName('admin_role'))->where('admin_id', '=', $id)->column('role_id');
            return $this->page('admin/form', array_merge($this->formVars(), [
                'page_title'   => '编辑管理员',
                'row'          => $row,
                'role_ids_json' => $this->jsonForView(array_map('intval', $roleIds)),
                'form_url'     => '/__NAME__/admin/edit',
            ]));
        }

        $data    = $this->only(self::FORM_FIELDS);
        $roleIds = array_map('intval', (array) ($data['role_ids'] ?? []));
        unset($data['role_ids']);

        $nickname = trim((string) ($data['nickname'] ?? ''));
        if ($nickname === '') {
            return $this->error('请输入昵称');
        }
        $status = (int) ($data['status'] ?? 1) === 1 ? 1 : 0;
        if ((int) $row['is_super'] === 1) {
            // 应用超管不可被禁用
            $status = 1;
        }
        if ($id === $this->adminId() && $status === 0) {
            return $this->error('不能禁用当前登录账号');
        }

        $subjectId = (int) $row['subject_id'];
        if ($this->subjectEnabled() && $this->isSuper()) {
            $subjectId = $this->subjectInput((int) ($data['subject_id'] ?? $subjectId));
        }

        $payload = [
            'subject_id' => $subjectId,
            'dept_id'    => $this->deptInput((int) ($data['dept_id'] ?? 0), $subjectId),
            'nickname'   => $nickname,
            'avatar'     => mb_substr(trim((string) ($data['avatar'] ?? '')), 0, 255),
            'mobile'     => mb_substr(trim((string) ($data['mobile'] ?? '')), 0, 20),
            'email'      => mb_substr(trim((string) ($data['email'] ?? '')), 0, 100),
            'status'     => $status,
            'remark'     => mb_substr(trim((string) ($data['remark'] ?? '')), 0, 255),
            'update_time' => time(),
        ];
        $password = (string) ($data['password'] ?? '');
        if ($password !== '') {
            if (strlen($password) < 5 || strlen($password) > 64) {
                return $this->error('密码长度需为 5-64 位');
            }
            $payload['password']    = password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
            $payload['login_token'] = '';
        }

        $this->transaction(function () use ($id, $payload, $roleIds) {
            Db::table($this->tableName('admin'))->where('id', '=', $id)->update($payload);
            $this->saveRoles($id, $roleIds);
        });
        AppAuthService::clearCache($this->appName, $id);

        return $this->success(['id' => $id], '保存成功');
    }

    /**
     * 删除管理员（不可删除自己与应用超管）
     * @return Response
     */
    #[AuthNode(title: '__TITLE__删除管理员', module: '权限管理', app: '__NAME__')]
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
            $row = Db::table($this->tableName('admin'))->where('id', '=', $id)->find();
            if ($row === null || !$this->subjectAllowed($row)) {
                continue;
            }
            if ((int) $row['is_super'] === 1) {
                continue;
            }
            $this->transaction(function () use ($id) {
                Db::table($this->tableName('admin_role'))->where('admin_id', '=', $id)->delete();
                Db::table($this->tableName('admin'))->where('id', '=', $id)->delete();
            });
            AppAuthService::clearCache($this->appName, (int) $id);
            $count++;
        }

        return $this->success(['count' => $count], '已删除 ' . $count . ' 个管理员');
    }

    /**
     * 修改状态（不可禁用自己与应用超管）
     * @return Response
     */
    #[AuthNode(title: '__TITLE__修改管理员状态', module: '权限管理', app: '__NAME__')]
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

        $count = 0;
        foreach ($ids as $id) {
            $row = Db::table($this->tableName('admin'))->where('id', '=', $id)->find();
            if ($row === null || !$this->subjectAllowed($row)) {
                continue;
            }
            if ($status === 0 && (int) $row['is_super'] === 1) {
                continue;
            }
            $payload = ['status' => $status, 'update_time' => time()];
            if ($status === 0) {
                $payload['login_token'] = '';
            }
            Db::table($this->tableName('admin'))->where('id', '=', $id)->update($payload);
            AppAuthService::clearCache($this->appName, (int) $id);
            $count++;
        }

        return $this->success(['count' => $count], $status === 1 ? '已启用' : '已禁用');
    }

    /**
     * 解锁账号（清除登录失败锁定）
     * @return Response
     */
    #[AuthNode(title: '__TITLE__解锁管理员', module: '权限管理', app: '__NAME__')]
    public function unlock(): Response
    {
        $ids = $this->parseIds();
        if ($ids === []) {
            return $this->error('请选择要解锁的管理员');
        }
        $count = 0;
        foreach ($ids as $id) {
            $row = Db::table($this->tableName('admin'))->where('id', '=', $id)->find();
            if ($row === null || !$this->subjectAllowed($row)) {
                continue;
            }
            Db::table($this->tableName('admin'))->where('id', '=', $id)->update([
                'login_fail' => 0,
                'lock_until' => 0,
                'update_time' => time(),
            ]);
            $count++;
        }

        return $this->success(['count' => $count], '已解锁 ' . $count . ' 个账号');
    }

    /**
     * 列表查询构造
     * @param array $params
     * @return BaseQuery
     */
    protected function buildQuery(array $params): BaseQuery
    {
        $query = Db::table($this->tableName('admin'));
        $this->subjectQuery($query, 'subject_id');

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
        if (!empty($params['dept_id'])) {
            $query->where('dept_id', '=', (int) $params['dept_id']);
        }
        if ($this->subjectEnabled() && $this->isSuper() && !empty($params['subject_id'])) {
            $query->where('subject_id', '=', (int) $params['subject_id']);
        }
        $start = (string) ($params['create_time_start'] ?? '');
        $end   = (string) ($params['create_time_end'] ?? '');
        if ($start !== '') {
            $query->where('create_time', '>=', strtotime($start . ' 00:00:00') ?: 0);
        }
        if ($end !== '') {
            $query->where('create_time', '<=', strtotime($end . ' 23:59:59') ?: time());
        }

        return $query;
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
     * 表单页公共变量
     * @return array
     */
    protected function formVars(): array
    {
        return [
            'roles'           => $this->roleOptions(),
            'depts'           => $this->deptOptions(),
            'subjects'        => $this->subjectEnabled() ? SubjectService::options($this->appName) : [],
            'subject_enabled' => $this->subjectEnabled() ? 1 : 0,
            'subject_title'   => $this->subjectTitle(),
            'subject_visible' => $this->subjectEnabled() && $this->isSuper() ? 1 : 0,
        ];
    }

    /**
     * 启用角色下拉（附加主体名称）
     * @return array
     */
    protected function roleOptions(): array
    {
        $query = Db::table($this->tableName('role'))->where('status', '=', 1)->order('sort desc,id asc')->field('id,name,subject_id');
        if ($this->subjectEnabled() && !$this->isSuper()) {
            $query->whereIn('subject_id', [0, $this->subjectId()]);
        }
        $rows = $query->select()->toArray();
        foreach ($rows as &$row) {
            $row['title'] = (string) $row['name'];
            if ($this->subjectEnabled() && (int) $row['subject_id'] > 0) {
                $label = SubjectService::label($this->appName, (int) $row['subject_id']);
                if ($label !== '') {
                    $row['title'] .= '（' . $label . '）';
                }
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * 部门下拉（树形缩进）
     * @return array
     */
    protected function deptOptions(): array
    {
        $list = [['id' => 0, 'name' => '未分配部门', 'level' => 0]];
        return array_merge($list, Tree::tree2select(Tree::list2tree($this->deptRows()), 'name'));
    }

    /**
     * 部门原始行（按主体过滤）
     * @return array
     */
    protected function deptRows(): array
    {
        $query = Db::table($this->tableName('dept'))->order('sort desc,id asc');
        if ($this->subjectEnabled() && !$this->isSuper()) {
            $query->where('subject_id', '=', $this->subjectId());
        }
        return $query->select()->toArray();
    }

    /**
     * 部门名称映射
     * @return array<int,string>
     */
    protected function deptNames(): array
    {
        $names = [];
        foreach ($this->deptRows() as $row) {
            $names[(int) $row['id']] = (string) $row['name'];
        }
        return $names;
    }

    /**
     * 管理员角色名称串
     * @param int $adminId
     * @return string
     */
    protected function roleNames(int $adminId): string
    {
        $roleIds = Db::table($this->tableName('admin_role'))->where('admin_id', '=', $adminId)->column('role_id');
        if ($roleIds === []) {
            return '';
        }
        $names = Db::table($this->tableName('role'))->whereIn('id', $roleIds)->column('name');
        return implode('、', $names);
    }

    /**
     * 保存管理员角色（仅允许本应用启用角色）
     * @param int   $adminId
     * @param array $roleIds
     * @return void
     */
    protected function saveRoles(int $adminId, array $roleIds): void
    {
        Db::table($this->tableName('admin_role'))->where('admin_id', '=', $adminId)->delete();
        $roleIds = array_values(array_unique(array_filter(array_map('intval', $roleIds))));
        if ($roleIds === []) {
            AppAuthService::clearCache($this->appName, $adminId);
            return;
        }
        $query = Db::table($this->tableName('role'))->whereIn('id', $roleIds)->where('status', '=', 1);
        if ($this->subjectEnabled() && !$this->isSuper()) {
            $query->whereIn('subject_id', [0, $this->subjectId()]);
        }
        $allowed = array_map('intval', $query->column('id'));
        $rows = [];
        foreach ($allowed as $roleId) {
            $rows[] = ['admin_id' => $adminId, 'role_id' => $roleId];
        }
        if ($rows !== []) {
            Db::table($this->tableName('admin_role'))->insertAll($rows);
        }
        AppAuthService::clearCache($this->appName, $adminId);
    }

    /**
     * 表名映射
     * @param string $key
     * @return string
     */
    protected function tableName(string $key): string
    {
        $map = [
            'admin'      => (string) ($this->profile['auth']['admin_table'] ?? ''),
            'dept'       => (string) ($this->profile['auth']['dept_table'] ?? ''),
            'role'       => (string) ($this->profile['auth']['role_table'] ?? ''),
            'admin_role' => (string) ($this->profile['auth']['admin_role_table'] ?? ''),
            'role_node'  => (string) ($this->profile['auth']['role_node_table'] ?? ''),
        ];
        return (string) ($map[$key] ?? '');
    }

    /**
     * 是否启用主体绑定
     * @return bool
     */
    protected function subjectEnabled(): bool
    {
        return !empty($this->profile['subject']['enabled']);
    }

    /**
     * 主体名称（机构/企业等）
     * @return string
     */
    protected function subjectTitle(): string
    {
        return (string) ($this->profile['subject']['title'] ?? '主体');
    }

    /**
     * 当前管理员主体 ID
     * @return int
     */
    protected function subjectId(): int
    {
        return (int) ($this->admin['subject_id'] ?? 0);
    }

    /**
     * 主体范围过滤：超管不受限，普通管理员仅本主体
     * @param mixed  $query
     * @param string $field
     * @return void
     */
    protected function subjectQuery($query, string $field = 'subject_id'): void
    {
        if (!$this->subjectEnabled() || $this->isSuper()) {
            return;
        }
        $query->where($field, '=', $this->subjectId());
    }

    /**
     * 记录是否在当前管理员主体范围内
     * @param array $row
     * @return bool
     */
    protected function subjectAllowed(array $row): bool
    {
        if (!$this->subjectEnabled() || $this->isSuper()) {
            return true;
        }
        return (int) ($row['subject_id'] ?? 0) === $this->subjectId();
    }

    /**
     * 表单主体 ID 归一：普通管理员强制本主体，超管校验存在性
     * @param int $value
     * @return int
     */
    protected function subjectInput(int $value): int
    {
        if (!$this->subjectEnabled()) {
            return 0;
        }
        if (!$this->isSuper()) {
            return $this->subjectId();
        }
        if ($value <= 0) {
            return 0;
        }
        $pk     = (string) ($this->profile['subject']['pk'] ?? 'id');
        $table  = (string) ($this->profile['subject']['table'] ?? '');
        if ($table === '' || Db::table($table)->where($pk, '=', $value)->count() === 0) {
            return 0;
        }
        return $value;
    }

    /**
     * 表单部门 ID 归一：部门需存在且与管理员同主体
     * @param int $value
     * @param int $subjectId
     * @return int
     */
    protected function deptInput(int $value, int $subjectId): int
    {
        if ($value <= 0) {
            return 0;
        }
        $query = Db::table($this->tableName('dept'))->where('id', '=', $value);
        if ($this->subjectEnabled()) {
            $query->where('subject_id', '=', $subjectId);
        }
        return $query->count() > 0 ? $value : 0;
    }
}

PHP;
        return str_replace(
            ['__NAME__', '__TITLE__', '__ADMIN_TABLE__'],
            [$app, $title, (string) ($profile['auth']['admin_table'] ?? '')],
            $php
        );
    }

    /**
     * 部门管理控制器
     * @param string $app
     * @param string $title
     * @param array  $profile
     * @return string
     */
    protected static function deptController(string $app, string $title, array $profile): string
    {
        $php = <<<'PHP'
<?php
// +----------------------------------------------------------------------
// | __TITLE__ 部门管理（由 php think freeadmin:app 生成）
// | 独立权限体系：数据表 __DEPT_TABLE__
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\__NAME__\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\library\Tree;
use app\common\service\AppProfile;
use app\common\service\SubjectService;
use think\facade\Db;
use think\Response;

/**
 * 应用部门管理（树形表格）
 * 部门按主体隔离：普通管理员仅能维护本主体部门
 */
class Dept extends BaseAdminController
{
    /** @var array 应用配置 */
    protected array $profile = [];

    /**
     * 初始化应用配置
     * @return void
     */
    protected function initialize(): void
    {
        $this->profile = AppProfile::get($this->appName);
    }

    /**
     * 部门列表（树形，一次返回全部）
     * @return Response
     */
    #[AuthNode(title: '__TITLE__部门管理', module: '权限管理', app: '__NAME__', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('dept/index', [
                'page_title'      => '部门管理',
                'subject_enabled' => $this->subjectEnabled() ? 1 : 0,
                'subject_title'   => $this->subjectTitle(),
                'is_super'        => $this->isSuper() ? 1 : 0,
                'subjects'        => $this->subjectEnabled() ? SubjectService::options($this->appName) : [],
            ]);
        }

        $keyword = trim((string) $this->request->param('keyword', ''));
        $status  = $this->request->param('status', '');

        $all  = $this->allRows();
        $rows = $all;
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
            $rows = $this->withAncestors($rows, $all);
        }

        $tree  = Tree::list2tree($rows);
        $names = [];
        foreach ($all as $item) {
            $names[(int) $item['id']] = (string) $item['name'];
        }
        $this->fillTree($tree, $names, 0);

        return $this->table($tree, count($rows));
    }

    /**
     * 新增部门
     * @return Response
     */
    #[AuthNode(title: '__TITLE__新增部门', module: '权限管理', app: '__NAME__')]
    public function add(): Response
    {
        if (!$this->request->isPost()) {
            return $this->page('dept/form', [
                'page_title' => '新增部门',
                'row'        => ['id' => 0, 'pid' => (int) $this->request->param('pid', 0), 'name' => '', 'code' => '', 'leader' => '', 'phone' => '', 'sort' => 0, 'status' => 1, 'remark' => '', 'subject_id' => $this->subjectId()],
                'parents'    => $this->parentOptions(0),
                'form_url'   => '/__NAME__/dept/add',
                'subject_enabled' => $this->subjectEnabled() ? 1 : 0,
                'subject_title'   => $this->subjectTitle(),
                'subject_visible' => $this->subjectEnabled() && $this->isSuper() ? 1 : 0,
                'subjects'        => $this->subjectEnabled() ? SubjectService::options($this->appName) : [],
            ]);
        }

        $id = $this->saveRow($this->only(['pid', 'name', 'code', 'leader', 'phone', 'sort', 'status', 'remark', 'subject_id']), 0);

        return $this->success(['id' => $id], '新增成功');
    }

    /**
     * 编辑部门
     * @return Response
     */
    #[AuthNode(title: '__TITLE__编辑部门', module: '权限管理', app: '__NAME__')]
    public function edit(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = Db::table($this->tableName())->where('id', '=', $id)->find();
        if ($row === null) {
            return $this->error('部门不存在');
        }
        if (!$this->subjectAllowed($row)) {
            return $this->error('无权操作该部门', 403);
        }

        if (!$this->request->isPost()) {
            return $this->page('dept/form', [
                'page_title' => '编辑部门',
                'row'        => $row,
                'parents'    => $this->parentOptions($id),
                'form_url'   => '/__NAME__/dept/edit',
                'subject_enabled' => $this->subjectEnabled() ? 1 : 0,
                'subject_title'   => $this->subjectTitle(),
                'subject_visible' => $this->subjectEnabled() && $this->isSuper() ? 1 : 0,
                'subjects'        => $this->subjectEnabled() ? SubjectService::options($this->appName) : [],
            ]);
        }

        $this->saveRow($this->only(['pid', 'name', 'code', 'leader', 'phone', 'sort', 'status', 'remark', 'subject_id']), $id);

        return $this->success(['id' => $id], '保存成功');
    }

    /**
     * 删除部门（存在下级或已归属管理员时拒绝）
     * @return Response
     */
    #[AuthNode(title: '__TITLE__删除部门', module: '权限管理', app: '__NAME__')]
    public function delete(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = Db::table($this->tableName())->where('id', '=', $id)->find();
        if ($row === null) {
            return $this->error('部门不存在');
        }
        if (!$this->subjectAllowed($row)) {
            return $this->error('无权操作该部门', 403);
        }
        if (Db::table($this->tableName())->where('pid', '=', $id)->count() > 0) {
            return $this->error('该部门存在下级，请先删除下级部门');
        }
        if (Db::table($this->tableName('admin'))->where('dept_id', '=', $id)->count() > 0) {
            return $this->error('该部门下还有管理员，不能删除');
        }

        Db::table($this->tableName())->where('id', '=', $id)->delete();

        return $this->success(['id' => $id], '已删除');
    }

    /**
     * 修改状态
     * @return Response
     */
    #[AuthNode(title: '__TITLE__修改部门状态', module: '权限管理', app: '__NAME__')]
    public function status(): Response
    {
        $ids    = $this->parseIds();
        $status = (int) $this->request->param('status', 0) === 1 ? 1 : 0;
        if ($ids === []) {
            return $this->error('请选择要操作的部门');
        }

        $count = 0;
        foreach ($ids as $id) {
            $row = Db::table($this->tableName())->where('id', '=', $id)->find();
            if ($row === null || !$this->subjectAllowed($row)) {
                continue;
            }
            Db::table($this->tableName())->where('id', '=', $id)->update(['status' => $status, 'update_time' => time()]);
            $count++;
        }

        return $this->success(['count' => $count], $status === 1 ? '已启用' : '已禁用');
    }

    /**
     * 保存部门
     * @param array $data
     * @param int   $id
     * @return int
     */
    protected function saveRow(array $data, int $id = 0): int
    {
        $name   = trim((string) ($data['name'] ?? ''));
        $pid    = (int) ($data['pid'] ?? 0);
        $code   = trim((string) ($data['code'] ?? ''));
        $status = (int) ($data['status'] ?? 1) === 1 ? 1 : 0;
        if ($name === '') {
            throw new \app\common\exception\ApiException(1, '请输入部门名称');
        }
        if (mb_strlen($name) > 50) {
            throw new \app\common\exception\ApiException(1, '部门名称不能超过 50 个字符');
        }

        $row = $id > 0 ? Db::table($this->tableName())->where('id', '=', $id)->find() : null;
        if ($id > 0 && $row === null) {
            throw new \app\common\exception\ApiException(1, '部门不存在');
        }
        $subjectId = $id > 0 ? (int) $row['subject_id'] : $this->subjectInput((int) ($data['subject_id'] ?? 0));
        if ($id > 0 && $this->subjectEnabled() && $this->isSuper() && isset($data['subject_id'])) {
            $subjectId = $this->subjectInput((int) $data['subject_id']);
        }

        if ($pid > 0) {
            $parent = Db::table($this->tableName())->where('id', '=', $pid)->find();
            if ($parent === null || ($this->subjectEnabled() && (int) $parent['subject_id'] !== $subjectId)) {
                throw new \app\common\exception\ApiException(1, '上级部门不存在或不属于同一主体');
            }
            if ($id > 0 && in_array($id, Tree::childrenIds($this->allRows(true), $pid), true)) {
                throw new \app\common\exception\ApiException(1, '上级部门不能选择自己或自己的下级');
            }
        }
        if ($code !== '') {
            $exists = Db::table($this->tableName())->where('code', '=', $code)->where('id', '<>', $id);
            if ($this->subjectEnabled()) {
                $exists->where('subject_id', '=', $subjectId);
            }
            if ($exists->count() > 0) {
                throw new \app\common\exception\ApiException(1, '部门编码已存在');
            }
        }

        $payload = [
            'subject_id' => $subjectId,
            'pid'        => $pid,
            'name'       => $name,
            'code'       => mb_substr($code, 0, 50),
            'leader'     => mb_substr(trim((string) ($data['leader'] ?? '')), 0, 50),
            'phone'      => mb_substr(trim((string) ($data['phone'] ?? '')), 0, 20),
            'sort'       => max(0, (int) ($data['sort'] ?? 0)),
            'status'     => $status,
            'remark'     => mb_substr(trim((string) ($data['remark'] ?? '')), 0, 255),
            'update_time' => time(),
        ];

        if ($id > 0) {
            Db::table($this->tableName())->where('id', '=', $id)->update($payload);
            return $id;
        }
        $payload['create_time'] = time();
        return (int) Db::table($this->tableName())->insertGetId($payload);
    }

    /**
     * 上级部门下拉（排除自身及下级）
     * @param int $excludeId
     * @return array
     */
    protected function parentOptions(int $excludeId = 0): array
    {
        $list = [['id' => 0, 'name' => '顶级部门', 'level' => 0]];
        $rows = $this->allRows(true);
        if ($excludeId > 0) {
            $remove = Tree::childrenIds($rows, $excludeId);
            $rows   = array_values(array_filter($rows, function (array $row) use ($remove) {
                return !in_array((int) $row['id'], $remove, true);
            }));
        }
        return array_merge($list, Tree::tree2select(Tree::list2tree($rows), 'name'));
    }

    /**
     * 部门行（按主体过滤）
     * @param bool $withSubject 是否按主体过滤
     * @return array
     */
    protected function allRows(bool $withSubject = true): array
    {
        $query = Db::table($this->tableName())->order('sort desc,id asc');
        if ($withSubject && $this->subjectEnabled() && !$this->isSuper()) {
            $query->where('subject_id', '=', $this->subjectId());
        }
        return $query->select()->toArray();
    }

    /**
     * 过滤后补齐父节点，保证树能挂住
     * @param array $rows
     * @param array $all
     * @return array
     */
    protected function withAncestors(array $rows, array $all): array
    {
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
            $node['pid_name']    = (int) $node['pid'] > 0 ? (string) ($names[(int) $node['pid']] ?? '') : '顶级部门';
            $node['level']       = $level;
            $node['create_text'] = fa_time($node['create_time'] ?? 0);
            if (!empty($node['children'])) {
                $this->fillTree($node['children'], $names, $level + 1);
            }
        }
    }

    /**
     * 表名（部门）
     * @param string $key
     * @return string
     */
    protected function tableName(string $key = 'dept'): string
    {
        return (string) ($this->profile['auth'][$key . '_table'] ?? '');
    }

    /**
     * 是否启用主体绑定
     * @return bool
     */
    protected function subjectEnabled(): bool
    {
        return !empty($this->profile['subject']['enabled']);
    }

    /**
     * 主体名称
     * @return string
     */
    protected function subjectTitle(): string
    {
        return (string) ($this->profile['subject']['title'] ?? '主体');
    }

    /**
     * 当前管理员主体 ID
     * @return int
     */
    protected function subjectId(): int
    {
        return (int) ($this->admin['subject_id'] ?? 0);
    }

    /**
     * 记录是否在当前管理员主体范围内
     * @param array $row
     * @return bool
     */
    protected function subjectAllowed(array $row): bool
    {
        if (!$this->subjectEnabled() || $this->isSuper()) {
            return true;
        }
        return (int) ($row['subject_id'] ?? 0) === $this->subjectId();
    }

    /**
     * 表单主体 ID 归一
     * @param int $value
     * @return int
     */
    protected function subjectInput(int $value): int
    {
        if (!$this->subjectEnabled()) {
            return 0;
        }
        if (!$this->isSuper()) {
            return $this->subjectId();
        }
        if ($value <= 0) {
            return 0;
        }
        $pk    = (string) ($this->profile['subject']['pk'] ?? 'id');
        $table = (string) ($this->profile['subject']['table'] ?? '');
        if ($table === '' || Db::table($table)->where($pk, '=', $value)->count() === 0) {
            return 0;
        }
        return $value;
    }
}

PHP;
        return str_replace(
            ['__NAME__', '__TITLE__', '__DEPT_TABLE__'],
            [$app, $title, (string) ($profile['auth']['dept_table'] ?? '')],
            $php
        );
    }

    /**
     * 角色管理控制器
     * @param string $app
     * @param string $title
     * @param array  $profile
     * @return string
     */
    protected static function roleController(string $app, string $title, array $profile): string
    {
        $php = <<<'PHP'
<?php
// +----------------------------------------------------------------------
// | __TITLE__ 角色管理（由 php think freeadmin:app 生成）
// | 独立权限体系：数据表 __ROLE_TABLE__；节点引用总后台 fa_auth_node
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\__NAME__\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\library\Tree;
use app\common\model\AuthNode as AuthNodeModel;
use app\common\service\AppAuthService;
use app\common\service\AppProfile;
use app\common\service\NodeService;
use app\common\service\SubjectService;
use think\facade\Db;
use think\Response;

/**
 * 应用角色管理（含权限节点分配）
 * 菜单管理与权限节点由总后台统一管理，应用内仅分配已有节点
 */
class Role extends BaseAdminController
{
    /** @var array 应用配置 */
    protected array $profile = [];

    /**
     * 初始化应用配置
     * @return void
     */
    protected function initialize(): void
    {
        $this->profile = AppProfile::get($this->appName);
    }

    /**
     * 角色列表
     * @return Response
     */
    #[AuthNode(title: '__TITLE__角色管理', module: '权限管理', app: '__NAME__', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('role/index', [
                'page_title'      => '角色管理',
                'subject_enabled' => $this->subjectEnabled() ? 1 : 0,
                'subject_title'   => $this->subjectTitle(),
                'is_super'        => $this->isSuper() ? 1 : 0,
                'subjects'        => $this->subjectEnabled() ? SubjectService::options($this->appName) : [],
            ]);
        }

        [$page, $limit] = $this->pageParam();
        $name   = trim((string) $this->request->param('name', ''));
        $status = $this->request->param('status', '');
        $subjectId = (int) $this->request->param('subject_id', 0);

        $query = Db::table($this->tableName())->order('sort desc,id asc');
        if ($this->subjectEnabled() && !$this->isSuper()) {
            $query->where('subject_id', '=', $this->subjectId());
        } elseif ($this->subjectEnabled() && $subjectId > 0) {
            $query->where('subject_id', '=', $subjectId);
        }
        if ($name !== '') {
            $query->where('name', 'like', '%' . $name . '%');
        }
        if ($status !== '' && $status !== null) {
            $query->where('status', '=', (int) $status);
        }

        $count = $query->count();
        $list  = $query->page($page, $limit)->select()->toArray();
        $names = [];
        foreach (Db::table($this->tableName())->field('id,name')->select()->toArray() as $item) {
            $names[(int) $item['id']] = (string) $item['name'];
        }
        foreach ($list as &$row) {
            $row['pid_name']    = (int) $row['pid'] > 0 ? (string) ($names[(int) $row['pid']] ?? '') : '';
            $row['subject_name'] = $this->subjectEnabled() ? SubjectService::label($this->appName, (int) $row['subject_id']) : '';
            $row['node_count']  = Db::table($this->tableName('role_node'))->where('role_id', '=', (int) $row['id'])->count();
            $row['admin_count'] = Db::table($this->tableName('admin_role'))->where('role_id', '=', (int) $row['id'])->count();
            $row['create_text'] = fa_time($row['create_time']);
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 新增角色
     * @return Response
     */
    #[AuthNode(title: '__TITLE__新增角色', module: '权限管理', app: '__NAME__')]
    public function add(): Response
    {
        if (!$this->request->isPost()) {
            return $this->page('role/form', [
                'page_title' => '新增角色',
                'row'        => ['id' => 0, 'pid' => 0, 'name' => '', 'remark' => '', 'sort' => 0, 'status' => 1, 'subject_id' => $this->subjectId()],
                'parents'    => $this->parentOptions(0),
                'form_url'   => '/__NAME__/role/add',
                'subject_enabled' => $this->subjectEnabled() ? 1 : 0,
                'subject_title'   => $this->subjectTitle(),
                'subject_visible' => $this->subjectEnabled() && $this->isSuper() ? 1 : 0,
                'subjects'        => $this->subjectEnabled() ? SubjectService::options($this->appName) : [],
            ]);
        }

        $id = $this->saveRow($this->only(['pid', 'name', 'remark', 'sort', 'status', 'subject_id']), 0);

        return $this->success(['id' => $id], '新增成功');
    }

    /**
     * 编辑角色（主体创建后不可修改，超管除外）
     * @return Response
     */
    #[AuthNode(title: '__TITLE__编辑角色', module: '权限管理', app: '__NAME__')]
    public function edit(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = Db::table($this->tableName())->where('id', '=', $id)->find();
        if ($row === null) {
            return $this->error('角色不存在');
        }
        if (!$this->subjectAllowed($row)) {
            return $this->error('无权操作该角色', 403);
        }

        if (!$this->request->isPost()) {
            return $this->page('role/form', [
                'page_title' => '编辑角色',
                'row'        => $row,
                'parents'    => $this->parentOptions($id),
                'form_url'   => '/__NAME__/role/edit',
                'subject_enabled' => $this->subjectEnabled() ? 1 : 0,
                'subject_title'   => $this->subjectTitle(),
                'subject_visible' => $this->subjectEnabled() && $this->isSuper() ? 1 : 0,
                'subjects'        => $this->subjectEnabled() ? SubjectService::options($this->appName) : [],
            ]);
        }

        $this->saveRow($this->only(['pid', 'name', 'remark', 'sort', 'status', 'subject_id']), $id);

        return $this->success(['id' => $id], '保存成功');
    }

    /**
     * 删除角色（已分配管理员时拒绝）
     * @return Response
     */
    #[AuthNode(title: '__TITLE__删除角色', module: '权限管理', app: '__NAME__')]
    public function delete(): Response
    {
        $ids = $this->parseIds();
        if ($ids === []) {
            return $this->error('请选择要删除的角色');
        }

        $count   = 0;
        $skipped = 0;
        foreach ($ids as $id) {
            $row = Db::table($this->tableName())->where('id', '=', $id)->find();
            if ($row === null || !$this->subjectAllowed($row)) {
                $skipped++;
                continue;
            }
            if (Db::table($this->tableName('admin_role'))->where('role_id', '=', $id)->count() > 0) {
                $skipped++;
                continue;
            }
            $this->transaction(function () use ($id) {
                Db::table($this->tableName('role_node'))->where('role_id', '=', $id)->delete();
                Db::table($this->tableName())->where('id', '=', $id)->delete();
            });
            $count++;
        }
        $msg = '已删除 ' . $count . ' 个角色';
        if ($skipped > 0) {
            $msg .= '，' . $skipped . ' 个因无权操作或已分配管理员被跳过';
        }

        return $this->success(['count' => $count, 'skipped' => $skipped], $msg);
    }

    /**
     * 修改状态
     * @return Response
     */
    #[AuthNode(title: '__TITLE__修改角色状态', module: '权限管理', app: '__NAME__')]
    public function status(): Response
    {
        $ids    = $this->parseIds();
        $status = (int) $this->request->param('status', 0) === 1 ? 1 : 0;
        if ($ids === []) {
            return $this->error('请选择要操作的角色');
        }

        $count = 0;
        foreach ($ids as $id) {
            $row = Db::table($this->tableName())->where('id', '=', $id)->find();
            if ($row === null || !$this->subjectAllowed($row)) {
                continue;
            }
            Db::table($this->tableName())->where('id', '=', $id)->update(['status' => $status, 'update_time' => time()]);
            $this->clearRoleCache($id);
            $count++;
        }

        return $this->success(['count' => $count], $status === 1 ? '已启用' : '已禁用');
    }

    /**
     * 权限分配页 / 提交（节点固定为本应用）
     * @return Response
     */
    #[AuthNode(title: '__TITLE__权限分配', module: '权限管理', app: '__NAME__')]
    public function auth(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = Db::table($this->tableName())->where('id', '=', $id)->find();
        if ($row === null) {
            return $this->error('角色不存在');
        }
        if (!$this->subjectAllowed($row)) {
            return $this->error('无权操作该角色', 403);
        }

        if (!$this->request->isPost()) {
            $nodes = NodeService::nodeTree($this->appName);
            foreach ($nodes as &$root) {
                $root['title'] = $this->appTitle();
            }
            unset($root);
            $checked = array_map('intval', Db::table($this->tableName('role_node'))->where('role_id', '=', $id)->column('node_id'));

            return $this->page('role/auth', [
                'page_title'   => '权限分配 - ' . $row['name'],
                'row'          => $row,
                'app'          => $this->appName,
                'app_title'    => $this->appTitle(),
                'nodes'        => $nodes,
                'checked'      => $checked,
                'nodes_json'   => $this->jsonForView($nodes),
                'checked_json' => $this->jsonForView($checked),
            ]);
        }

        $nodeIds = $this->request->param('node_ids', []);
        if (is_string($nodeIds)) {
            $nodeIds = array_filter(explode(',', $nodeIds));
        }
        $nodeIds = array_values(array_unique(array_map('intval', (array) $nodeIds)));
        // 只允许本应用已启用的节点，防止跨应用越权授权
        $valid   = array_map('intval', AuthNodeModel::where('app', '=', $this->appName)->where('status', '=', 1)->column('id'));
        $nodeIds = array_values(array_intersect($nodeIds, $valid));

        $this->transaction(function () use ($id, $nodeIds) {
            Db::table($this->tableName('role_node'))->where('role_id', '=', $id)->delete();
            if ($nodeIds !== []) {
                $rows = [];
                foreach ($nodeIds as $nodeId) {
                    $rows[] = ['role_id' => $id, 'node_id' => $nodeId];
                }
                Db::table($this->tableName('role_node'))->insertAll($rows);
            }
        });
        $this->clearRoleCache($id);

        return $this->success(['count' => count($nodeIds)], '权限已保存');
    }

    /**
     * 保存角色
     * @param array $data
     * @param int   $id
     * @return int
     */
    protected function saveRow(array $data, int $id = 0): int
    {
        $name   = trim((string) ($data['name'] ?? ''));
        $pid    = (int) ($data['pid'] ?? 0);
        $status = (int) ($data['status'] ?? 1) === 1 ? 1 : 0;
        if ($name === '') {
            throw new \app\common\exception\ApiException(1, '请输入角色名称');
        }
        if (mb_strlen($name) > 50) {
            throw new \app\common\exception\ApiException(1, '角色名称不能超过 50 个字符');
        }

        $row = $id > 0 ? Db::table($this->tableName())->where('id', '=', $id)->find() : null;
        if ($id > 0 && $row === null) {
            throw new \app\common\exception\ApiException(1, '角色不存在');
        }
        $subjectId = $id > 0 ? (int) $row['subject_id'] : $this->subjectInput((int) ($data['subject_id'] ?? 0));
        if ($id > 0 && $this->subjectEnabled() && $this->isSuper() && isset($data['subject_id'])) {
            $subjectId = $this->subjectInput((int) $data['subject_id']);
        }

        if ($pid > 0) {
            $parent = Db::table($this->tableName())->where('id', '=', $pid)->find();
            if ($parent === null || ($this->subjectEnabled() && (int) $parent['subject_id'] !== $subjectId)) {
                throw new \app\common\exception\ApiException(1, '上级角色不存在或不属于同一主体');
            }
            if ($id > 0 && in_array($id, Tree::childrenIds($this->allRows(true), $pid), true)) {
                throw new \app\common\exception\ApiException(1, '上级角色不能选择自己或自己的下级');
            }
        }

        $exists = Db::table($this->tableName())->where('name', '=', $name)->where('id', '<>', $id);
        if ($this->subjectEnabled()) {
            $exists->where('subject_id', '=', $subjectId);
        }
        if ($exists->count() > 0) {
            throw new \app\common\exception\ApiException(1, '该主体下角色名称已存在');
        }

        $payload = [
            'subject_id' => $subjectId,
            'pid'        => $pid,
            'name'       => $name,
            'remark'     => mb_substr(trim((string) ($data['remark'] ?? '')), 0, 255),
            'sort'       => max(0, (int) ($data['sort'] ?? 0)),
            'status'     => $status,
            'update_time' => time(),
        ];

        if ($id > 0) {
            Db::table($this->tableName())->where('id', '=', $id)->update($payload);
            $this->clearRoleCache($id);
            return $id;
        }
        $payload['create_time'] = time();
        return (int) Db::table($this->tableName())->insertGetId($payload);
    }

    /**
     * 上级角色下拉（排除自身及下级）
     * @param int $excludeId
     * @return array
     */
    protected function parentOptions(int $excludeId = 0): array
    {
        $list = [['id' => 0, 'name' => '顶级角色', 'level' => 0]];
        $rows = $this->allRows(true);
        if ($excludeId > 0) {
            $remove = Tree::childrenIds($rows, $excludeId);
            $rows   = array_values(array_filter($rows, function (array $row) use ($remove) {
                return !in_array((int) $row['id'], $remove, true);
            }));
        }
        return array_merge($list, Tree::tree2select(Tree::list2tree($rows), 'name'));
    }

    /**
     * 角色行（按主体过滤）
     * @param bool $withSubject
     * @return array
     */
    protected function allRows(bool $withSubject = true): array
    {
        $query = Db::table($this->tableName())->order('sort desc,id asc');
        if ($withSubject && $this->subjectEnabled() && !$this->isSuper()) {
            $query->where('subject_id', '=', $this->subjectId());
        }
        return $query->select()->toArray();
    }

    /**
     * 清理角色下管理员的节点缓存
     * @param int $roleId
     * @return void
     */
    protected function clearRoleCache(int $roleId): void
    {
        $adminIds = Db::table($this->tableName('admin_role'))->where('role_id', '=', $roleId)->column('admin_id');
        foreach ($adminIds as $adminId) {
            AppAuthService::clearCache($this->appName, (int) $adminId);
        }
    }

    /**
     * 表名（role/admin_role/role_node）
     * @param string $key
     * @return string
     */
    protected function tableName(string $key = 'role'): string
    {
        return (string) ($this->profile['auth'][$key . '_table'] ?? '');
    }

    /**
     * 是否启用主体绑定
     * @return bool
     */
    protected function subjectEnabled(): bool
    {
        return !empty($this->profile['subject']['enabled']);
    }

    /**
     * 主体名称
     * @return string
     */
    protected function subjectTitle(): string
    {
        return (string) ($this->profile['subject']['title'] ?? '主体');
    }

    /**
     * 应用标题
     * @return string
     */
    protected function appTitle(): string
    {
        return (string) ($this->profile['title'] ?? $this->appName);
    }

    /**
     * 当前管理员主体 ID
     * @return int
     */
    protected function subjectId(): int
    {
        return (int) ($this->admin['subject_id'] ?? 0);
    }

    /**
     * 记录是否在当前管理员主体范围内
     * @param array $row
     * @return bool
     */
    protected function subjectAllowed(array $row): bool
    {
        if (!$this->subjectEnabled() || $this->isSuper()) {
            return true;
        }
        return (int) ($row['subject_id'] ?? 0) === $this->subjectId();
    }

    /**
     * 表单主体 ID 归一
     * @param int $value
     * @return int
     */
    protected function subjectInput(int $value): int
    {
        if (!$this->subjectEnabled()) {
            return 0;
        }
        if (!$this->isSuper()) {
            return $this->subjectId();
        }
        if ($value <= 0) {
            return 0;
        }
        $pk    = (string) ($this->profile['subject']['pk'] ?? 'id');
        $table = (string) ($this->profile['subject']['table'] ?? '');
        if ($table === '' || Db::table($table)->where($pk, '=', $value)->count() === 0) {
            return 0;
        }
        return $value;
    }
}

PHP;
        return str_replace(
            ['__NAME__', '__TITLE__', '__ROLE_TABLE__'],
            [$app, $title, (string) ($profile['auth']['role_table'] ?? '')],
            $php
        );
    }

    /**
     * 主体绑定控制器（继承权限 + 主体绑定）
     * @param string $app
     * @param string $title
     * @param array  $profile
     * @return string
     */
    protected static function bindController(string $app, string $title, array $profile): string
    {
        $php = <<<'PHP'
<?php
// +----------------------------------------------------------------------
// | __TITLE__ 主体绑定（由 php think freeadmin:app 生成）
// | 继承权限体系：将总后台管理员绑定到应用主体（映射表 __BIND_TABLE__）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\__NAME__\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\service\AppProfile;
use app\common\service\SubjectService;
use think\facade\Db;
use think\Response;

/**
 * 管理员与主体绑定关系管理
 * 仅超级管理员可操作，绑定后总后台管理员访问本应用时自动带入主体范围
 */
class Bind extends BaseAdminController
{
    /** @var array 应用配置 */
    protected array $profile = [];

    /**
     * 初始化应用配置
     * @return void
     */
    protected function initialize(): void
    {
        $this->profile = AppProfile::get($this->appName);
    }

    /**
     * 绑定列表
     * @return Response
     */
    #[AuthNode(title: '__TITLE__主体绑定', module: '权限管理', app: '__NAME__', menu: true)]
    public function index(): Response
    {
        $deny = $this->deny();
        if ($deny !== null) {
            return $deny;
        }

        if (!$this->request->isAjax()) {
            return $this->page('bind/index', [
                'page_title'    => '主体绑定',
                'subject_title' => $this->subjectTitle(),
            ]);
        }

        [$page, $limit] = $this->pageParam();
        $keyword = trim((string) $this->request->param('keyword', ''));

        $query = Db::table($this->tableName());
        if ($keyword !== '') {
            $adminIds = Db::table($this->cmsAdminTable())
                ->where(function ($q) use ($keyword) {
                    $q->where('username', 'like', '%' . $keyword . '%')
                        ->whereOr('nickname', 'like', '%' . $keyword . '%');
                })
                ->column('id');
            $subjectIds = $this->subjectIdsByKeyword($keyword);
            if ($adminIds !== [] && $subjectIds !== []) {
                $query->where(function ($q) use ($adminIds, $subjectIds) {
                    $q->whereIn('admin_id', $adminIds)->whereOr('subject_id', 'in', $subjectIds);
                });
            } elseif ($adminIds !== []) {
                $query->whereIn('admin_id', $adminIds);
            } elseif ($subjectIds !== []) {
                $query->whereIn('subject_id', $subjectIds);
            } else {
                return $this->table([], 0);
            }
        }

        $count = $query->count();
        $list  = $query->order('id desc')->page($page, $limit)->select()->toArray();
        $adminIds = array_values(array_unique(array_map('intval', array_column($list, 'admin_id'))));
        $usernames = $adminIds === [] ? [] : Db::table($this->cmsAdminTable())->whereIn('id', $adminIds)->column('username', 'id');
        $nicknames = $adminIds === [] ? [] : Db::table($this->cmsAdminTable())->whereIn('id', $adminIds)->column('nickname', 'id');
        foreach ($list as &$row) {
            $adminId = (int) $row['admin_id'];
            $row['admin_name']   = (string) ($usernames[$adminId] ?? '') . ((string) ($nicknames[$adminId] ?? '') !== '' ? '（' . $nicknames[$adminId] . '）' : '');
            $row['subject_name'] = SubjectService::label($this->appName, (int) $row['subject_id']);
            $row['create_text']  = fa_time($row['create_time'] ?? 0);
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 新增绑定
     * @return Response
     */
    #[AuthNode(title: '__TITLE__新增主体绑定', module: '权限管理', app: '__NAME__')]
    public function add(): Response
    {
        $deny = $this->deny();
        if ($deny !== null) {
            return $deny;
        }

        if (!$this->request->isPost()) {
            return $this->page('bind/form', array_merge($this->formVars(), [
                'page_title' => '新增主体绑定',
                'row'        => ['id' => 0, 'admin_id' => 0, 'subject_id' => 0],
                'form_url'   => '/__NAME__/bind/add',
            ]));
        }

        $id = $this->saveRow($this->only(['admin_id', 'subject_id']), 0);

        return $this->success(['id' => $id], '绑定成功');
    }

    /**
     * 编辑绑定
     * @return Response
     */
    #[AuthNode(title: '__TITLE__编辑主体绑定', module: '权限管理', app: '__NAME__')]
    public function edit(): Response
    {
        $deny = $this->deny();
        if ($deny !== null) {
            return $deny;
        }

        $id  = (int) $this->request->param('id', 0);
        $row = Db::table($this->tableName())->where('id', '=', $id)->find();
        if ($row === null) {
            return $this->error('绑定记录不存在');
        }

        if (!$this->request->isPost()) {
            return $this->page('bind/form', array_merge($this->formVars(), [
                'page_title' => '编辑主体绑定',
                'row'        => $row,
                'form_url'   => '/__NAME__/bind/edit',
            ]));
        }

        $this->saveRow($this->only(['admin_id', 'subject_id']), $id);

        return $this->success(['id' => $id], '保存成功');
    }

    /**
     * 删除绑定
     * @return Response
     */
    #[AuthNode(title: '__TITLE__删除主体绑定', module: '权限管理', app: '__NAME__')]
    public function delete(): Response
    {
        $deny = $this->deny();
        if ($deny !== null) {
            return $deny;
        }

        $ids = $this->parseIds();
        if ($ids === []) {
            return $this->error('请选择要删除的绑定');
        }
        $count = Db::table($this->tableName())->whereIn('id', $ids)->delete();

        return $this->success(['count' => $count], '已删除 ' . $count . ' 条绑定');
    }

    /**
     * 保存绑定
     * @param array $data
     * @param int   $id
     * @return int
     */
    protected function saveRow(array $data, int $id = 0): int
    {
        $adminId   = (int) ($data['admin_id'] ?? 0);
        $subjectId = (int) ($data['subject_id'] ?? 0);
        if ($adminId <= 0 || Db::table($this->cmsAdminTable())->where('id', '=', $adminId)->count() === 0) {
            throw new \app\common\exception\ApiException(1, '请选择总后台管理员');
        }
        if ($subjectId <= 0) {
            throw new \app\common\exception\ApiException(1, '请选择' . $this->subjectTitle());
        }
        $pk    = (string) ($this->profile['subject']['pk'] ?? 'id');
        $table = (string) ($this->profile['subject']['table'] ?? '');
        if ($table === '' || Db::table($table)->where($pk, '=', $subjectId)->count() === 0) {
            throw new \app\common\exception\ApiException(1, $this->subjectTitle() . '不存在');
        }
        if (Db::table($this->tableName())->where('admin_id', '=', $adminId)->where('id', '<>', $id)->count() > 0) {
            throw new \app\common\exception\ApiException(1, '该管理员已绑定主体，请直接编辑原绑定记录');
        }

        if ($id > 0) {
            Db::table($this->tableName())->where('id', '=', $id)->update([
                'admin_id'   => $adminId,
                'subject_id' => $subjectId,
                'update_time' => time(),
            ]);
            return $id;
        }

        return (int) Db::table($this->tableName())->insertGetId([
            'admin_id'   => $adminId,
            'subject_id' => $subjectId,
            'create_time' => time(),
            'update_time' => time(),
        ]);
    }

    /**
     * 表单公共变量
     * @return array
     */
    protected function formVars(): array
    {
        $rows = Db::table($this->cmsAdminTable())
            ->where('status', '=', 1)
            ->field('id,username,nickname')
            ->order('id asc')
            ->limit(500)
            ->select()->toArray();
        $admins = [];
        foreach ($rows as $row) {
            $admins[] = [
                'id'   => (int) $row['id'],
                'name' => (string) $row['username'] . ((string) $row['nickname'] !== '' ? '（' . $row['nickname'] . '）' : ''),
            ];
        }

        return [
            'admins'        => $admins,
            'subjects'      => SubjectService::options($this->appName),
            'subject_title' => $this->subjectTitle(),
        ];
    }

    /**
     * 按关键词搜索主体 ID
     * @param string $keyword
     * @return array<int>
     */
    protected function subjectIdsByKeyword(string $keyword): array
    {
        $table = (string) ($this->profile['subject']['table'] ?? '');
        $pk    = (string) ($this->profile['subject']['pk'] ?? 'id');
        if ($table === '') {
            return [];
        }
        $label = SubjectService::labelField($table, $pk);
        return array_map('intval', Db::table($table)->where($label, 'like', '%' . $keyword . '%')->limit(200)->column($pk));
    }

    /**
     * 非超管拒绝
     * @return Response|null
     */
    protected function deny(): ?Response
    {
        if (!$this->isSuper()) {
            return $this->error('仅超级管理员可管理主体绑定', 403);
        }
        return null;
    }

    /**
     * 绑定表名
     * @return string
     */
    protected function tableName(): string
    {
        return (string) ($this->profile['auth']['admin_subject_table'] ?? '');
    }

    /**
     * 总后台管理员表名
     * @return string
     */
    protected function cmsAdminTable(): string
    {
        $prefix = (string) config('database.connections.' . config('database.default', 'mysql') . '.prefix', 'fa_');
        return ($prefix === '' ? 'fa_' : $prefix) . 'admin';
    }

    /**
     * 主体名称
     * @return string
     */
    protected function subjectTitle(): string
    {
        return (string) ($this->profile['subject']['title'] ?? '主体');
    }
}

PHP;
        return str_replace(
            ['__NAME__', '__TITLE__', '__BIND_TABLE__'],
            [$app, $title, (string) ($profile['auth']['admin_subject_table'] ?? '')],
            $php
        );
    }
}
