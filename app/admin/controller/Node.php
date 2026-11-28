<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 权限节点控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\admin\validate\NodeValidate;
use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\model\AuthNode as AuthNodeModel;
use app\common\model\RoleNode;
use app\common\service\GeneratedAppService;
use app\common\service\NodeService;
use app\common\service\TrashService;
use think\Response;

/**
 * 权限节点管理
 * 节点由 #[AuthNode] 注解扫描生成，后台只做标题/模块/状态维护与扫描同步
 */
class Node extends BaseAdminController
{
    /**
     * 节点列表
     * @return Response
     */
    #[AuthNode(title: '节点列表', module: '权限管理', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('node/index', [
                'page_title' => '权限节点',
                'apps'       => GeneratedAppService::adminApps(),
            ]);
        }
        [$page, $limit] = $this->pageParam();
        $app      = trim((string) $this->request->param('app', ''));
        $module   = trim((string) $this->request->param('module', ''));
        $keyword  = trim((string) $this->request->param('keyword', ''));
        $status   = $this->request->param('status', '');

        $query = AuthNodeModel::order('app asc,controller asc,id asc');
        if ($app !== '') {
            $query->where('app', '=', $app);
        }
        if ($module !== '') {
            $query->where('module', '=', $module);
        }
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('title', 'like', '%' . $keyword . '%')
                    ->whereOr('sign', 'like', '%' . $keyword . '%');
            });
        }
        if ($status !== '' && $status !== null) {
            $query->where('status', '=', (int) $status);
        }

        $count = $query->count();
        $list  = $query->page($page, $limit)->select()->toArray();
        foreach ($list as &$row) {
            $row['role_count'] = RoleNode::where('node_id', '=', (int) $row['id'])->count();
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 扫描并同步节点（freeadmin:node 的页面入口）
     * @return Response
     */
    #[AuthNode(title: '扫描节点', module: '权限管理')]
    public function scan(): Response
    {
        $app   = trim((string) $this->request->param('app', '*'));
        $clean = (int) $this->request->param('clean', 0) === 1;
        if ($clean) {
            // 强制重扫：先清空缓存，避免误判为“节点已失效”
            NodeService::clearCache();
        }
        $result = NodeService::scan($app === '' ? '*' : $app);
        $msg = sprintf(
            '扫描完成：新增 %d，更新 %d，重新启用 %d，失效 %d',
            (int) $result['add'],
            (int) $result['update'],
            (int) $result['enable'],
            (int) $result['disable']
        );
        if ((int) $result['skip'] > 0) {
            $msg .= sprintf('，跳过异常控制器 %d 个', (int) $result['skip']);
        }

        return $this->success($result, $msg);
    }

    /**
     * 编辑节点（仅标题、模块、状态）
     * @return Response
     */
    #[AuthNode(title: '编辑节点', module: '权限管理')]
    public function edit(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = AuthNodeModel::find($id);
        if ($row === null) {
            return $this->error('节点不存在');
        }
        if (!$this->request->isPost()) {
            return $this->page('node/edit', ['page_title' => '编辑节点', 'row' => $row->toArray()]);
        }

        $data = $this->only(['title', 'module', 'status']);
        $this->validate(NodeValidate::class, array_merge($data, ['id' => $id]), 'edit');
        $row->save([
            'title'  => (string) ($data['title'] ?? $row['title']),
            'module' => (string) ($data['module'] ?? $row['module']),
            'status' => isset($data['status']) ? (int) $data['status'] : (int) $row['status'],
        ]);
        NodeService::clearCache();

        return $this->success(['id' => $id], '保存成功');
    }

    /**
     * 删除节点（连带清理角色关联）
     * @return Response
     */
    #[AuthNode(title: '删除节点', module: '权限管理')]
    public function delete(): Response
    {
        $ids = $this->parseIds();
        if ($ids === []) {
            return $this->error('请选择要删除的节点');
        }
        $rows  = AuthNodeModel::whereIn('id', $ids)->select();
        $count = 0;
        $this->transaction(function () use ($rows, &$count) {
            foreach ($rows as $row) {
                RoleNode::where('node_id', '=', (int) $row['id'])->delete(true);
                TrashService::delete('auth_node', $row, (int) $row['id'], 'admin');
                $count++;
            }
        });
        NodeService::clearCache();

        return $this->success(['count' => $count], '已删除 ' . $count . ' 个节点');
    }

    /**
     * 修改节点状态
     * @return Response
     */
    #[AuthNode(title: '修改节点状态', module: '权限管理')]
    public function status(): Response
    {
        $ids    = $this->parseIds();
        $status = (int) $this->request->param('status', 0) === 1 ? 1 : 0;
        if ($ids === []) {
            return $this->error('请选择要操作的节点');
        }
        $updated = AuthNodeModel::whereIn('id', $ids)->update(['status' => $status, 'update_time' => time()]);
        NodeService::clearCache();

        return $this->success(['count' => $updated], $status === 1 ? '已启用' : '已禁用');
    }

    /**
     * 节点树（角色分配用）
     * @return Response
     */
    #[AuthNode(title: '节点树', module: '权限管理')]
    public function tree(): Response
    {
        $app = trim((string) $this->request->param('app', ''));

        return $this->success(NodeService::nodeTree($app));
    }
}
