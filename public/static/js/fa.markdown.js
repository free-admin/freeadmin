/*
 +----------------------------------------------------------------------
 | FA.markdown —— Markdown 安全渲染 + 编辑器
 | 依赖：FA
 | 渲染口径与 app\common\service\MarkdownService::render 保持一致：
 |   先转义原始 HTML，再解析标题/引用/列表/代码/粗斜体/安全链接
 | 视图约定：<textarea data-fa-markdown="1"> 或 <textarea data-markdown="1">
 |           自动包裹工具栏，支持编辑 / 预览切换（Ctrl+B 加粗、Ctrl+I 斜体）
 | 公开方法：FA.markdown.render(text) / plain(text) / init(scope) / create(textarea)
 +----------------------------------------------------------------------
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
define(['FA'], function (FA) {
    'use strict';

    var markdown = {};

    /**
     * HTML 转义（对应 PHP htmlspecialchars ENT_QUOTES）
     * @param {*} text
     * @returns {string}
     */
    function escapeHtml(text) {
        return String(text === null || text === undefined ? '' : text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    /**
     * 反转义（对应 PHP html_entity_decode，&amp; 最后处理避免二次解码）
     * @param {string} text
     * @returns {string}
     */
    function decodeHtml(text) {
        return String(text)
            .replace(/&lt;/g, '<')
            .replace(/&gt;/g, '>')
            .replace(/&quot;/g, '"')
            .replace(/&#0*39;/g, "'")
            .replace(/&amp;/g, '&');
    }

    /**
     * 行内语法（输入为已转义文本）
     * @param {string} text
     * @returns {string}
     */
    function inline(text) {
        var codes = [];
        text = text.replace(/`([^`\n]+)`/g, function (all, code) {
            codes.push('<code>' + code + '</code>');
            return '\u0001IC' + (codes.length - 1) + '\u0001';
        });
        text = text.replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>');
        text = text.replace(/__([^_\n]+)__/g, '<strong>$1</strong>');
        text = text.replace(/\*([^*\n]+)\*/g, '<em>$1</em>');
        // 链接：仅放行 http(s) / mailto / 站内相对地址
        text = text.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, function (all, label, url) {
            url = decodeHtml(url);
            if (!/^(https?:\/\/|mailto:|\/)/i.test(url)) {
                return label;
            }
            return '<a href="' + escapeHtml(url) + '" target="_blank" rel="noopener noreferrer">' + label + '</a>';
        });
        text = text.replace(/\u0001IC(\d+)\u0001/g, function (all, index) {
            return codes[Number(index)] || '';
        });
        return text;
    }

    /**
     * 渲染 Markdown 为安全 HTML
     * @param {string} text
     * @returns {string}
     */
    markdown.render = function (text) {
        text = String(text === null || text === undefined ? '' : text)
            .replace(/\r\n/g, '\n')
            .replace(/\r/g, '\n')
            .trim();
        if (text === '') {
            return '';
        }

        // 1) 提取代码块，避免行内解析破坏
        var codes = [];
        text = text.replace(/^```([a-zA-Z0-9_-]*)\n([\s\S]*?)\n```$/gm, function (all, lang, body) {
            var cls = lang ? ' class="language-' + escapeHtml(lang) + '"' : '';
            codes.push('<pre><code' + cls + '>' + escapeHtml(body) + '</code></pre>');
            return '\n\u0002CODE' + (codes.length - 1) + '\u0002\n';
        });

        // 2) 整段转义
        text = escapeHtml(text);

        // 3) 块级解析
        var html = [];
        var lines = text.split('\n');
        var count = lines.length;
        var i = 0;
        while (i < count) {
            var line = lines[i];
            var m;

            if (line.trim() === '') {
                i++;
                continue;
            }

            if ((m = line.trim().match(/^\u0002CODE(\d+)\u0002$/))) {
                html.push(codes[Number(m[1])] || '');
                i++;
                continue;
            }

            if ((m = line.trim().match(/^(#{1,6})\s+(.*)$/))) {
                var level = m[1].length;
                html.push('<h' + level + '>' + inline(m[2]) + '</h' + level + '>');
                i++;
                continue;
            }

            if (/^(-{3,}|\*{3,}|_{3,})$/.test(line.trim())) {
                html.push('<hr>');
                i++;
                continue;
            }

            if ((m = line.match(/^&gt;\s?(.*)$/))) {
                var quotes = [m[1]];
                i++;
                while (i < count && (m = lines[i].match(/^&gt;\s?(.*)$/))) {
                    quotes.push(m[1]);
                    i++;
                }
                html.push('<blockquote>' + inline(quotes.join('\n')) + '</blockquote>');
                continue;
            }

            if ((m = line.match(/^\s*[-*+]\s+(.*)$/))) {
                var items = [m[1]];
                i++;
                while (i < count && (m = lines[i].match(/^\s*[-*+]\s+(.*)$/))) {
                    items.push(m[1]);
                    i++;
                }
                html.push('<ul>' + items.map(function (item) {
                    return '<li>' + inline(item) + '</li>';
                }).join('') + '</ul>');
                continue;
            }

            if ((m = line.match(/^\s*\d+\.\s+(.*)$/))) {
                var oitems = [m[1]];
                i++;
                while (i < count && (m = lines[i].match(/^\s*\d+\.\s+(.*)$/))) {
                    oitems.push(m[1]);
                    i++;
                }
                html.push('<ol>' + oitems.map(function (item) {
                    return '<li>' + inline(item) + '</li>';
                }).join('') + '</ol>');
                continue;
            }

            // 段落：连续非空且非块级起始行合并，内部换行转 <br>
            var parts = [line];
            i++;
            while (i < count && lines[i].trim() !== ''
                && !/^(#{1,6}\s|&gt;\s?|```|\u0002CODE|\s*[-*+]\s+|\s*\d+\.\s+|-{3,}$|\*{3,}$|_{3,}$)/.test(lines[i])) {
                parts.push(lines[i]);
                i++;
            }
            html.push('<p>' + parts.map(function (part) {
                return inline(part);
            }).join('<br>') + '</p>');
        }

        return html.join('\n');
    };

    /**
     * 去掉 Markdown 标记，生成纯文本摘要
     * @param {string} text
     * @param {number} [limit]
     * @returns {string}
     */
    markdown.plain = function (text, limit) {
        text = String(text === null || text === undefined ? '' : text);
        text = text.replace(/```[\s\S]*?```/g, ' ')
            .replace(/[#>*_`~\-]+/g, ' ')
            .replace(/\[([^\]]*)\]\([^)]*\)/g, '$1')
            .replace(/\s+/g, ' ')
            .trim();
        limit = limit || 120;
        return text.length > limit ? text.slice(0, limit) : text;
    };

    /**
     * 在选区两侧包裹标记
     * @param {jQuery} el
     * @param {string} before
     * @param {string} after
     * @param {string} placeholder
     * @returns {void}
     */
    function wrapSelection(el, before, after, placeholder) {
        var ta = el[0];
        var value = el.val();
        var start = ta.selectionStart;
        var end = ta.selectionEnd;
        var selected = value.slice(start, end);
        var inner = selected || placeholder || '';
        var innerStart = start + before.length;
        replaceRange(el, start, end, before + inner + after, innerStart, innerStart + inner.length);
    }

    /**
     * 替换选区并设置光标
     * @param {jQuery} el
     * @param {number} start
     * @param {number} end
     * @param {string} text
     * @param {number} [selStart]
     * @param {number} [selEnd]
     * @returns {void}
     */
    function replaceRange(el, start, end, text, selStart, selEnd) {
        var ta = el[0];
        var value = el.val();
        el.val(value.slice(0, start) + text + value.slice(end));
        ta.focus();
        var s = selStart === undefined ? start + text.length : selStart;
        var e = selEnd === undefined ? s : selEnd;
        if (ta.setSelectionRange) {
            ta.setSelectionRange(s, e);
        }
    }

    /**
     * 行首前缀（列表 / 引用 / 标题），已全部带前缀时移除
     * @param {jQuery} el
     * @param {string} type
     * @returns {void}
     */
    function prefixLines(el, type) {
        var ta = el[0];
        var value = el.val();
        var start = ta.selectionStart;
        var end = ta.selectionEnd;
        var lineStart = value.lastIndexOf('\n', Math.max(start - 1, 0)) + 1;
        var lineEnd = value.indexOf('\n', end);
        if (lineEnd < 0) {
            lineEnd = value.length;
        }
        var lines = value.slice(lineStart, lineEnd).split('\n');
        var pattern = {
            ul: /^\s*[-*+]\s+/,
            ol: /^\s*\d+\.\s+/,
            quote: /^\s*>\s?/,
            heading: /^\s*#{1,6}\s+/
        }[type];
        var removing = lines.every(function (line) {
            return pattern.test(line);
        });
        var out = lines.map(function (line, index) {
            if (removing) {
                return line.replace(pattern, '');
            }
            if (type === 'ol') {
                return (index + 1) + '. ' + line;
            }
            if (type === 'quote') {
                return '> ' + line;
            }
            if (type === 'heading') {
                return '## ' + line;
            }
            return '- ' + line;
        });
        var text = out.join('\n');
        replaceRange(el, lineStart, lineEnd, text, lineStart, lineStart + text.length);
    }

    /**
     * Tab / Shift+Tab 缩进
     * @param {jQuery} el
     * @param {boolean} outdent
     * @returns {void}
     */
    function indent(el, outdent) {
        var ta = el[0];
        var value = el.val();
        var start = ta.selectionStart;
        var end = ta.selectionEnd;

        if (start === end) {
            if (!outdent) {
                replaceRange(el, start, end, '  ', start + 2, start + 2);
                return;
            }
            var match = value.slice(0, start).match(/ {1,2}$/);
            if (match) {
                replaceRange(el, start - match[0].length, start, '', start - match[0].length, start - match[0].length);
            }
            return;
        }

        var lineStart = value.lastIndexOf('\n', Math.max(start - 1, 0)) + 1;
        var lineEnd = value.indexOf('\n', end);
        if (lineEnd < 0) {
            lineEnd = value.length;
        }
        var lines = value.slice(lineStart, lineEnd).split('\n');
        var text = lines.map(function (line) {
            if (!outdent) {
                return '  ' + line;
            }
            return line.replace(/^ {1,2}/, '');
        }).join('\n');
        replaceRange(el, lineStart, lineEnd, text, lineStart, lineStart + text.length);
    }

    /**
     * 执行工具栏动作
     * @param {jQuery} el
     * @param {string} action
     * @returns {void}
     */
    function applyAction(el, action) {
        var ta = el[0];
        var value = el.val();
        var start = ta.selectionStart;
        var end = ta.selectionEnd;
        var selected = value.slice(start, end);

        if (action === 'bold') {
            wrapSelection(el, '**', '**', '加粗文字');
        } else if (action === 'italic') {
            wrapSelection(el, '*', '*', '斜体文字');
        } else if (action === 'code') {
            wrapSelection(el, '`', '`', '代码');
        } else if (action === 'codeblock') {
            var body = (selected || '在此输入代码').replace(/\n+$/, '');
            replaceRange(el, start, end, '```\n' + body + '\n```', start + 4, start + 4 + body.length);
        } else if (action === 'link') {
            var label = selected || '链接文字';
            var urlStart = start + label.length + 3;
            replaceRange(el, start, end, '[' + label + '](https://)', urlStart, urlStart + 8);
        } else if (action === 'hr') {
            replaceRange(el, start, end, '\n\n---\n\n');
        } else {
            prefixLines(el, action);
        }
    }

    /**
     * 初始化单个 textarea 为 Markdown 编辑器
     * @param {Element|string} textarea
     * @returns {jQuery|null}
     */
    markdown.create = function (textarea) {
        var $ = FA.$;
        if (!$) {
            return null;
        }
        var el = $(textarea);
        if (!el.length || el.data('fa-markdown-inited')) {
            return null;
        }
        el.data('fa-markdown-inited', true);
        if (!el.hasClass('fa-markdown-input')) {
            el.addClass('fa-markdown-input');
        }
        if (!el.attr('rows')) {
            el.attr('rows', 12);
        }

        var actions = [
            {action: 'bold', label: 'B', title: '加粗（Ctrl+B）', cls: ' fa-md-btn-bold'},
            {action: 'italic', label: '<em>I</em>', title: '斜体（Ctrl+I）', cls: ' fa-md-btn-italic'},
            {action: 'heading', label: 'H', title: '标题', cls: ''},
            {action: 'quote', label: '&gt;', title: '引用', cls: ''},
            {action: 'code', label: '&lt;/&gt;', title: '行内代码', cls: ''},
            {action: 'codeblock', label: '{ }', title: '代码块', cls: ''},
            {action: 'ul', label: '列表', title: '无序列表', cls: ''},
            {action: 'ol', label: '1.', title: '有序列表', cls: ''},
            {action: 'link', label: '链接', title: '插入链接', cls: ''},
            {action: 'hr', label: '—', title: '分割线', cls: ''}
        ];
        var toolbar = actions.map(function (item) {
            return '<button type="button" class="fa-md-btn' + item.cls + '" data-md-action="'
                + item.action + '" title="' + item.title + '">' + item.label + '</button>';
        }).join('');
        toolbar += '<span class="fa-md-btn-spacer"></span>'
            + '<button type="button" class="fa-md-btn fa-md-btn-mode" data-md-action="preview" title="切换预览">预览</button>';

        var $editor = $('<div class="fa-markdown-editor">'
            + '<div class="fa-markdown-toolbar">' + toolbar + '</div>'
            + '<div class="fa-markdown-main"></div>'
            + '</div>');
        el.before($editor);
        var $main = $editor.find('.fa-markdown-main');
        $main.append(el);
        $main.append('<div class="fa-markdown-preview fa-markdown-body" style="display:none"></div>');

        var $preview = $main.find('.fa-markdown-preview');
        var $toggle = $editor.find('[data-md-action="preview"]');

        function togglePreview(force) {
            var show = force === undefined ? !$editor.hasClass('fa-markdown-previewing') : !!force;
            $editor.toggleClass('fa-markdown-previewing', show);
            if (show) {
                $preview.html(markdown.render(el.val()));
            }
            $preview.toggle(show);
            $toggle.text(show ? '编辑' : '预览').toggleClass('fa-md-btn-active', show);
        }

        el.on('input propertychange', function () {
            if ($editor.hasClass('fa-markdown-previewing')) {
                $preview.html(markdown.render(el.val()));
            }
        });

        el.on('keydown', function (e) {
            if (e.key === 'Tab' && !e.ctrlKey && !e.altKey && !e.metaKey) {
                e.preventDefault();
                indent(el, e.shiftKey);
                return;
            }
            if ((e.ctrlKey || e.metaKey) && !e.shiftKey) {
                var key = String(e.key || '').toLowerCase();
                if (key === 'b') {
                    e.preventDefault();
                    applyAction(el, 'bold');
                } else if (key === 'i') {
                    e.preventDefault();
                    applyAction(el, 'italic');
                }
            }
        });

        $editor.on('click', '[data-md-action]', function () {
            var action = $(this).attr('data-md-action');
            if (action === 'preview') {
                togglePreview();
                return;
            }
            applyAction(el, action);
            el.trigger('input');
        });

        return $editor;
    };

    /**
     * 自动初始化 [data-fa-markdown] / [data-markdown] 文本域
     * @param {string|Element} [scope]
     * @returns {void}
     */
    markdown.init = function (scope) {
        var $ = FA.$;
        if (!$) {
            return;
        }
        $(scope || document).find('textarea[data-fa-markdown],textarea[data-markdown]').each(function () {
            markdown.create(this);
        });
    };

    FA.markdown = markdown;
    return markdown;
});