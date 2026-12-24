/**
 * Small, dependency-free markdown renderer for Mijan AI replies.
 * Escapes all HTML first, then applies a safe subset of markdown (headings, lists, bold,
 * italics, inline code, fenced code blocks, links and paragraphs).
 */
function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#39;');
}

function renderInline(text) {
    const codeSpans = [];
    let out = escapeHtml(text).replace(/`([^`\n]+)`/g, (match, code) => {
        codeSpans.push(`<code>${code}</code>`);

        return `\u0000CODE${codeSpans.length - 1}\u0000`;
    });

    out = out.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
    out = out.replace(/__([^_]+)__/g, '<strong>$1</strong>');
    out = out.replace(/(^|[^*])\*([^*\n]+)\*(?!\*)/g, '$1<em>$2</em>');
    out = out.replace(/(^|[^_])_([^_\n]+)_(?!_)/g, '$1<em>$2</em>');
    out = out.replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');

    return out.replace(/\u0000CODE(\d+)\u0000/g, (match, index) => codeSpans[Number(index)] || '');
}

export function renderAiMarkdown(source) {
    const lines = String(source ?? '').replace(/\r\n?/g, '\n').split('\n');
    const html = [];
    let paragraph = [];
    let listType = null;
    let listItems = [];
    let codeLines = null;

    const flushParagraph = () => {
        if (paragraph.length === 0) {
            return;
        }

        html.push(`<p>${paragraph.map(renderInline).join('<br>')}</p>`);
        paragraph = [];
    };

    const flushList = () => {
        if (!listType) {
            return;
        }

        html.push(`<${listType}>${listItems.map((item) => `<li>${renderInline(item)}</li>`).join('')}</${listType}>`);
        listType = null;
        listItems = [];
    };

    const flushAll = () => {
        flushParagraph();
        flushList();
    };

    for (const line of lines) {
        if (codeLines !== null) {
            if (/^\s*```/.test(line)) {
                html.push(`<pre><code>${escapeHtml(codeLines.join('\n'))}</code></pre>`);
                codeLines = null;
            } else {
                codeLines.push(line);
            }

            continue;
        }

        if (/^\s*```/.test(line)) {
            flushAll();
            codeLines = [];
            continue;
        }

        if (/^\s*$/.test(line)) {
            flushAll();
            continue;
        }

        const heading = line.match(/^\s{0,3}(#{1,4})\s+(.+)$/);

        if (heading) {
            flushAll();
            const level = heading[1].length;
            html.push(`<h${level}>${renderInline(heading[2].trim())}</h${level}>`);
            continue;
        }

        if (/^\s*([-*_])\1{2,}\s*$/.test(line)) {
            flushAll();
            html.push('<hr>');
            continue;
        }

        const unordered = line.match(/^\s*[-*•]\s+(.+)$/);

        if (unordered) {
            flushParagraph();

            if (listType !== 'ul') {
                flushList();
                listType = 'ul';
            }

            listItems.push(unordered[1]);
            continue;
        }

        const ordered = line.match(/^\s*\d+[.)]\s+(.+)$/);

        if (ordered) {
            flushParagraph();

            if (listType !== 'ol') {
                flushList();
                listType = 'ol';
            }

            listItems.push(ordered[1]);
            continue;
        }

        flushList();
        paragraph.push(line.trim());
    }

    if (codeLines !== null) {
        html.push(`<pre><code>${escapeHtml(codeLines.join('\n'))}</code></pre>`);
    }

    flushAll();

    return html.join('');
}
