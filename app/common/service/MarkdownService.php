<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin Markdown 安全渲染服务
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service;

/**
 * Markdown 渲染（无第三方依赖，输出已转义的安全 HTML）
 * 支持：标题、加粗/斜体、行内代码、代码块、链接、无序/有序列表、引用、分割线、段落
 * 所有原始 HTML 会被转义，链接只允许 http(s) / mailto / 站内相对地址
 */
class MarkdownService
{
    /**
     * 渲染 Markdown 为 HTML
     * @param string $text
     * @return string
     */
    public static function render(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        if ($text === '') {
            return '';
        }

        // 1) 提取代码块，避免后续行内解析破坏
        $codes = [];
        $text = preg_replace_callback('/^```([a-zA-Z0-9_-]*)\n(.*?)\n```$/ms', function (array $m) use (&$codes) {
            $lang = $m[1] !== '' ? ' class="language-' . self::escape($m[1]) . '"' : '';
            $codes[] = '<pre><code' . $lang . '>' . self::escape($m[2]) . '</code></pre>';
            // 占位符使用 \x02：trim() 不会剥离，避免被当成普通段落
            return "\n\x02CODE" . (count($codes) - 1) . "\x02\n";
        }, $text) ?? $text;

        // 2) 整段转义（防止原始 HTML 注入）
        $text = self::escape($text);

        // 3) 块级解析
        $html  = [];
        $lines = explode("\n", $text);
        $count = count($lines);
        $i     = 0;
        while ($i < $count) {
            $line = $lines[$i];

            if (trim($line) === '') {
                $i++;
                continue;
            }

            // 代码块占位符
            if (preg_match('/^\x02CODE(\d+)\x02$/', trim($line), $m)) {
                $html[] = $codes[(int) $m[1]] ?? '';
                $i++;
                continue;
            }

            // 标题
            if (preg_match('/^(#{1,6})\s+(.*)$/', trim($line), $m)) {
                $level  = strlen($m[1]);
                $html[] = '<h' . $level . '>' . self::inline($m[2]) . '</h' . $level . '>';
                $i++;
                continue;
            }

            // 分割线
            if (preg_match('/^(-{3,}|\*{3,}|_{3,})$/', trim($line))) {
                $html[] = '<hr>';
                $i++;
                continue;
            }

            // 引用（连续 > 行合并）
            if (preg_match('/^&gt;\s?(.*)$/', $line, $m)) {
                $parts = [$m[1]];
                $i++;
                while ($i < $count && preg_match('/^&gt;\s?(.*)$/', $lines[$i], $m2)) {
                    $parts[] = $m2[1];
                    $i++;
                }
                $html[] = '<blockquote>' . self::inline(implode("\n", $parts)) . '</blockquote>';
                continue;
            }

            // 无序列表
            if (preg_match('/^\s*[-*+]\s+(.*)$/', $line, $m)) {
                $items = [$m[1]];
                $i++;
                while ($i < $count && preg_match('/^\s*[-*+]\s+(.*)$/', $lines[$i], $m2)) {
                    $items[] = $m2[1];
                    $i++;
                }
                $html[] = '<ul>' . implode('', array_map(fn($v) => '<li>' . self::inline($v) . '</li>', $items)) . '</ul>';
                continue;
            }

            // 有序列表
            if (preg_match('/^\s*\d+\.\s+(.*)$/', $line, $m)) {
                $items = [$m[1]];
                $i++;
                while ($i < $count && preg_match('/^\s*\d+\.\s+(.*)$/', $lines[$i], $m2)) {
                    $items[] = $m2[1];
                    $i++;
                }
                $html[] = '<ol>' . implode('', array_map(fn($v) => '<li>' . self::inline($v) . '</li>', $items)) . '</ol>';
                continue;
            }

            // 段落（连续非空行合并，内部换行转 <br>）
            $parts = [$line];
            $i++;
            while ($i < $count && trim($lines[$i]) !== ''
                && !preg_match('/^(#{1,6}\s|&gt;\s?|```|\x02CODE|\s*[-*+]\s+|\s*\d+\.\s+|-{3,}$|\*{3,}$|_{3,}$)/', $lines[$i])) {
                $parts[] = $lines[$i];
                $i++;
            }
            $html[] = '<p>' . implode('<br>', array_map([self::class, 'inline'], $parts)) . '</p>';
        }

        return implode("\n", $html);
    }

    /**
     * 去掉 Markdown 标记，生成纯文本摘要
     * @param string $text
     * @param int    $limit
     * @return string
     */
    public static function plain(string $text, int $limit = 120): string
    {
        $text = preg_replace('/```.*?```/s', ' ', $text) ?? $text;
        $text = preg_replace('/[#>*_`~\-]+/', ' ', $text) ?? $text;
        $text = preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $text) ?? $text;
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
        return mb_substr($text, 0, $limit);
    }

    /**
     * 行内语法
     * @param string $text 已转义的文本
     * @return string
     */
    protected static function inline(string $text): string
    {
        // 行内代码优先保护
        $codes = [];
        $text = preg_replace_callback('/`([^`\n]+)`/', function (array $m) use (&$codes) {
            $codes[] = '<code>' . $m[1] . '</code>';
            return "\x01IC" . (count($codes) - 1) . "\x01";
        }, $text) ?? $text;

        $text = preg_replace('/\*\*([^*\n]+)\*\*/', '<strong>$1</strong>', $text) ?? $text;
        $text = preg_replace('/__([^_\n]+)__/', '<strong>$1</strong>', $text) ?? $text;
        $text = preg_replace('/(?<!\*)\*([^*\n]+)\*(?!\*)/', '<em>$1</em>', $text) ?? $text;

        // 链接：仅放行安全协议
        $text = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function (array $m) {
            $url = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (!preg_match('#^(https?://|mailto:|/)#i', $url)) {
                return $m[1];
            }
            return '<a href="' . htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '" target="_blank" rel="noopener noreferrer">' . $m[1] . '</a>';
        }, $text) ?? $text;

        $text = preg_replace_callback('/\x01IC(\d+)\x01/', function (array $m) use ($codes) {
            return $codes[(int) $m[1]] ?? '';
        }, $text) ?? $text;
        return $text;
    }

    /**
     * 转义 HTML
     * @param string $text
     * @return string
     */
    protected static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}