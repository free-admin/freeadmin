<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin 简易 CSV 导出 / 导入（原生手写，不依赖第三方扩展包）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library\excel;

use app\common\exception\ApiException;
use think\facade\Log;
use think\Response;

/**
 * CSV / XLSX 导出导入工具
 * 导出：CSV（含 UTF-8 BOM，Excel 打开不乱码）；导入：CSV / TXT / XLSX
 * 用法：
 *   return Excel::export($rows, ['name' => '名称', 'status' => '状态'], '用户数据');
 *   $rows = Excel::import($file, ['name', 'mobile']);
 */
class Excel
{
    /** 单次导出最大行数，防止内存溢出 */
    public const MAX_EXPORT = 50000;

    /** 单次导入最大行数 */
    public const MAX_IMPORT = 5000;

    /** 允许导入的后缀 */
    protected const ALLOW_EXT = ['csv', 'txt'];

    /**
     * 导出 CSV 并返回下载响应
     * @param array  $rows    数据行（关联数组列表）
     * @param array  $columns 导出列 [字段名 => 中文标题]
     * @param string $filename 文件名（不含后缀）
     * @return Response
     */
    public static function export(array $rows, array $columns, string $filename = 'export'): Response
    {
        $filename = self::safeFilename($filename);
        $handle   = fopen('php://temp/maxmemory:1048576', 'rb+');
        if ($handle === false) {
            throw new ApiException(500, '临时文件创建失败');
        }

        // UTF-8 BOM，兼容 Excel
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, array_values($columns));

        $limit = 0;
        foreach ($rows as $row) {
            if ($limit++ >= self::MAX_EXPORT) {
                break;
            }
            $line = [];
            foreach (array_keys($columns) as $field) {
                $line[] = self::scalar(is_array($row) ? ($row[$field] ?? '') : $row);
            }
            fputcsv($handle, $line);
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return Response::create((string) $content, 'html', 200)
            ->contentType('text/csv')
            ->header(self::downloadHeader($filename . '.csv'));
    }

    /**
     * 导入：读取 CSV 文件为关联数组列表
     * 首行必须为字段名（与 $fields 取交集，多余列忽略）
     * @param mixed      $file   think\file\UploadedFile 或字符串路径
     * @param array      $fields 允许导入的字段名（空则取 CSV 首行全部列）
     * @param string[]   $map    可选 [CSV列名 => 字段名] 映射
     * @return array<int,array>
     */
    public static function importCsv(mixed $file, array $fields = [], array $map = []): array
    {
        $path = self::resolvePath($file);
        self::assertCsvFile($path);

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new ApiException(1, '文件读取失败');
        }

        $rows   = [];
        $header = null;
        $lineNo = 0;
        while (($line = fgetcsv($handle)) !== false) {
            $lineNo++;
            if ($line === [null] || $line === [false]) {
                continue;
            }
            $line = array_map(fn($v) => is_string($v) ? trim(self::toUtf8($v)) : '', $line);
            if ($header === null) {
                $header = self::normalizeHeader($line, $fields, $map);
                if ($header === []) {
                    fclose($handle);
                    throw new ApiException(1, 'CSV 表头与可导入字段不匹配，请检查首行字段名');
                }
                continue;
            }
            $data = [];
            foreach ($header as $index => $field) {
                if ($field !== '' && array_key_exists($index, $line)) {
                    $data[$field] = $line[$index];
                }
            }
            if ($data !== []) {
                $rows[] = $data;
            }
            if (count($rows) >= self::MAX_IMPORT) {
                break;
            }
        }
        fclose($handle);

