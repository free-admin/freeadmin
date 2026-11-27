<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 数据字典控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\admin\validate\DictItemValidate;
use app\admin\validate\DictTypeValidate;
use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\model\DictItem;
use app\common\model\DictType;
use app\common\service\DictService;
use app\common\service\TrashService;
use think\App;
use think\Response;

/**
 * 数据字典
 * 左侧字典类型，右侧字典项；前端 FA.dict 通过 data 接口取数
 */
class Dict extends BaseAdminController
{
    /** @var DictType */
    protected DictType $model;

    public function __construct(App $app)
    {
        parent::__construct($app);
        $this->model = new DictType();
    }

    /**
     * 字典类型列表页 / 类型数据
     * @return Response
     */
    #[AuthNode(title: '数据字典', module: '系统管理', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('dict/index', ['page_title' => '数据字典']);
        }
        [$page, $limit] = $this->pageParam();
        $keyword = trim((string) $this->request->param('keyword', ''));
        $status  = $this->request->param('status', '');

        $query = DictType::order('id asc');
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', '%' . $keyword . '%')
                    ->whereOr('code', 'like', '%' . $keyword . '%');
            });
        }
        if ($status !== '' && $status !== null) {
            $query->where('status', '=', (int) $status);
        }
        $count = $query->count();
        $list  = $query->page($page, $limit)->select()->toArray();
        foreach ($list as &$row) {
            $row['item_count'] = DictItem::where('type_id', '=', (int) $row['id'])->count();
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 字典项列表（按类型）
     * @return Response
     */
    #[AuthNode(title: '字典项管理', module: '系统管理')]
    public function item(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('dict/item', [
                'page_title' => '字典项管理',
                'type'       => DictType::find((int) $this->request->param('type_id', 0))?->toArray() ?? [],
                'type_id'    => (int) $this->request->param('type_id', 0),
            ]);
        }
        [$page, $limit] = $this->pageParam();
        $typeId  = (int) $this->request->param('type_id', 0);
        $keyword = trim((string) $this->request->param('keyword', ''));

        $query = DictItem::where('type_id', '=', $typeId)->order('sort desc,id asc');
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('label', 'like', '%' . $keyword . '%')
                    ->whereOr('value', 'like', '%' . $keyword . '%');
            });
        }
        $count = $query->count();
        $list  = $query->page($page, $limit)->select()->toArray();

        return $this->table($list, $count);
    }

    /**
     * 字典数据接口（前端 FA.dict 调用，白名单免权限）
     * @return Response
     */
    #[AuthNode(title: '字典数据', module: '系统管理')]
    public function data(): Response
    {
        $codes = $this->request->param('codes', '');
        $codes = is_array($codes) ? $codes : array_filter(explode(',', (string) $codes));
        if (count($codes) > 20) {
            return $this->error('单次最多获取 20 个字典');
        }
        $data = [];
        foreach ($codes as $code) {
            $code = trim((string) $code);
            if ($code === '') {
                continue;
            }
            $data[$code] = DictService::get($code);
        }

        return $this->success($data);
    }

    /**
     * 新增字典类型
     * @return Response
     */
    #[AuthNode(title: '新增字典类型', module: '系统管理')]
    public function type_add(): Response
    {
        if (!$this->request->isPost()) {
            return $this->page('dict/type_add', ['page_title' => '新增字典类型']);
        }
        $data = $this->only(['name', 'code', 'remark', 'status']);
        $this->validate(DictTypeValidate::class, $data, 'add');
        $id = DictService::saveType($data, 0);

        return $this->success(['id' => $id], '新增成功');
    }

    /**
     * 编辑字典类型
     * @return Response
     */
    #[AuthNode(title: '编辑字典类型', module: '系统管理')]
    public function type_edit(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = DictType::find($id);
        if ($row === null) {
            return $this->error('字典类型不存在');
        }
        if (!$this->request->isPost()) {
            return $this->page('dict/type_edit', ['page_title' => '编辑字典类型', 'row' => $row->toArray()]);
        }

        $data = $this->only(['name', 'code', 'remark', 'status']);
        $this->validate(DictTypeValidate::class, array_merge($data, ['id' => $id]), 'edit');
        DictService::saveType($data, $id);

        return $this->success(['id' => $id], '保存成功');
    }

    /**
     * 删除字典类型（连带字典项）
     * @return Response
     */
    #[AuthNode(title: '删除字典类型', module: '系统管理')]
    public function type_delete(): Response
    {
        $ids = $this->parseIds();
        if ($ids === []) {
            return $this->error('请选择要删除的字典类型');
        }
        foreach ($ids as $id) {
            DictService::removeType((int) $id);
        }

        return $this->success(['count' => count($ids)], '已删除');
    }

    /**
     * 新增字典项
     * @return Response
     */
    #[AuthNode(title: '新增字典项', module: '系统管理')]
    public function item_add(): Response
    {
        if (!$this->request->isPost()) {
            return $this->page('dict/item_add', [
                'page_title' => '新增字典项',
                'type_id'    => (int) $this->request->param('type_id', 0),
            ]);
        }
        $data = $this->only(['type_id', 'label', 'value', 'css_class', 'sort', 'status']);
        $this->validate(DictItemValidate::class, $data, 'add');
        $id = DictService::saveItem($data, 0);

        return $this->success(['id' => $id], '新增成功');
    }

    /**
     * 编辑字典项
     * @return Response
     */
    #[AuthNode(title: '编辑字典项', module: '系统管理')]
    public function item_edit(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = DictItem::find($id);
        if ($row === null) {
            return $this->error('字典项不存在');
        }
        if (!$this->request->isPost()) {
            return $this->page('dict/item_edit', ['page_title' => '编辑字典项', 'row' => $row->toArray()]);
        }

        $data = $this->only(['type_id', 'label', 'value', 'css_class', 'sort', 'status']);
        $this->validate(DictItemValidate::class, array_merge($data, ['id' => $id]), 'edit');
        DictService::saveItem($data, $id);

        return $this->success(['id' => $id], '保存成功');
    }

    /**
     * 删除字典项
     * @return Response
     */
    #[AuthNode(title: '删除字典项', module: '系统管理')]
    public function item_delete(): Response
    {
        $ids = $this->parseIds();
        if ($ids === []) {
            return $this->error('请选择要删除的字典项');
        }
        $count = DictService::removeItem($ids);

        return $this->success(['count' => $count], '已删除 ' . $count . ' 项');
    }

    /**
     * 字典项排序
     * @return Response
     */
    #[AuthNode(title: '字典项排序', module: '系统管理')]
    public function item_sort(): Response
    {
        $items = $this->request->param('items', []);
        if (is_string($items)) {
            $items = json_decode($items, true) ?: [];
        }
        if (!is_array($items) || $items === []) {
            return $this->error('排序数据为空');
        }
        $count = DictService::sortItems($items);
        if ($count === 0) {
            return $this->error('没有可保存的排序数据');
        }

        return $this->success(['count' => $count], '排序已保存');
    }

    /**
     * 字典类型下拉（供其它页面选择）
     * @return Response
     */
    #[AuthNode(title: '字典类型下拉', module: '系统管理')]
    public function types(): Response
    {
        return $this->success(DictService::types());
    }
}
