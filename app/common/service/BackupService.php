<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 数据备份服务（导出 / 还原 / 文件同步）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

use app\common\model\Backup;
use think\facade\Db;

/**
 * 数据库备份
 * 备份文件统一存放在 runtime/backup，不对外暴露，下载需登录并由控制器鉴权
 * 导出格式为纯 SQL（结构 + 数据），可直接用 mysql 客户端导入
 */
class BackupService
{
    /** 单批导出/写入行数 */
    protected const BATCH_ROWS = 100;

    /** 允许在线还原的最大文件（128MB） */
    public const MAX_RESTORE_SIZE = 134217728;

    /**
     * 备份根目录（runtime/backup）
     * 必须固定为项目 runtime 根：多应用模式下 runtime_path() 会被切换成
     * runtime/{应用名}/，否则后台与命令行（定时备份）会写入不同目录
     * @return string
     * @throws \RuntimeException
     */
    public static function dir(): string
    {
        $dir = rtrim((string) app()->getRootPath(), '/\\') . DIRECTORY_SEPARATOR
            . 'runtime' . DIRECTORY_SEPARATOR . 'backup';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('备份目录创建失败：' . $dir);
        }

        return $dir;
    }

    /**
     * 创建备份
     * @param string $remark
     * @param int    $adminId
     * @return array
     * @throws \RuntimeException
     */
    public static function create(string $remark = '', int $adminId = 0): array
    {
        @set_time_limit(0);
        $lock     = self::lock();
        $dir      = self::dir();
        $filename = 'fa_backup_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.sql';
        $path     = $dir . DIRECTORY_SEPARATOR . $filename;
        $fp       = @fopen($path, 'wb');
        if ($fp === false) {
            self::unlock($lock);
            throw new \RuntimeException('备份文件创建失败：' . $filename);
        }

        $tables = self::tableNames();
        $rows   = 0;
        try {
            $pdo    = Db::connect()->getPdo();
            $config = (array) Db::connect()->getConfig();
            self::write($fp, "-- ----------------------------------------\n"
                . "-- FreeAdmin 数据库备份\n"
                . "-- 数据库：" . (string) ($config['database'] ?? '') . "\n"
                . "-- 表前缀：" . (string) ($config['prefix'] ?? '') . "\n"
                . "-- 生成时间：" . date('Y-m-d H:i:s') . "\n"
                . "-- 备份文件：" . $filename . "\n"
                . "-- 表数量：" . count($tables) . "\n"
                . "-- ----------------------------------------\n"
                . "SET NAMES utf8mb4;\n"
                . "SET FOREIGN_KEY_CHECKS = 0;\n\n");

            foreach ($tables as $table) {
                $create   = Db::query('SHOW CREATE TABLE `' . $table . '`');
                $create   = is_array($create[0] ?? null) ? array_values($create[0]) : [];
                $createSql = (string) ($create[1] ?? '');
                if ($createSql === '') {
                    continue;
                }

                self::write($fp, "-- ----------------------------\n"
                    . "-- Table structure for `{$table}`\n"
                    . "-- ----------------------------\n"
                    . "DROP TABLE IF EXISTS `{$table}`;\n"
                    . $createSql . ";\n\n");

                $offset = 0;
                while (true) {
                    $list = Db::query('SELECT * FROM `' . $table . '` LIMIT ' . $offset . ',' . self::BATCH_ROWS);
                    if ($list === []) {
                        break;
                    }
                    $values = [];
                    foreach ($list as $row) {
                        $values[] = '(' . implode(',', array_map(
                            fn($value) => self::quoteValue($pdo, $value),
                            array_values($row)
                        )) . ')';
                    }
                    self::write($fp, "-- Records of {$table}\n"
                        . "INSERT INTO `{$table}` VALUES\n" . implode(",\n", $values) . ";\n\n");

                    $rows  += count($list);
                    $offset += count($list);
                    if (count($list) < self::BATCH_ROWS) {
                        break;
                    }
                }
            }

            self::write($fp, "SET FOREIGN_KEY_CHECKS = 1;\n");
        } catch (\Throwable $e) {
            fclose($fp);
            @unlink($path);
            self::unlock($lock);
            throw new \RuntimeException('备份失败：' . $e->getMessage());
        }
        fclose($fp);
        self::unlock($lock);

        $size = (int) @filesize($path);
        $row  = Backup::create([
            'filename'    => $filename,
            'size'        => $size,
            'tables'      => count($tables),
            'admin_id'    => $adminId,
            'remark'      => mb_substr($remark, 0, 255),
            'create_time' => time(),
        ]);

        return [
            'id'       => (int) $row->id,
            'filename' => $filename,
            'size'     => $size,
            'tables'   => count($tables),
            'rows'     => $rows,
        ];
    }

    /**
     * 还原备份
     * @param int $id
     * @return array{statements:int,size:int}
     * @throws \RuntimeException
     */
    public static function restore(int $id): array
    {
        $row = Backup::find($id);
        if ($row === null) {
            throw new \RuntimeException('备份记录不存在');
        }
        $path = self::pathOf((string) $row['filename']);
        if (!is_file($path)) {
            throw new \RuntimeException('备份文件不存在，可能已被删除');
        }
        $size = (int) filesize($path);
        if ($size <= 0) {
            throw new \RuntimeException('备份文件为空，无法还原');
        }
        if ($size > self::MAX_RESTORE_SIZE) {
            throw new \RuntimeException('备份文件超过 ' . self::formatSize(self::MAX_RESTORE_SIZE) . '，请使用命令行导入');
        }

        @set_time_limit(0);
        $lock = self::lock();
        try {
            $sql        = (string) file_get_contents($path);
            $statements = self::splitSql($sql);
            if ($statements === []) {
                throw new \RuntimeException('备份文件中没有可执行的 SQL 语句');
            }

            Db::execute('SET FOREIGN_KEY_CHECKS = 0');
            try {
                foreach ($statements as $index => $statement) {
                    try {
                        Db::execute($statement);
                    } catch (\Throwable $e) {
                        throw new \RuntimeException(
                            '第 ' . ($index + 1) . ' 条语句执行失败：' . $e->getMessage()
                        );
                    }
                }
            } finally {
                try {
                    Db::execute('SET FOREIGN_KEY_CHECKS = 1');
                } catch (\Throwable) {
                    // 连接异常时忽略，避免掩盖原始错误
                }
            }
        } finally {
            self::unlock($lock);
        }

        // 还原后恢复/补齐备份记录，避免列表里的文件变成孤儿
        self::sync();

        return ['statements' => count($statements), 'size' => $size];
    }

    /**
     * 删除备份（记录 + 文件）
     * @param int $id
     * @return void
     */
    public static function delete(int $id): void
    {
        $row = Backup::find($id);
        if ($row === null) {
            return;
        }
        $path = self::pathOf((string) $row['filename']);
        if (is_file($path)) {
            @unlink($path);
        }
        $row->delete();
    }

    /**
     * 同步磁盘上的备份文件与数据库记录
     * @return int 新增记录数
     */
    public static function sync(): int
    {
        $dir   = self::dir();
        $files = glob($dir . DIRECTORY_SEPARATOR . 'fa_backup_*.sql') ?: [];
        if ($files === []) {
            return 0;
        }
        $names = array_map('basename', $files);
        $known = Backup::whereIn('filename', $names)->column('filename');
        $known = array_flip($known);
        $count = 0;
        foreach ($files as $file) {
            $name = basename($file);
            if (isset($known[$name])) {
                continue;
            }
            Backup::create([
                'filename'    => $name,
                'size'        => (int) @filesize($file),
                'tables'      => 0,
                'admin_id'    => 0,
                'remark'      => '文件同步',
                'create_time' => (int) @filemtime($file),
            ]);
            $count++;
        }

        return $count;
    }

    /**
     * 字节格式化
     * @param int $bytes
     * @return string
     */
    public static function formatSize(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return round($bytes / 1073741824, 2) . ' GB';
        }
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 2) . ' KB';
        }

        return $bytes . ' B';
    }

    /**
     * 备份文件绝对路径（防目录穿越）
     * @param string $filename
     * @return string
     * @throws \RuntimeException
     */
    public static function pathOf(string $filename): string
    {
        $name = basename($filename);
        if ($name === '' || $name !== $filename || !preg_match('/^fa_backup_[A-Za-z0-9_]+\.sql$/', $name)) {
            throw new \RuntimeException('备份文件名不合法');
        }

        return self::dir() . DIRECTORY_SEPARATOR . $name;
    }

    /**
     * 当前库中带前缀的数据表
     * @return array<string>
     */
    public static function tableNames(): array
    {
        $prefix = (string) Db::connect()->getConfig('prefix');
        $tables = [];
        foreach (Db::query('SHOW TABLES') as $row) {
            $name = (string) array_values($row)[0];
            if ($prefix === '' || str_starts_with($name, $prefix)) {
                $tables[] = $name;
            }
        }
        sort($tables);

        return $tables;
    }

    /**
     * SQL 值转义（二进制/非法 UTF-8 使用十六进制字面量）
     * @param \PDO  $pdo
     * @param mixed $value
     * @return string
     */
    protected static function quoteValue(\PDO $pdo, mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        $text = (string) $value;
        if (!mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
            return '0x' . bin2hex($text);
        }

        return (string) $pdo->quote($text);
    }

    /**
     * 拆分 SQL 文件为单条语句（识别字符串 / 反引号 / 注释）
     * @param string $sql
     * @return array<string>
     */
    public static function splitSql(string $sql): array
    {
        $statements = [];
        $buffer     = '';
        $length     = strlen($sql);
        $quote      = '';
        $lineComment  = false;
        $blockComment = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            if ($lineComment) {
                if ($char === "\n") {
                    $lineComment = false;
                    $buffer     .= "\n";
                }
                continue;
            }
            if ($blockComment) {
                if ($char === '*' && $next === '/') {
                    $blockComment = false;
                    $i++;
                }
                continue;
            }
            if ($quote !== '') {
                $buffer .= $char;
                if ($char === '\\' && $quote !== '`' && $next !== '') {
                    $buffer .= $next;
                    $i++;
                    continue;
                }
                if ($char === $quote) {
                    if ($next === $quote) {
                        $buffer .= $next;
                        $i++;
                        continue;
                    }
                    $quote = '';
                }
                continue;
            }

            if ($char === '-' && $next === '-') {
                $after = $i + 2 < $length ? $sql[$i + 2] : '';
                if ($after === '' || ctype_space($after)) {
                    $lineComment = true;
                    $i++;
                    continue;
                }
            }
            if ($char === '#') {
                $lineComment = true;
                continue;
            }
            if ($char === '/' && $next === '*') {
                $blockComment = true;
                $i++;
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote   = $char;
                $buffer .= $char;
                continue;
            }
            if ($char === ';') {
                $statement = trim($buffer);
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $buffer = '';
                continue;
            }
            $buffer .= $char;
        }

        $statement = trim($buffer);
        if ($statement !== '') {
            $statements[] = $statement;
        }

        return $statements;
    }

    /**
     * 写入文件（失败抛异常）
     * @param resource $fp
     * @param string   $content
     * @return void
     * @throws \RuntimeException
     */
    protected static function write($fp, string $content): void
    {
        if (fwrite($fp, $content) === false) {
            throw new \RuntimeException('写入备份文件失败');
        }
    }

    /**
     * 备份/还原互斥锁
     * @return resource
     * @throws \RuntimeException
     */
    protected static function lock()
    {
        $fp = @fopen(self::dir() . DIRECTORY_SEPARATOR . '.backup.lock', 'c');
        if ($fp === false || !flock($fp, LOCK_EX | LOCK_NB)) {
            if (is_resource($fp)) {
                fclose($fp);
            }
            throw new \RuntimeException('已有备份/还原任务正在执行，请稍后重试');
        }

        return $fp;
    }

    /**
     * 释放锁
     * @param resource $fp
     * @return void
     */
    protected static function unlock($fp): void
    {
        if (is_resource($fp)) {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }
}