        if ($rows === []) {
            throw new ApiException(1, '文件内容为空或仅有表头');
        }
        return $rows;
    }

    /**
     * 导入（自动识别格式）
     * .xlsx 交给 XlsxReader（支持共享字符串与日期样式），其余按 CSV 处理
     * @param mixed    $file   think\file\UploadedFile 或字符串路径
     * @param array    $fields 允许导入的字段名
     * @param string[] $map    可选 [文件列名 => 字段名] 映射
     * @return array<int,array>
     */
    public static function import(mixed $file, array $fields = [], array $map = []): array
    {
        $path = self::resolvePath($file);
        if (strtolower((string) pathinfo($path, PATHINFO_EXTENSION)) === 'xlsx') {
            return self::importXlsx($path, $fields, $map);
        }
        return self::importCsv($file, $fields, $map);
    }

    /**
     * 读取 xlsx 为关联数组列表（首行为字段名）
     * @param string   $path
     * @param array    $fields
     * @param string[] $map
     * @return array<int,array>
     */
    protected static function importXlsx(string $path, array $fields, array $map): array
    {
        $matrix = XlsxReader::read($path, self::MAX_IMPORT + 1);
        if ($matrix === []) {
            throw new ApiException(1, 'xlsx 内容为空');
        }

        $headerLine = array_map(static fn($v) => trim(self::toUtf8((string) $v)), array_shift($matrix));
        $header     = self::normalizeHeader($headerLine, $fields, $map);
        if ($header === []) {
            throw new ApiException(1, 'xlsx 表头与可导入字段不匹配，请先下载导入模板');
        }

        $rows = [];
        foreach ($matrix as $line) {
            $data = [];
            foreach ($header as $index => $field) {
                if ($field !== '' && array_key_exists($index, $line)) {
                    $data[$field] = trim(self::toUtf8((string) $line[$index]));
                }
            }
            if ($data !== []) {
                $rows[] = $data;
            }
        }
        if ($rows === []) {
            throw new ApiException(1, 'xlsx 内容为空或仅有表头');
        }
        return $rows;
    }

    /**
     * 生成 CSV 文本（用于预览、写文件）
     * @param array $rows    数据行
     * @param array $columns [字段名 => 标题]
     * @return string
     */
    public static function toCsv(array $rows, array $columns): string
    {
        $lines = [self::buildLine(array_values($columns))];
        foreach ($rows as $row) {
            $line = [];
            foreach (array_keys($columns) as $field) {
                $line[] = self::scalar($row[$field] ?? '');
            }
            $lines[] = self::buildLine($line);
        }
        return "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n";
    }

    /**
     * 下载响应头（中文文件名兼容 RFC 5987）
     * @param string $filename
     * @return array
     */
    public static function downloadHeader(string $filename): array
    {
        $encoded = rawurlencode($filename);
        return [
            'Content-Type'        => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $encoded . '"; filename*=UTF-8\'\'' . $encoded,
            'Content-Transfer-Encoding' => 'binary',
            'Expires'             => '0',
            'Cache-Control'       => 'no-store, no-cache, must-revalidate',
            'Pragma'              => 'no-cache',
        ];
    }

    /**
     * 敏感字段脱敏（导出、日志复用）
     * @param array $data
     * @param array $sensitive
     * @return array
     */
    public static function mask(array $data, array $sensitive = ['password', 'passwd', 'salt', 'token', 'access_token', 'refresh_token', 'client_secret', 'secret']): array
    {
        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), $sensitive, true)) {
                $data[$key] = '***';
            } elseif (is_array($value)) {
                $data[$key] = self::mask($value, $sensitive);
            }
        }
        return $data;
    }

    /**
     * 表头解析：只保留允许导入的列
     * @param array $line
     * @param array $fields
     * @param array $map
     * @return array<int,string>
     */
    protected static function normalizeHeader(array $line, array $fields, array $map): array
    {
        $header = [];
        foreach ($line as $index => $title) {
            $title = (string) $title;
            if (isset($map[$title])) {
                $header[$index] = $map[$title];
                continue;
            }
            $guess = preg_replace('/[^a-z0-9_]/', '', strtolower($title));
            if ($guess === '') {
                $header[$index] = '';
                continue;
            }
            if ($fields === [] || in_array($guess, $fields, true)) {
                $header[$index] = $guess;
            } else {
                $header[$index] = '';
            }
        }
        return array_filter($header, fn($v) => $v !== null);
    }

    /**
     * 值转标量（数组转 JSON，布尔转 0/1，null 转空串）
     * @param mixed $value
     * @return string
     */
    protected static function scalar(mixed $value): string
    {
        if (is_array($value)) {
            return (string) json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if ($value === null) {
            return '';
        }
        return str_replace(["\r", "\n", "\t"], ' ', (string) $value);
    }

    /**
     * 组装一行 CSV（转义双引号，防公式注入）
     * @param array $cells
     * @return string
     */
    protected static function buildLine(array $cells): string
    {
        $out = [];
        foreach ($cells as $cell) {
            $cell = self::scalar($cell);
            // 防 Excel 公式注入
            if ($cell !== '' && in_array($cell[0], ['=', '+', '-', '@'], true)) {
                $cell = "'" . $cell;
            }
            $out[] = '"' . str_replace('"', '""', $cell) . '"';
        }
        return implode(',', $out);
    }

    /**
     * 取上传文件的磁盘路径
     * @param mixed $file
     * @return string
     */
    protected static function resolvePath(mixed $file): string
    {
        if (is_string($file) && is_file($file)) {
            return $file;
        }
        if (is_object($file) && method_exists($file, 'getPathname')) {
            $path = (string) $file->getPathname();
            if (is_file($path)) {
                return $path;
            }
        }
        throw new ApiException(1, '请选择要导入的 CSV 文件');
    }

    /**
     * 校验导入文件后缀与内容
     * @param string $path
     * @return void
     */
    protected static function assertCsvFile(string $path): void
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOW_EXT, true)) {
            throw new ApiException(1, '仅支持 csv/txt 文件导入');
        }
        if (filesize($path) > 10 * 1024 * 1024) {
            throw new ApiException(1, '导入文件不能超过 10MB');
        }
    }

    /**
     * 非 UTF-8（如 GBK 导出的 CSV）自动转码
     * @param string $text
     * @return string
     */
    protected static function toUtf8(string $text): string
    {
        if ($text === '' || mb_check_encoding($text, 'UTF-8')) {
            return $text;
        }
        $conv = mb_convert_encoding($text, 'UTF-8', 'GB18030,GBK,GB2312,BIG5');
        return $conv === false ? $text : $conv;
    }

    /**
     * 文件名净化
     * @param string $name
     * @return string
     */
    protected static function safeFilename(string $name): string
    {
        $name = trim($name);
        $name = preg_replace('/[\\\\\/\:\*\?\"\<\>\|\x00-\x1f]/u', '_', $name) ?? 'export';
        $name = trim((string) $name, '. ');
        if ($name === '') {
            $name = 'export';
            Log::info('[freeadmin] export filename fallback');
        }
        return mb_substr($name, 0, 60);
    }
}
