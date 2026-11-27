<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 定时任务服务（到期扫描 / 执行 / 日志）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\library\CronExpression;
use app\common\model\Crontab;
use app\common\model\CrontabLog;
use think\facade\Db;

/**
 * 定时任务服务
 * 执行目标（task 字段）支持四种形式：
 *   php think 命令           如 demo:test
 *   url:地址                 发起 HTTP GET
 *   shell:命令               直接执行系统命令
 *   Class@method             调用 PHP 类方法
 */
class CrontabService
{
    /**
     * 取到期任务
     * @param int $limit
     * @return array
     */
    public static function due(int $limit = 20): array
    {
        return Crontab::where('status', '=', 1)
            ->where('next_run', '>', 0)
            ->where('next_run', '<=', time())
            ->order('next_run asc, id asc')
            ->limit($limit)
            ->select()
            ->toArray();
    }

    /**
     * 执行任务并写日志、更新统计
     * @param array $task 任务行（含 id/name/task/cron）
     * @return array{status:int,output:string,duration:int,log_id:int}
     */
    public static function runTask(array $task): array
    {
        $id     = (int) ($task['id'] ?? 0);
        $begin  = microtime(true);
        $status = 1;
        try {
            $output = self::execute((string) ($task['task'] ?? ''));
        } catch (\Throwable $e) {
            $status = 0;
            $output = $e->getMessage();
        }
        $now      = time();
        $duration = (int) round((microtime(true) - $begin) * 1000);

        $log = CrontabLog::create([
            'crontab_id' => $id,
            'start_time' => (int) $begin,
            'end_time'   => $now,
            'duration'   => $duration,
            'status'     => $status,
            'output'     => mb_substr($output, 0, 5000),
        ]);

        $nextRun = 0;
        $cron    = trim((string) ($task['cron'] ?? ''));
        if ($cron !== '' && CronExpression::isValid($cron)) {
            $nextRun = (new CronExpression($cron))->nextRun($now + 59);
        }
        Db::name('crontab')->where('id', '=', $id)->update([
            'last_run'    => $now,
            'next_run'    => $nextRun,
            'run_count'   => Db::raw('run_count + 1'),
            'fail_count'  => Db::raw('fail_count + ' . ($status === 1 ? 0 : 1)),
            'update_time' => $now,
        ]);

        return [
            'status'   => $status,
            'output'   => $output,
            'duration' => $duration,
            'log_id'   => (int) $log->id,
        ];
    }

    /**
     * 按 task 定义执行
     * @param string $task
     * @return string
     * @throws \RuntimeException
     */
    public static function execute(string $task): string
    {
        $task = trim($task);
        if ($task === '') {
            throw new \RuntimeException('执行目标为空');
        }

        if (str_starts_with($task, 'url:')) {
            return self::httpGet(trim(substr($task, 4)));
        }
        if (str_starts_with($task, 'shell:')) {
            return self::shell(trim(substr($task, 6)));
        }
        if (str_contains($task, '@')) {
            [$class, $method] = explode('@', $task, 2);
            return self::invoke(ltrim(trim($class), '\\'), trim($method));
        }

        // 默认按 ThinkPHP 控制台命令执行（php think 命令）
        return self::shell(PHP_BINARY . ' think ' . $task);
    }

    /**
     * 调用 PHP 类方法
     * @param string $class
     * @param string $method
     * @return string
     */
    protected static function invoke(string $class, string $method): string
    {
        if (!class_exists($class)) {
            throw new \RuntimeException('类不存在：' . $class);
        }
        if (!method_exists($class, $method)) {
            throw new \RuntimeException('方法不存在：' . $class . '@' . $method);
        }
        $ref = new \ReflectionMethod($class, $method);
        $ret = $ref->isStatic() ? $class::$method() : (new $class())->$method();
        if (is_string($ret)) {
            return $ret;
        }
        if (is_scalar($ret) || $ret === null) {
            return (string) $ret;
        }

        return (string) json_encode($ret, JSON_UNESCAPED_UNICODE);
    }

    /**
     * HTTP GET
     * @param string $url
     * @return string
     */
    protected static function httpGet(string $url): string
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new \RuntimeException('URL 格式不正确：' . $url);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        $body = curl_exec($ch);
        $err  = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body === false) {
            throw new \RuntimeException('请求失败：' . $err);
        }
        if ($code >= 400) {
            throw new \RuntimeException('HTTP ' . $code . '：' . mb_substr((string) $body, 0, 500));
        }

        return 'HTTP ' . $code . '：' . mb_substr(trim((string) $body), 0, 2000);
    }

    /**
     * 执行系统命令（收集 stdout/stderr）
     * @param string $command
     * @return string
     */
    protected static function shell(string $command): string
    {
        if ($command === '') {
            throw new \RuntimeException('命令为空');
        }
        if (!function_exists('proc_open')) {
            throw new \RuntimeException('当前环境禁用了 proc_open，无法执行命令');
        }
        $descriptors = [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = @proc_open($command, $descriptors, $pipes, root_path());
        if (!is_resource($proc)) {
            throw new \RuntimeException('命令启动失败：' . $command);
        }
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);
        $text = trim($stdout . "\n" . $stderr);
        if ($exit !== 0) {
            throw new \RuntimeException(mb_substr($text !== '' ? $text : '退出码 ' . $exit, 0, 4000));
        }

        return $text !== '' ? mb_substr($text, 0, 4000) : '执行成功（无输出）';
    }
}