<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 菜单管理控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\admin\validate\MenuValidate;
use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\library\Tree;
use app\common\model\Menu as MenuModel;
use app\common\service\GeneratedAppService;
use app\common\service\MenuService;
use app\common\service\NodeService;
use think\App;
use think\facade\Db;
use think\Response;

/**
 * 菜单管理
 * 菜单与权限节点绑定：type=1 的菜单必须绑定已存在的 node_sign
 */
class Menu extends BaseAdminController
{
    /** @var MenuModel */
    protected MenuModel $model;

    /** 表单可提交字段 */
    protected const FORM_FIELDS = ['pid', 'app', 'type', 'title', 'icon', 'url', 'node_sign', 'sort', 'status', 'target'];

    /**
     * 构造函数
     * @param App $app
     */
    public function __construct(App $app)
    {
        parent::__construct($app);
        $this->model = new MenuModel();
    }

    /**
     * 菜单列表（树形表格，一次返回全部）
     * @return Response
     */
    #[AuthNode(title: '菜单列表', module: '权限管理', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('menu/index', [
                'page_title' => '菜单管理',
                'apps'       => GeneratedAppService::adminApps(),
            ]);
        }
        $where  = [];
        $app    = trim((string) $this->request->param('app', ''));
        $title  = trim((string) $this->request->param('title', ''));
        $status = $this->request->param('status', '');
        if ($app !== '') {
            $where['app'] = $app;
        }
        if ($title !== '') {
            $where['title'] = $title;
        }
        if ($status !== '' && $status !== null) {
            $where['status'] = (int) $status;
        }

        $list = MenuService::listTree($where);

        return $this->table($list, count($list));
    }

    /**
     * 新增菜单
     * @return Response
     */
    #[AuthNode(title: '新增菜单', module: '权限管理')]
    public function add(): Response
    {
        $app = trim((string) $this->request->param('app', ''));
        if (!$this->request->isPost()) {
            return $this->page('menu/add', [
                'page_title'  => '新增菜单',
                'parents'     => $this->parentOptions(0, $app),
                'apps'        => GeneratedAppService::adminApps(),
                'current_app' => $app,
                'nodes'       => $this->nodeOptions($app),
            ]);
        }
        $data = $this->only(self::FORM_FIELDS);
        $this->validate(MenuValidate::class, $data, 'add');
        $id = MenuService::save($data, 0);

        return $this->success(['id' => $id], '新增成功');
    }

    /**
     * 编辑菜单
     * @return Response
     */
    #[AuthNode(title: '编辑菜单', module: '权限管理')]
    public function edit(): Response
    {
        $id    = (int) $this->request->param('id', 0);
        $app   = trim((string) $this->request->param('app', ''));
        $found = MenuService::locate($id, $app);
        if ($found === []) {
            return $this->error('菜单不存在');
        }
        $row = (array) $found['row'];
        if (!$this->request->isPost()) {
            return $this->page('menu/edit', [
                'page_title'  => '编辑菜单',
                'row'         => $row,
                'parents'     => $this->parentOptions($id, (string) $found['app']),
                'apps'        => GeneratedAppService::adminApps(),
                'current_app' => (string) $found['app'],
                'nodes'       => $this->nodeOptions((string) $found['app']),
            ]);
        }

        $data = $this->only(self::FORM_FIELDS);
        // 所属应用不允许切换（避免跨菜单表迁移），以实际数据源为准（表单 app 下拉已禁用不提交）
        $data['app'] = (string) $found['app'];
        $this->validate(MenuValidate::class, array_merge($data, ['id' => $id]), 'edit');
        if ((int) ($data['pid'] ?? 0) === $id) {
            return $this->error('上级菜单不能选择自己');
        }
        MenuService::save($data, $id);

        return $this->success(['id' => $id], '保存成功');
    }

    /**
     * 删除菜单（连带子菜单，写回收站）
     * @return Response
     */
    #[AuthNode(title: '删除菜单', module: '权限管理')]
    public function delete(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $app = trim((string) $this->request->param('app', ''));
        if ($id <= 0) {
            return $this->error('请选择要删除的菜单');
        }
        $count = MenuService::remove($id, $app);

        return $this->success(['count' => $count], '已删除 ' . $count . ' 个菜单');
    }

    /**
     * 批量保存排序
     * @return Response
     */
    #[AuthNode(title: '菜单排序', module: '权限管理')]
    public function sort(): Response
    {
        $items = $this->request->param('items', []);
        if (is_string($items)) {
            $items = json_decode($items, true) ?: [];
        }
        if (!is_array($items) || $items === []) {
            return $this->error('排序数据为空');
        }
        // 所属应用：列表筛选 app 随排序一起提交，避免应用菜单 id 与总后台 fa_menu 碰撞时改错表
        $where = $this->request->param('where', []);
        if (is_string($where)) {
            $where = json_decode($where, true) ?: [];
        }
        $app = is_array($where) ? trim((string) ($where['app'] ?? '')) : '';
        if ($app === '') {
            $app = trim((string) $this->request->param('app', ''));
        }
        $count = MenuService::sort($items, $app);
        if ($count === 0) {
            return $this->error('没有可保存的排序数据');
        }

        return $this->success(['count' => $count], '排序已保存');
    }

    /**
     * 上级菜单下拉数据（编辑时排除自身及子孙；独立应用只列应用自己的菜单）
     * @param int    $excludeId
     * @param string $app
     * @return array
     */
    protected function parentOptions(int $excludeId = 0, string $app = ''): array
    {
        $table = MenuService::menuTable($app);
        if ($table !== (string) (new MenuModel())->getTable()) {
            $rows = Db::table($table)->where('status', '=', 1)->order('sort desc,id asc')->field('id,pid,title')->select()->toArray();
        } else {
            $rows = MenuModel::where('status', '=', 1)->order('sort desc,id asc')->field('id,pid,title')->select()->toArray();
        }
        if ($excludeId > 0) {
            $remove = Tree::childrenIds($rows, $excludeId);
            $rows   = array_values(array_filter($rows, fn($r) => !in_array((int) $r['id'], $remove, true)));
        }

        $tree = Tree::list2tree($rows);
        $list = [['id' => 0, 'name' => '顶级菜单', 'level' => 0]];

        return array_merge($list, Tree::tree2select($tree, 'title'));
    }

    /**
     * 可用权限节点下拉数据（仅后台体系应用的节点；指定应用时只列该应用）
     * @param string $app
     * @return array
     */
    protected function nodeOptions(string $app = ''): array
    {
        $apps = array_column(GeneratedAppService::adminApps(), 'name');
        $out  = [];
        foreach (NodeService::nodeList() as $row) {
            if (!in_array((string) $row['app'], $apps, true)) {
                continue;
            }
            if ($app !== '' && (string) $row['app'] !== $app) {
                continue;
            }
            $out[] = [
                'sign'  => (string) $row['sign'],
                'title' => $row['app'] . ' / ' . $row['title'],
            ];
        }
        return $out;
    }
}
