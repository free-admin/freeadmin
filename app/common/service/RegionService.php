<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 省市区服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use app\common\library\Tree;
use app\common\model\Region;
use think\facade\Db;

/**
 * 省市区服务
 * 提供三级联动数据、区域维护与 CSV 批量导入
 * CSV 格式：code,name,parent_code[,sort]（首行可为表头，编码使用国标行政区划码）
 */
class RegionService
{
    /** 层级文案 */
    public const LEVELS = [1 => '省级', 2 => '市级', 3 => '区县级'];

    /**
     * 某区域的启用下级（三级联动接口）
     * @param int $pid
     * @return array
     */
    public static function children(int $pid): array
    {
        return Region::where('pid', '=', $pid)
            ->where('status', '=', 1)
            ->order('sort asc,id asc')
            ->field('id,pid,name,code,level')
            ->select()
            ->toArray();
    }

    /**
     * 上级下拉（仅省/市可选作父级）
     * @param int $excludeId 排除自身及下级
     * @return array
     */
    public static function parentOptions(int $excludeId = 0): array
    {
        $rows = Region::where('level', '<=', 2)->order('sort asc,id asc')->select()->toArray();
        if ($excludeId > 0) {
            $remove = Tree::childrenIds($rows, $excludeId);
            $rows   = array_values(array_filter($rows, fn($r) => !in_array((int) $r['id'], $remove, true)));
        }
        return array_merge(
            [['id' => 0, 'name' => '顶级（省级）', 'level' => 0]],
            Tree::tree2select(Tree::list2tree($rows), 'name')
        );
    }

    /**
     * 保存区域
     * @param array $data
     * @param int   $id
     * @return int
     */
    public static function save(array $data, int $id = 0): int
    {
        $name = trim((string) ($data['name'] ?? ''));
        $code = trim((string) ($data['code'] ?? ''));
        $pid  = (int) ($data['pid'] ?? 0);

        if ($name === '') {
            throw new ApiException(1, '请输入区域名称');
        }
        if (mb_strlen($name) > 50) {
            throw new ApiException(1, '区域名称不能超过 50 个字符');
        }
        if ($code === '' || mb_strlen($code) > 20) {
            throw new ApiException(1, '请输入 1-20 位区域编码');
        }
        $exists = Region::where('code', '=', $code)->where('id', '<>', $id)->count();
        if ($exists > 0) {
            throw new ApiException(1, '区域编码已存在');
        }

        $level = 1;
        if ($pid > 0) {
            $parent = Region::find($pid);
            if ($parent === null) {
                throw new ApiException(1, '上级区域不存在');
            }
            if ((int) $parent['level'] >= 3) {
                throw new ApiException(1, '区县级区域不能再添加下级');
            }
            if ($id > 0) {
                $rows = Region::field('id,pid')->select()->toArray();
                if (in_array($id, Tree::childrenIds($rows, $pid), true)) {
                    throw new ApiException(1, '上级区域不能选择自己或自己的下级');
                }
            }
            $level = (int) $parent['level'] + 1;
        }

        $sort = max(0, (int) ($data['sort'] ?? 0));
        // 新增且未指定排序时排到同级末尾（列表按 sort 升序）
        if ($id === 0 && $sort === 0) {
            $sort = (int) Region::where('pid', '=', $pid)->max('sort') + 10;
        }

        $payload = [
            'pid'    => $pid,
            'name'   => $name,
            'code'   => $code,
            'level'  => $level,
            'sort'   => $sort,
            'status' => (int) ($data['status'] ?? 1) === 1 ? 1 : 0,
        ];

        if ($id > 0) {
            $row = Region::find($id);
            if ($row === null) {
                throw new ApiException(1, '区域不存在');
            }
            $row->save($payload);
        } else {
            $row = Region::create($payload);
            $id  = (int) $row->id;
        }
        return $id;
    }

    /**
     * 删除区域（存在下级时拒绝）
     * @param int $id
     * @return void
     */
    public static function remove(int $id): void
    {
        $row = Region::find($id);
        if ($row === null) {
            throw new ApiException(1, '区域不存在');
        }
        if (Region::where('pid', '=', $id)->count() > 0) {
            throw new ApiException(1, '该区域存在下级，请先删除下级区域');
        }
        $row->delete();
    }

