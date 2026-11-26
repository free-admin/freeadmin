<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 数据字典服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\exception\ApiException;
use app\common\model\DictItem;
use app\common\model\DictType;
use think\facade\Cache;
use think\facade\Db;

/**
 * 数据字典服务
 * 缓存键：dict_{code}（永久缓存，修改后清除）
 * 输出结构：[{label,value,css_class}]
 */
class DictService
{
    /** 单次请求内存缓存 */
    protected static array $mem = [];

    /**
     * 按类型标识取字典项
     * @param string $code
     * @return array<int,array{label:string,value:string,css_class:string}>
     */
    public static function get(string $code): array
    {
        if ($code === '') {
            return [];
        }
        if (isset(self::$mem[$code])) {
            return self::$mem[$code];
        }

        $key  = 'fa_dict_' . $code;
        $data = Cache::get($key);
        if (!is_array($data)) {
            $type = DictType::where('code', '=', $code)->find();
            $data = [];
            if ($type !== null && (int) $type['status'] === 1) {
                $rows = DictItem::where('type_id', '=', (int) $type['id'])
                    ->where('status', '=', 1)
                    ->order('sort asc, id asc')
                    ->field('label,value,css_class')
                    ->select()
                    ->toArray();
                foreach ($rows as $row) {
                    $data[] = [
                        'label'     => (string) $row['label'],
                        'value'     => (string) $row['value'],
                        'css_class' => (string) ($row['css_class'] ?: 'layui-bg-blue'),
                    ];
                }
            }
            Cache::set($key, $data, 0);
        }
        return self::$mem[$code] = $data;
    }

    /**
     * 取字典项的值集合（用于后端 in 校验）
     * @param string $code
     * @return array<int,string>
     */
    public static function values(string $code): array
    {
        return array_column(self::get($code), 'value');
    }

    /**
     * 值转标签（找不到返回原值）
     * @param string $code
     * @param mixed  $value
     * @return string
     */
    public static function label(string $code, mixed $value): string
    {
        foreach (self::get($code) as $item) {
            if ((string) $item['value'] === (string) $value) {
                return $item['label'];
            }
        }
        return (string) $value;
    }

    /**
     * 全部字典类型（含字典项数量）
     * @param array $where
     * @return array
     */
    public static function types(array $where = []): array
    {
        $rows = DictType::where($where)->order('id desc')->select()->toArray();
        foreach ($rows as &$row) {
            $row['item_count'] = DictItem::where('type_id', '=', (int) $row['id'])->count();
        }
        unset($row);
        return $rows;
    }

    /**
     * 新增/编辑字典类型
     * @param array $data
     * @param int   $id
     * @return int
     */
    public static function saveType(array $data, int $id = 0): int
    {
        $code = (string) ($data['code'] ?? '');
        if ($code === '') {
            throw new ApiException(1, '字典标识不能为空');
        }
        $exists = DictType::where('code', '=', $code);
        if ($id > 0) {
            $exists->where('id', '<>', $id);
        }
        if ($exists->count() > 0) {
            throw new ApiException(1, '字典标识已存在：' . $code);
        }

        if ($id > 0) {
            $row = DictType::find($id);
            if ($row === null) {
                throw new ApiException(1, '字典类型不存在');
            }
            $old = (string) $row['code'];
            $row->save($data);
            self::clearCache($old);
        } else {
            DictType::create($data);
        }
        self::clearCache($code);
        return $id > 0 ? $id : (int) DictType::where('code', '=', $code)->value('id');
    }

    /**
     * 删除字典类型（级联删除字典项）
     * @param int $id
     * @return void
     */
    public static function removeType(int $id): void
    {
        $row = DictType::find($id);
        if ($row === null) {
            throw new ApiException(1, '字典类型不存在');
        }
        $code = (string) $row['code'];
        Db::transaction(function () use ($row, $id) {
            DictItem::where('type_id', '=', $id)->delete(true);
            $row->delete();
        });
        self::clearCache($code);
    }

    /**
     * 新增/编辑字典项
     * @param array $data
     * @param int   $id
     * @return int
     */
    public static function saveItem(array $data, int $id = 0): int
    {
        $typeId = (int) ($data['type_id'] ?? 0);
        if (DictType::find($typeId) === null) {
            throw new ApiException(1, '所属字典类型不存在');
        }
        $code = (string) DictType::where('id', '=', $typeId)->value('code');

        if ($id > 0) {
            $row = DictItem::find($id);
            if ($row === null) {
                throw new ApiException(1, '字典项不存在');
            }
            $row->save($data);
        } else {
            $new = DictItem::create($data);
            $id  = (int) $new['id'];
        }
        self::clearCache($code);
        return $id;
    }

    /**
     * 删除字典项
     * @param array<int> $ids
     * @return int
     */
    public static function removeItem(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }
        $codes = DictType::whereIn('id', DictItem::whereIn('id', $ids)->column('type_id'))->column('code');
        $count = DictItem::whereIn('id', $ids)->delete(true);
        foreach ($codes as $code) {
            self::clearCache((string) $code);
        }
        return $count;
    }

    /**
     * 字典项排序
     * @param array $items [{id,sort}]
     * @return int 实际更新条数
     */
    public static function sortItems(array $items): int
    {
        $typeIds = [];
        $count   = 0;
        foreach ($items as $item) {
            $itemId = (int) ($item['id'] ?? 0);
            $row    = $itemId > 0 ? DictItem::find($itemId) : null;
            if ($row === null) {
                continue;
            }
            $row->save(['sort' => (int) ($item['sort'] ?? 0)]);
            $typeIds[] = (int) $row['type_id'];
            $count++;
        }
        foreach (DictType::whereIn('id', array_unique($typeIds))->column('code') as $code) {
            self::clearCache((string) $code);
        }

        return $count;
    }

    /**
     * 清除字典缓存
     * @param string $code 空表示清除全部
     * @return void
     */
    public static function clearCache(string $code = ''): void
    {
        self::$mem = [];
        if ($code === '') {
            foreach (DictType::column('code') as $item) {
                Cache::delete('fa_dict_' . (string) $item);
            }
            return;
        }
        Cache::delete('fa_dict_' . $code);
    }
}
