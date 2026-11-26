<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 操作日志服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\model\AuthNode;
use app\common\model\Log;
use think\facade\Config;
use think\facade\Request;

/**
 * 操作日志服务
 * 设计：请求过程中只把日志放进内存缓冲，响应发送完成后（think event HttpEnd）
 * 由 HttpEndListener 调用 flush() 一次性批量入库，避免日志写入拖慢主流程。
 */
class LogService
{
    /** 待写入缓冲 */
    protected static array $buffer = [];

    /** 单条最大参数长度，防止超长内容写库失败 */
    protected const MAX_PARAM_LENGTH = 8000;

    /**
     * 压入一条待写入日志
     * @param array $data
     * @return void
     */
    public static function push(array $data): void
    {
        self::$buffer[] = $data;
    }

    /**
     * 取当前缓冲（调试与命令自检使用）
     * @return array
     */
    public static function buffer(): array
    {
        return self::$buffer;
    }

    /**
     * 批量落库并清空缓冲
     * @return int 写入条数
     */
    public static function flush(): int
    {
        if (self::$buffer === []) {
            return 0;
        }
        $rows = self::$buffer;
        self::$buffer = [];

        $count = 0;
        foreach ($rows as $row) {
            try {
                // 参数序列化并限长，避免 TEXT 字段溢出
                $params = $row['params'] ?? [];
                $json   = json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if (is_string($json) && mb_strlen($json) > self::MAX_PARAM_LENGTH) {
                    $json = mb_substr($json, 0, self::MAX_PARAM_LENGTH) . '...';
                }
                Log::create([
                    'admin_id'    => (int) ($row['admin_id'] ?? 0),
                    'admin_name'  => mb_substr((string) ($row['admin_name'] ?? ''), 0, 50),
                    'app'         => mb_substr((string) ($row['app'] ?? ''), 0, 50),
                    'module'      => mb_substr((string) ($row['module'] ?? ''), 0, 50),
                    'title'       => mb_substr((string) ($row['title'] ?? ''), 0, 100),
                    'url'         => mb_substr((string) ($row['url'] ?? ''), 0, 255),
                    'method'      => (string) ($row['method'] ?? 'POST'),
                    'params'      => (string) $json,
                    'ip'          => mb_substr((string) ($row['ip'] ?? ''), 0, 64),
                    'ua'          => mb_substr((string) ($row['ua'] ?? ''), 0, 255),
                    'code'        => (int) ($row['code'] ?? 0),
                    'msg'         => mb_substr((string) ($row['msg'] ?? ''), 0, 255),
                    'duration'    => (int) ($row['duration'] ?? 0),
                    'create_time' => (int) ($row['create_time'] ?? time()),
                ]);
                $count++;
            } catch (\Throwable $e) {
                // 日志写入失败绝不能影响站点：退化为框架文件日志
                try {
                    \think\facade\Log::error('[freeadmin] operation log write failed: ' . $e->getMessage());
                } catch (\Throwable $ignore) {
                    // 日志通道不可用时静默忽略
                }
            }
        }
        return $count;
    }

    /**
     * 参数脱敏（读取 freeadmin.log.desensitize 配置）
     * @param array $params
     * @return array
     */
    public static function maskParams(array $params): array
    {
        $keys = (array) Config::get('freeadmin.log.desensitize', []);
        $out  = [];
        foreach ($params as $k => $v) {
            // 上传文件对象不参与记录
            if ($v instanceof \think\file\UploadedFile) {
                // 落盘后临时文件已不存在，取尺寸失败时降级为 0
                try {
                    $bytes = (int) $v->getSize();
                } catch (\Throwable $e) {
                    $bytes = 0;
                }
                $out[$k] = $v->getOriginalName() . ' (' . $bytes . ' bytes)';
                continue;
            }
            $hit = false;
            foreach ($keys as $key) {
                if ($key !== '' && fnmatch((string) $key, (string) $k, FNM_CASEFOLD)) {
                    $hit = true;
                    break;
                }
            }
            if ($hit) {
                $out[$k] = '***';
            } elseif (is_array($v)) {
                $out[$k] = self::maskParams($v);
            } else {
                $out[$k] = $v;
            }
        }
        return $out;
    }

    /**
     * 取节点中文名，未注册节点回退为入参本身
     * 入参可以是权限节点 sign（admin/log/index），也可以是请求 URL（/admin/log/index）
     * @param string $sign
     * @return string
     */
    public static function nodeTitle(string $sign): string
    {
        static $cache = [];
        if (isset($cache[$sign])) {
            return $cache[$sign];
        }
        $key   = strtolower(trim($sign, '/'));
        $title = (string) AuthNode::where('sign', '=', $key)->value('title');
        $cache[$sign] = ($title !== '' ? $title : trim($sign, '/'));
        return $cache[$sign];
    }

    /**
     * 记录一次登录相关日志（成功/失败均写入 fa_login_log，由 LoginService 调用）
     * 此处仅暴露给登录流程统一取当前请求信息
     * @return array{name:string,ip:string,ua:string}
     */
    public static function requestProfile(): array
    {
        /** @var Request $request */
        $request = request();
        return [
            'ip' => (string) $request->ip(),
            'ua' => mb_substr((string) $request->header('user-agent', ''), 0, 255),
        ];
    }

    /**
     * 清理过期日志
     * @param int|null $days
     * @return int 删除条数
     */
    public static function clear(?int $days = null): int
    {
        $days = $days ?? (int) Config::get('freeadmin.log.keep_days', 90);
        $deadline = time() - max(1, $days) * 86400;
        return Log::where('create_time', '<', $deadline)->delete(true);
    }
}