    /**
     * 导入 CSV（按 code 幂等：存在则更新，不存在则新增）
     * @param string $file      CSV 文件路径
     * @param bool   $truncate  导入前清空 fa_region
     * @return array{created:int,updated:int,skipped:int,total:int,errors:array}
     */
    public static function import(string $file, bool $truncate = false): array
    {
        if (!is_file($file) || !is_readable($file)) {
            throw new ApiException(1, '导入文件不存在或不可读');
        }

        [$rows, $errors] = self::parseCsv($file);
        if ($rows === []) {
            throw new ApiException(1, '未解析到有效数据，请检查 CSV 格式：code,name,parent_code[,sort]');
        }

        $existing = [];
        if (!$truncate) {
            foreach (Region::field('id,code,pid,level')->select()->toArray() as $row) {
                $existing[(string) $row['code']] = $row;
            }
        } else {
            Db::name('region')->where('id', '>', 0)->delete();
        }

        $created = 0;
        $updated = 0;
        $now     = time();
        $pending = $rows;

        // 逐层解析父子关系，直到没有新的可插入节点
        $progress = true;
        while ($pending !== [] && $progress) {
            $progress = false;
            foreach ($pending as $code => $item) {
                $parentCode = (string) $item['parent_code'];
                $pid        = 0;
                $level      = 1;
                if ($parentCode !== '' && $parentCode !== '0') {
                    if (!isset($existing[$parentCode])) {
                        continue;
                    }
                    $pid   = (int) $existing[$parentCode]['id'];
                    $level = (int) $existing[$parentCode]['level'] + 1;
                }
                if ($level > 3) {
                    $errors[] = $code . ' ' . $item['name'] . '：层级超过三级，已跳过';
                    unset($pending[$code]);
                    continue;
                }

                $data = [
                    'pid'         => $pid,
                    'name'        => $item['name'],
                    'code'        => $code,
                    'level'       => $level,
                    'sort'        => $item['sort'],
                    'status'      => 1,
                    'update_time' => $now,
                ];
                if (isset($existing[$code])) {
                    Db::name('region')->where('id', '=', (int) $existing[$code]['id'])->update($data);
                    $existing[$code]['pid']   = $pid;
                    $existing[$code]['level'] = $level;
                    $updated++;
                } else {
                    $data['create_time'] = $now;
                    $id = (int) Db::name('region')->insertGetId($data);
                    $existing[$code] = ['id' => $id, 'code' => $code, 'pid' => $pid, 'level' => $level];
                    $created++;
                }
                unset($pending[$code]);
                $progress = true;
            }
        }

        foreach (array_keys($pending) as $code) {
            $errors[] = '无法找到上级：' . $code;
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => count($errors),
            'total'   => count($rows),
            'errors'  => array_slice($errors, 0, 30),
        ];
    }

    /**
     * 解析 CSV
     * @param string $file
     * @return array{0:array<string,array>,1:array<string>} [code=>row, errors]
     */
    protected static function parseCsv(string $file): array
    {
        $handle = fopen($file, 'r');
        if ($handle === false) {
            throw new ApiException(1, '无法打开导入文件');
        }

        $rows   = [];
        $errors = [];
        $line   = 0;
        while (($cols = fgetcsv($handle)) !== false) {
            $line++;
            if ($cols === [] || $cols === [null]) {
                continue;
            }
            $cols = array_map(static fn($v) => trim((string) $v), $cols);
            if ($line === 1) {
                $cols[0] = ltrim($cols[0] ?? '', "\xEF\xBB\xBF");
                // 表头行：编码列不是纯数字时跳过
                if (!preg_match('/^\d+$/', $cols[0])) {
                    continue;
                }
            }
            $code = $cols[0] ?? '';
            $name = $cols[1] ?? '';
            if ($code === '' || $name === '') {
                $errors[] = '第 ' . $line . ' 行缺少编码或名称';
                continue;
            }
            if (isset($rows[$code])) {
                continue;
            }
            $rows[$code] = [
                'code'        => $code,
                'name'        => mb_substr($name, 0, 50),
                'parent_code' => $cols[2] ?? '',
                'sort'        => max(0, (int) ($cols[3] ?? 0)),
            ];
        }
        fclose($handle);

        return [$rows, $errors];
    }
}