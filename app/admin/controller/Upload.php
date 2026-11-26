<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 附件管理控制器
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\exception\ApiException;
use app\common\model\Upload as UploadModel;
use app\common\service\StorageService;
use app\common\service\TrashService;
use app\common\service\UploadService;
use think\Response;

/**
 * 附件管理
 * 上传：index（列表页）/ upload（真正上传）/ remove（删除）/ chooser（弹窗选择器）
 * 三重校验在 UploadService 内完成，控制器只做参数整理与归属控制
 */
class Upload extends BaseAdminController
{
    /**
     * 允许的排序字段
     */
    protected const SORT_FIELDS = ['id', 'size', 'create_time', 'ext'];

    /**
     * 附件列表
     * @return Response
     */
    #[AuthNode(title: '附件管理', module: '系统管理', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('upload/index', [
                'page_title' => '附件管理',
                'image_ext'  => implode(',', UploadService::allowExt('image')),
                'file_ext'   => implode(',', UploadService::allowExt('file')),
                'max_size'   => (int) \think\facade\Config::get('freeadmin.upload.max_size', 10485760),
                'storage_text' => StorageService::nameText(),
            ]);
        }

        return $this->tableList();
    }

    /**
     * 上传文件（FA.upload / layui upload 统一入口）
     * @return Response
     */
    #[AuthNode(title: '文件上传', module: '系统管理')]
    public function upload(): Response
    {
        $type   = $this->request->param('type', 'image') === 'file' ? 'file' : 'image';
        $module = trim((string) $this->request->param('module', 'default'));
        $module = $module === '' ? 'default' : $module;
        $field  = (string) $this->request->param('fieldName', 'file');
        if ($field === '') {
            $field = 'file';
        }

        $file = $this->request->file($field);
        if ($file === null) {
            $file = $this->request->file('file');
        }
        if ($file === null) {
            return $this->error('请选择要上传的文件');
        }

        $result = UploadService::save($file, $this->appName, $module, $type);
        $result['size_text'] = $this->humanSize((int) $result['size']);

        return $this->success($result, '上传成功');
    }

    /**
     * 删除附件（记录 + 物理文件）
     * @return Response
     */
    #[AuthNode(title: '删除附件', module: '系统管理')]
    public function remove(): Response
    {
        $ids = $this->parseIds();
        if ($ids === []) {
            return $this->error('请选择要删除的附件');
        }
        $count = 0;
        foreach ($ids as $id) {
            $row = UploadModel::find((int) $id);
            if ($row === null) {
                continue;
            }
            if (!$this->isSuper() && (int) $row['admin_id'] !== $this->adminId()) {
                throw new ApiException(403, '无权删除他人上传的文件');
            }
            // upload 表无软删除（删除即物理删），先取路径再由回收站落快照并删除记录，最后按原存储驱动删文件
            $path    = (string) $row['path'];
            $storage = (string) ($row['storage'] ?? 'local');
            TrashService::delete(fa_table_name('upload'), $row, (int) $id, $this->appName);
            UploadService::remove(0, $path, false, $storage);
            $count++;
        }

        return $this->success(['count' => $count], '已删除 ' . $count . ' 个附件');
    }

    /**
     * 附件选择器弹窗（富文本/单图/多图共用）
     * @return Response
     */
    #[AuthNode(title: '附件选择器', module: '系统管理')]
    public function chooser(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('upload/chooser', [
                'page_title' => '选择附件',
                'mime'       => $this->request->param('mime', 'image'),
                'multiple'   => $this->request->param('multiple', 0) ? 1 : 0,
                'module'     => trim((string) $this->request->param('module', 'default')),
            ]);
        }

        return $this->tableList();
    }

    /**
     * 列表数据（index / chooser 共用）
     * @return Response
     */
    protected function tableList(): Response
    {
        [$page, $limit]  = $this->pageParam();
        $order           = $this->request->param('order', 'desc');
        $sort            = (string) $this->request->param('sort', 'id');
        if (!in_array($sort, self::SORT_FIELDS, true)) {
            $sort = 'id';
        }
        $order = strtolower($order) === 'asc' ? 'asc' : 'desc';

        $query = UploadModel::where('1=1');
        $app   = trim((string) $this->request->param('app', ''));
        if ($app !== '') {
            $query->where('app', '=', $app);
        }
        $module = trim((string) $this->request->param('module', ''));
        if ($module !== '') {
            $query->where('module', '=', $module);
        }
        $ext = trim((string) $this->request->param('ext', ''));
        if ($ext !== '') {
            $query->where('ext', '=', strtolower(ltrim($ext, '.')));
        }
        $mime = trim((string) $this->request->param('mime', ''));
        if ($mime === 'image') {
            $query->whereIn('ext', UploadService::allowExt('image'));
        }
        $keyword = trim((string) $this->request->param('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('origin_name', 'like', '%' . $keyword . '%')
                    ->whereOr('save_name', 'like', '%' . $keyword . '%');
            });
        }
        // 非超管只能看到自己的附件
        if (!$this->isSuper()) {
            $mine = $this->request->param('mine', '');
            if ((string) $mine === '1') {
                $query->where('admin_id', '=', $this->adminId());
            }
        }
        $start = trim((string) $this->request->param('create_time_start', ''));
        $end   = trim((string) $this->request->param('create_time_end', ''));
        if ($start !== '') {
            $query->where('create_time', '>=', strtotime($start));
        }
        if ($end !== '') {
            $query->where('create_time', '<=', strtotime($end . ' 23:59:59'));
        }

        $count = $query->count();
        $list  = $query->order($sort, $order)->page($page, $limit)->select()->toArray();
        foreach ($list as &$row) {
            $row['size_text']   = $this->humanSize((int) $row['size']);
            $row['create_text'] = fa_time($row['create_time']);
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 字节数人性化显示
     * @param int $size
     * @return string
     */
    protected function humanSize(int $size): string
    {
        if ($size <= 0) {
            return '0 B';
        }
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i     = 0;
        $value = (float) $size;
        while ($value >= 1024 && $i < count($units) - 1) {
            $value /= 1024;
            $i++;
        }

        return round($value, $i === 0 ? 0 : 2) . ' ' . $units[$i];
    }
}
