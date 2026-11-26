<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 敏感词库控制器（列表 / 表单 / 批量导入）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\admin\controller;

use app\common\attribute\AuthNode;
use app\common\base\BaseAdminController;
use app\common\exception\ApiException;
use app\common\model\SensitiveWord as SensitiveWordModel;
use app\common\service\ConfigService;
use app\common\service\SensitiveService;
use think\facade\Db;
use think\Response;

/**
 * 敏感词库
 * 处理模式：系统设置 - 安全设置的 sensitive_mode（block / replace）
 */
class Sensitive extends BaseAdminController
{
    /**
     * 敏感词列表
     * @return Response
     */
    #[AuthNode(title: '敏感词库', module: '系统管理', menu: true)]
    public function index(): Response
    {
        if (!$this->request->isAjax()) {
            return $this->page('sensitive/index', [
                'page_title' => '敏感词库',
                'mode'       => SensitiveService::mode(),
            ]);
        }

        [$page, $limit] = $this->pageParam();
        $query = SensitiveWordModel::where('1=1');

        $keyword = trim((string) $this->request->param('keyword', ''));
        if ($keyword !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $keyword) . '%';
            $query->where('word', 'like', $like);
        }
        $status = $this->request->param('status', '');
        if ($status !== '' && $status !== null) {
            $query->where('status', '=', (int) $status);
        }

        $count  = $query->count();
        $list   = $query->order('id desc')->page($page, $limit)->select()->toArray();
        $global = trim((string) ConfigService::get('sensitive_replace', '***')) ?: '***';
        foreach ($list as &$row) {
            $row['replace_text'] = trim((string) $row['replace_with']) !== ''
                ? (string) $row['replace_with']
                : $global . '（默认）';
            $row['create_text']  = (int) $row['create_time'] > 0 ? fa_time($row['create_time']) : '';
        }
        unset($row);

        return $this->table($list, $count);
    }

    /**
     * 新增敏感词
     * @return Response
     */
    #[AuthNode(title: '新增敏感词', module: '系统管理')]
    public function add(): Response
    {
        if (!$this->request->isPost()) {
            return $this->page('sensitive/form', [
                'page_title' => '新增敏感词',
                'form_url'   => '/admin/sensitive/add',
                'row'        => ['id' => 0, 'word' => '', 'replace_with' => '', 'status' => 1, 'create_time' => 0],
            ]);
        }

        SensitiveWordModel::create($this->formData());
        SensitiveService::clearCache();

        return $this->success([], '敏感词已添加');
    }

    /**
     * 编辑敏感词
     * @return Response
     */
    #[AuthNode(title: '编辑敏感词', module: '系统管理')]
    public function edit(): Response
    {
        $id  = (int) $this->request->param('id', 0);
        $row = SensitiveWordModel::find($id);
        if ($row === null) {
            return $this->error('敏感词不存在');
        }

        if (!$this->request->isPost()) {
            return $this->page('sensitive/form', [
                'page_title' => '编辑敏感词',
                'form_url'   => '/admin/sensitive/edit',
                'row'        => $row->toArray(),
            ]);
        }

        $row->save($this->formData($id));
        SensitiveService::clearCache();

        return $this->success([], '敏感词已保存');
    }

    /**
     * 删除敏感词
     * @return Response
     */
    #[AuthNode(title: '删除敏感词', module: '系统管理')]
    public function delete(): Response
    {
        $ids = $this->parseIds();
        if ($ids === []) {
            return $this->error('请选择要删除的敏感词');
        }
        $count = SensitiveWordModel::whereIn('id', $ids)->delete();
        SensitiveService::clearCache();

        return $this->success(['count' => $count], '已删除 ' . $count . ' 条敏感词');
    }

    /**
     * 启用/停用
     * @return Response
     */
    #[AuthNode(title: '修改状态', module: '系统管理')]
    public function status(): Response
    {
        $id     = (int) $this->request->param('id', 0);
        $status = (int) $this->request->param('status', 0) === 1 ? 1 : 0;
        $row    = SensitiveWordModel::find($id);
        if ($row === null) {
            return $this->error('敏感词不存在');
        }
        $row->save(['status' => $status]);
        SensitiveService::clearCache();

        return $this->success([], $status === 1 ? '已启用' : '已停用');
    }

    /**
     * 批量导入（每行一个词，支持「词,替换文本」格式）
     * @return Response
     */
    #[AuthNode(title: '批量导入', module: '系统管理')]
    public function import(): Response
    {
        if (!$this->request->isPost()) {
            return $this->page('sensitive/import', ['page_title' => '批量导入敏感词']);
        }

        $content = (string) $this->request->param('words', '');
        $default = mb_substr(trim((string) $this->request->param('replace_with', '')), 0, 50);
        $lines   = preg_split('/\r\n|\r|\n/', $content) ?: [];

        $rows  = [];
        $skip  = 0;
        foreach ($lines as $line) {
            $line = trim((string) $line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $parts = array_map('trim', explode(',', $line, 2));
            $word  = (string) ($parts[0] ?? '');
            if ($word === '' || mb_strlen($word) > 100) {
                $skip++;
                continue;
            }
            $rows[$word] = mb_substr((string) ($parts[1] ?? $default), 0, 50);
        }
        if ($rows === []) {
            throw new ApiException(1, '没有解析到有效词语，请每行输入一个敏感词');
        }

        // 已存在的词直接跳过（词库有唯一索引）
        $exists = [];
        foreach (array_chunk(array_keys($rows), 500) as $chunk) {
            $exists = array_merge($exists, SensitiveWordModel::whereIn('word', $chunk)->column('word'));
        }

        $now    = time();
        $insert = [];
        foreach ($rows as $word => $replace) {
            if (in_array($word, $exists, true)) {
                continue;
            }
            $insert[] = [
                'word'         => $word,
                'replace_with' => $replace,
                'status'       => 1,
                'create_time'  => $now,
                'update_time'  => $now,
            ];
        }
        $inserted = 0;
        foreach (array_chunk($insert, 500) as $chunk) {
            Db::name('sensitive_word')->insertAll($chunk);
            $inserted += count($chunk);
        }

        SensitiveService::clearCache();

        return $this->success(
            ['total' => count($rows), 'inserted' => $inserted, 'exists' => count($rows) - $inserted, 'invalid' => $skip],
            '导入完成：新增 ' . $inserted . ' 条，已存在 ' . (count($rows) - $inserted) . ' 条'
        );
    }

    /**
     * 表单数据校验与归一化
     * @param int $excludeId 编辑时排除自身
     * @return array
     */
    protected function formData(int $excludeId = 0): array
    {
        $data = $this->only(['word', 'replace_with', 'status']);

        $word = trim((string) ($data['word'] ?? ''));
        if ($word === '' || mb_strlen($word) > 100) {
            throw new ApiException(1, '请输入 1-100 个字符的敏感词');
        }
        $exists = SensitiveWordModel::where('word', '=', $word)
            ->where('id', '<>', $excludeId)
            ->count();
        if ($exists > 0) {
            throw new ApiException(1, '该敏感词已存在');
        }

        return [
            'word'         => $word,
            'replace_with' => mb_substr(trim((string) ($data['replace_with'] ?? '')), 0, 50),
            'status'       => (int) ($data['status'] ?? 0) === 1 ? 1 : 0,
        ];
    }
}