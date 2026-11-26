<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 数据备份控制器（列表 / 创建 / 下载 / 还原 / 删除）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\model\Admin;
use app\common\model\Backup as BackupModel;
use app\common\service\BackupService;
use think\Response;

/**
 * 数据备份
 * 文件存放在 runtime/backup，下载与还原均需数据备份节点权限
 */
class Backup extends BaseAdminController
{
    /**
     * 备份列表
     * @return Response
     */
    #[AuthNode(title: '数据备份', module: '系统管理', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('backup/index', ['page_title' => '数据备份']);
        }

        // 自动补录磁盘上已存在但数据库缺失的备份文件
        try {
            BackupService::sync();
        } catch (\Throwable) {
            // 目录不可写等异常不影响列表读取
        }

        [$page, $limit] = $this->pageParam();
        $query = BackupModel::where('1=1');

        $keyword = trim((string) $this->request->param('keyword', ''));
        if ($keyword !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $keyword) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('filename', 'like', $like)->whereOr('remark', 'like', $like);
            });
        }

        $count = $query->count();
        $list  = $query->order('id desc')->page($page, $limit)->select()->toArray();

        $adminIds   = array_values(array_unique(array_filter(array_map('intval', array_column($list, 'admin_id')))));
        $adminNames = $adminIds === [] ? [] : Admin::whereIn('id', $adminIds)->column('nickname', 'id');
        foreach ($list as &$row) {
            $row['size_text']   = BackupService::formatSize((int) $row['size']);
            $row['create_text'] = (int) $row['create_time'] > 0 ? fa_time($row['create_time']) : '';
            $row['admin_name']  = (string) ($adminNames[(int) $row['admin_id']] ?? ((int) $row['admin_id'] > 0 ? '管理员#' . $row['admin_id'] : '系统'));
            $row['filename']    = (string) $row['filename'];
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 创建备份
     * @return Response
     */
    #[AuthNode(title: '创建备份', module: '系统管理')]
    public function create(): Response
    {
        if (!$this->request->isPost()) {
            return $this->error('请求方式错误');
        }

        $remark = mb_substr(trim((string) $this->request->param('remark', '')), 0, 255);
        try {
            $result = BackupService::create($remark, $this->adminId());
        } catch (\Throwable $e) {
            return $this->error($e->getMessage());
        }

        return $this->success(
            $result,
            '备份完成：' . $result['tables'] . ' 张表 / ' . BackupService::formatSize((int) $result['size'])
        );
    }

    /**
     * 下载备份文件
     * @return Response
     */
    #[AuthNode(title: '下载备份', module: '系统管理')]
    public function download(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = BackupModel::find($id);
        if ($row === null) {
            return $this->error('备份记录不存在');
        }
        try {
            $path = BackupService::pathOf((string) $row['filename']);
        } catch (\Throwable $e) {
            return $this->error($e->getMessage());
        }
        if (!is_file($path)) {
            return $this->error('备份文件不存在，可能已被删除');
        }

        return download($path, (string) $row['filename']);
    }

    /**
     * 还原备份
     * @return Response
     */
    #[AuthNode(title: '还原备份', module: '系统管理')]
    public function restore(): Response
    {
        if (!$this->request->isPost()) {
            return $this->error('请求方式错误');
        }

        $id = (int) $this->request->param('id', 0);
        try {
            $result = BackupService::restore($id);
        } catch (\Throwable $e) {
            return $this->error($e->getMessage());
        }

        return $this->success(
            $result,
            '还原完成：执行 ' . $result['statements'] . ' 条语句（' . BackupService::formatSize((int) $result['size']) . '）'
        );
    }

    /**
     * 删除备份（记录 + 文件）
     * @return Response
     */
    #[AuthNode(title: '删除备份', module: '系统管理')]
    public function delete(): Response
    {
        $ids = $this->parseIds();
        if ($ids === []) {
            return $this->error('请选择要删除的备份');
        }

        $count  = 0;
        $errors = [];
        foreach ($ids as $id) {
            try {
                BackupService::delete($id);
                $count++;
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }
        if ($count === 0 && $errors !== []) {
            return $this->error($errors[0]);
        }

        return $this->success(['count' => $count], '已删除 ' . $count . ' 个备份');
    }
}