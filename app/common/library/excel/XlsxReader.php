<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin XLSX 读取器（原生 ZipArchive + XMLReader，不依赖第三方包）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\library\excel;

use app\common\exception\ApiException;

/**
 * xlsx 读取
 * 支持：共享字符串、内联字符串、布尔、数字、日期/时间样式（含 1904 日期系统）
 * 限制：单文件 10MB，工作表 XML 64MB，行数由调用方限制
 */
class XlsxReader
{
    /** 压缩包大小上限 */
    public const MAX_FILE_SIZE = 10485760;

    /** 解压后工作表 XML 大小上限 */
    public const MAX_XML_SIZE = 67108864;

    /** Excel 日期内置格式 ID */
    protected const DATE_FORMAT_IDS = [14, 15, 16, 17, 18, 19, 20, 21, 22, 45, 46, 47];

    /**
     * 读取第一个工作表为二维数组（每行按列序号 0..n）
     * @param string $path     xlsx 文件绝对路径
     * @param int    $maxRows  最大读取行数（含表头）
     * @return array<int,array<int,string>>
     */
    public static function read(string $path, int $maxRows = 5001): array
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new ApiException(1, '服务器未启用 zip 扩展，无法解析 xlsx，请改用 CSV 导入');
        }
        if (!is_file($path)) {
            throw new ApiException(1, '导入文件不存在');
        }
        if ((int) filesize($path) > self::MAX_FILE_SIZE) {
            throw new ApiException(1, '导入文件不能超过 10MB');
        }

        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new ApiException(1, 'xlsx 解析失败：无法打开压缩包');
        }

        try {
            $shared = self::sharedStrings($zip);
            $styles = self::dateStyles($zip);
            [$sheetPath, $date1904] = self::sheetInfo($zip);

            $xml = $zip->getFromName($sheetPath);
            if (!is_string($xml) || $xml === '') {
                throw new ApiException(1, 'xlsx 缺少工作表数据（' . $sheetPath . '）');
            }
            if (strlen($xml) > self::MAX_XML_SIZE) {
                throw new ApiException(1, '工作表数据过大，请拆分后导入');
            }

            return self::parseSheet($xml, $shared, $styles, $maxRows, $date1904);
        } finally {
            $zip->close();
        }
    }

    /**
     * 定位第一个工作表文件与日期系统
     * @param \ZipArchive $zip
     * @return array{0:string,1:bool}
     */
    protected static function sheetInfo(\ZipArchive $zip): array
    {
        $sheetPath = 'xl/worksheets/sheet1.xml';
        $date1904  = false;

        $workbook = $zip->getFromName('xl/workbook.xml');
        if (is_string($workbook) && $workbook !== '') {
            $xml = @simplexml_load_string($workbook);
            if ($xml !== false) {
                $props = $xml->xpath('//*[local-name()="workbookPr"]');
                if (!empty($props)) {
                    $date1904 = (string) ($props[0]['date1904'] ?? '') === '1';
                }
                $rid = '';
                $sheets = $xml->xpath('//*[local-name()="sheet"]');
                if (!empty($sheets)) {
                    $attrs = $sheets[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                    $rid   = (string) ($attrs['id'] ?? '');
                }
                if ($rid !== '') {
                    $sheetPath = self::resolveSheetPath($zip, $rid) ?: $sheetPath;
                }
            }
        }

        return [$sheetPath, $date1904];
    }

    /**
     * 关系 ID → 工作表路径
     * @param \ZipArchive $zip
     * @param string      $rid
     * @return string
     */
    protected static function resolveSheetPath(\ZipArchive $zip, string $rid): string
    {
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if (!is_string($rels) || $rels === '') {
            return '';
        }
        $xml = @simplexml_load_string($rels);
        if ($xml === false) {
            return '';
        }
        foreach ($xml->xpath('//*[local-name()="Relationship"]') as $rel) {
            if ((string) ($rel['Id'] ?? '') !== $rid) {
                continue;
            }
            $target = ltrim((string) ($rel['Target'] ?? ''), '/');
            if ($target === '') {
                return '';
            }
            return str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
        }
        return '';
    }

    /**
     * 共享字符串表
     * @param \ZipArchive $zip
     * @return array<int,string>
     */
    protected static function sharedStrings(\ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if (!is_string($xml) || $xml === '') {
            return [];
        }
        if (strlen($xml) > self::MAX_XML_SIZE) {
            throw new ApiException(1, 'xlsx 共享字符串过大，请拆分后导入');
        }
        $root = @simplexml_load_string($xml);
        if ($root === false) {
            return [];
        }

        $list = [];
        foreach ($root->xpath('//*[local-name()="si"]') as $si) {
            $text = '';
            foreach ($si->xpath('.//*[local-name()="t"]') as $node) {
                $text .= (string) $node;
            }
            $list[] = $text;
        }
        return $list;
    }

    /**
     * 单元格样式中的日期标记（按 cellXfs 顺序）
     * @param \ZipArchive $zip
     * @return array<int,bool>
     */
    protected static function dateStyles(\ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/styles.xml');
        if (!is_string($xml) || $xml === '') {
            return [];
        }
        $root = @simplexml_load_string($xml);
        if ($root === false) {
            return [];
        }

        $custom = [];
        foreach ($root->xpath('//*[local-name()="numFmts"]/*[local-name()="numFmt"]') as $fmt) {
            $custom[(int) ($fmt['numFmtId'] ?? 0)] = (string) ($fmt['formatCode'] ?? '');
        }

        $styles = [];
        foreach ($root->xpath('//*[local-name()="cellXfs"]/*[local-name()="xf"]') as $xf) {
            $id = (int) ($xf['numFmtId'] ?? 0);
            if (in_array($id, self::DATE_FORMAT_IDS, true)) {
                $styles[] = true;
                continue;
            }
            $code = $custom[$id] ?? '';
            // 去掉引号包裹的字面量、转义字符与方括号段后再判断
            $code = (string) preg_replace('/"[^"]*"|\\\\.|\[[^\]]*\]/', '', $code);
            $styles[] = $code !== '' && preg_match('/[ymdhs]/i', $code) === 1;
        }
        return $styles;
    }

    /**
     * 解析工作表 XML
     * @param string $xml
     * @param array  $shared
     * @param array  $styles
     * @param int    $maxRows
     * @param bool   $date1904
     * @return array<int,array<int,string>>
     */
    protected static function parseSheet(string $xml, array $shared, array $styles, int $maxRows, bool $date1904): array
    {
        $reader = new \XMLReader();
        if (!$reader->XML($xml, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new ApiException(1, 'xlsx 工作表解析失败');
        }

        $offset = $date1904 ? 24107 : 25569;
        $rows   = [];
        while ($reader->read()) {
            if ($reader->nodeType !== \XMLReader::ELEMENT || $reader->localName !== 'row') {
                continue;
            }
            $depth  = $reader->depth;
            $rowXml = $reader->readOuterXml();
            $line   = self::parseRow($rowXml, $shared, $styles, $offset);
            if ($line !== []) {
                $rows[] = $line;
            }
            if (count($rows) >= $maxRows) {
                break;
            }
            // 跳过当前 row 的子节点
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT
                    && $reader->localName === 'row'
                    && $reader->depth === $depth) {
                    break;
                }
            }
        }
        $reader->close();

        return $rows;
    }

    /**
     * 解析单行
     * @param string $rowXml
     * @param array  $shared
     * @param array  $styles
     * @param int    $offset
     * @return array<int,string>
     */
    protected static function parseRow(string $rowXml, array $shared, array $styles, int $offset): array
    {
        $row = @simplexml_load_string($rowXml);
        if ($row === false) {
            return [];
        }

        $cells = [];
        $next  = 0;
        foreach ($row->xpath('.//*[local-name()="c"]') as $cell) {
            $ref = (string) ($cell['r'] ?? '');
            $col = $ref === '' ? $next : self::colIndex($ref);
            $next = $col + 1;
            $cells[$col] = self::cellValue($cell, $shared, $styles, $offset);
        }
        if ($cells === []) {
            return [];
        }

        $max  = max(array_keys($cells));
        $line = [];
        for ($i = 0; $i <= $max; $i++) {
            $line[$i] = $cells[$i] ?? '';
        }
        // 去掉尾部空列
        while ($line !== [] && trim((string) $line[count($line) - 1]) === '') {
            array_pop($line);
        }

        return $line;
    }

    /**
     * 单元格取值
     * @param \SimpleXMLElement $cell
     * @param array             $shared
     * @param array             $styles
     * @param int               $offset
     * @return string
     */
    protected static function cellValue(\SimpleXMLElement $cell, array $shared, array $styles, int $offset): string
    {
        $type  = (string) ($cell['t'] ?? '');
        $style = (string) ($cell['s'] ?? '');

        // 内联字符串
        if ($type === 'inlineStr') {
            $text = '';
            foreach ($cell->xpath('.//*[local-name()="t"]') as $node) {
                $text .= (string) $node;
            }
            return $text;
        }

        $valueNodes = $cell->xpath('./*[local-name()="v"]');
        $raw        = isset($valueNodes[0]) ? (string) $valueNodes[0] : '';
        if ($raw === '') {
            return '';
        }

        if ($type === 's') {
            return (string) ($shared[(int) $raw] ?? '');
        }
        if ($type === 'b') {
            return $raw === '1' ? '1' : '0';
        }
        if ($type === 'e' || $type === 'str') {
            return $type === 'str' ? $raw : '';
        }

        // 数值：命中日期样式时按 Excel 序列值转换
        if ($style !== '' && !empty($styles[(int) $style]) && is_numeric($raw)) {
            return self::excelDate((float) $raw, $offset);
        }
        // 去掉 12.0 这类无意义的小数位
        if (preg_match('/^-?\d+\.0+$/', $raw) === 1) {
            return (string) (int) $raw;
        }

        return $raw;
    }

    /**
     * 列引用（如 AB12）→ 列序号（0 起）
     * @param string $ref
     * @return int
     */
    protected static function colIndex(string $ref): int
    {
        if (preg_match('/^([A-Z]+)/i', $ref, $match) !== 1) {
            return 0;
        }
        $letters = strtoupper($match[1]);
        $index   = 0;
        $length  = strlen($letters);
        for ($i = 0; $i < $length; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }
        return max(0, $index - 1);
    }

    /**
     * Excel 序列值 → 日期文本（用 gmdate 避免时区平移）
     * @param float $serial
     * @param int   $offset 25569（1900 日期系统）或 24107（1904 日期系统）
     * @return string
     */
    protected static function excelDate(float $serial, int $offset): string
    {
        if ($serial <= 0) {
            return (string) $serial;
        }
        $days     = (int) floor($serial);
        $fraction = $serial - $days;
        $timestamp = ($days - $offset) * 86400 + (int) round($fraction * 86400);
        if ($timestamp <= 0) {
            return (string) $serial;
        }

        return $fraction <= 0 ? gmdate('Y-m-d', $timestamp) : gmdate('Y-m-d H:i:s', $timestamp);
    }
}