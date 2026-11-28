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
        if (!$this->request->isPost()) {
            return $this->page('menu/add', [
                'page_title' => '新增菜单',
                'parents'    => $this->parentOptions(),
                'apps'       => GeneratedAppService::adminApps(),
                'nodes'      => $this->nodeOptions(),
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
        $id  = (int) $this->request->param('id', 0);
        $row = MenuModel::find($id);
        if ($row === null) {
            return $this->error('菜单不存在');
        }
        if (!$this->request->isPost()) {
            return $this->page('menu/edit', [
                'page_title' => '编辑菜单',
                'row'        => $row->toArray(),
                'parents'    => $this->parentOptions($id),
                'apps'       => GeneratedAppService::adminApps(),
                'nodes'      => $this->nodeOptions(),
            ]);
        }

        $data = $this->only(self::FORM_FIELDS);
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
        $id = (int) $this->request->param('id', 0);
        if ($id <= 0) {
            return $this->error('请选择要删除的菜单');
        }
        $count = MenuService::remove($id);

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
        $count = MenuService::sort($items);
        if ($count === 0) {
            return $this->error('没有可保存的排序数据');
        }

        return $this->success(['count' => $count], '排序已保存');
    }

    /**
     * 上级菜单下拉数据（编辑时排除自身及子孙）
     * @param int $excludeId
     * @return array
     */
    protected function parentOptions(int $excludeId = 0): array
    {
        $rows = MenuModel::where('status', '=', 1)->order('sort desc,id asc')->field('id,pid,title')->select()->toArray();
        if ($excludeId > 0) {
            $remove = Tree::childrenIds($rows, $excludeId);
            $rows   = array_values(array_filter($rows, fn($r) => !in_array((int) $r['id'], $remove, true)));
        }

        $tree = Tree::list2tree($rows);
        $list = [['id' => 0, 'name' => '顶级菜单', 'level' => 0]];

        return array_merge($list, Tree::tree2select($tree, 'title'));
    }

    /**
     * 可用权限节点下拉数据（仅后台体系应用的节点）
     * @return array
     */
    protected function nodeOptions(): array
    {
        $apps = array_column(GeneratedAppService::adminApps(), 'name');
        $out  = [];
        foreach (NodeService::nodeList() as $row) {
            if (!in_array((string) $row['app'], $apps, true)) {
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
