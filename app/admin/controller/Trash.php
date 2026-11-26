<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 数据回收站控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\model\Trash as TrashModel;
use app\common\service\TrashService;
use think\Response;

/**
 * 回收站
 * 只处理 fa_trash 登记的软删除快照，还原前校验目标表白名单
 */
class Trash extends BaseAdminController
{
    /**
     * 回收站列表
     * @return Response
     */
    #[AuthNode(title: '回收站', module: '系统管理', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('trash/index', [
                'page_title' => '回收站',
                'tables'     => TrashService::tables(),
            ]);
        }
        [$page, $limit] = $this->pageParam();
        $table    = trim((string) $this->request->param('table_name', ''));
        $app      = trim((string) $this->request->param('app', ''));
        $restored = $this->request->param('is_restored', '');
        $keyword  = trim((string) $this->request->param('keyword', ''));

        $query = TrashModel::order('id desc');
        if ($table !== '') {
            $query->where('table_name', '=', TrashService::safeTable($table));
        }
        if ($app !== '') {
            $query->where('app', '=', $app);
        }
        if ($restored !== '' && $restored !== null) {
            $query->where('is_restored', '=', (int) $restored);
        }
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('admin_name', 'like', '%' . $keyword . '%')
                    ->whereOr('pk', 'like', '%' . $keyword . '%');
            });
        }

        $count = $query->count();
        $list  = $query->page($page, $limit)->select()->toArray();
        foreach ($list as &$row) {
            $row['summary']       = TrashService::summary((array) $row['data']);
            $row['restored_text'] = (int) $row['is_restored'] === 1 ? '已还原' : '待还原';
            $row['create_text']   = fa_time($row['create_time']);
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 快照详情
     * @return Response
     */
    #[AuthNode(title: '回收站详情', module: '系统管理')]
    public function detail(): Response
    {
        $row = TrashModel::find((int) $this->request->param('id', 0));
        if ($row === null) {
            return $this->error('记录不存在');
        }

        return $this->success([
            'id'          => (int) $row['id'],
            'table_name'  => (string) $row['table_name'],
            'pk'          => (string) $row['pk'],
            'admin_name'  => (string) $row['admin_name'],
            'data'        => (array) $row['data'],
            'create_text' => fa_time($row['create_time']),
        ]);
    }

    /**
     * 还原数据
     * @return Response
     */
    #[AuthNode(title: '还原数据', module: '系统管理')]
    public function restore(): Response
    {
        $id = (int) $this->request->param('id', 0);
        if ($id <= 0) {
            return $this->error('请选择要还原的记录');
        }
        if (!TrashService::restore($id)) {
            return $this->error('还原失败，目标数据可能已存在或表不在白名单');
        }

        return $this->success([], '已还原');
    }

    /**
     * 彻底删除快照（不可恢复）
     * @return Response
     */
    #[AuthNode(title: '彻底删除', module: '系统管理')]
    public function delete(): Response
    {
        $ids = $this->parseIds();
        if ($ids === []) {
            return $this->error('请选择要删除的记录');
        }
        $count = 0;
        foreach ($ids as $id) {
            if (TrashService::destroy((int) $id)) {
                $count++;
            }
        }

        return $this->success(['count' => $count], '已彻底删除 ' . $count . ' 条');
    }

    /**
     * 清空指定数据表的回收记录
     * @return Response
     */
    #[AuthNode(title: '清空回收站', module: '系统管理')]
    public function clear(): Response
    {
        $table = trim((string) $this->request->param('table_name', ''));
        if ($table === '') {
            return $this->error('请指定数据表');
        }
        $count = TrashService::clear($table);

        return $this->success(['count' => $count], '已清理 ' . $count . ' 条回收记录');
    }
}
