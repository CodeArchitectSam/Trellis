function escapeHtml(text: string): string {
    return text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function sanitizeHref(raw: string): string | null {
    const trimmed = raw.trim();

    if (/^(https?:\/\/|mailto:|\/)/i.test(trimmed)) {
        return escapeHtml(trimmed);
    }

    return null;
}

function renderInline(raw: string): string {
    const codeSpans: string[] = [];
    let text = raw.replace(/`([^`]+)`/g, (_match, code: string) => {
        const index = codeSpans.length;
        codeSpans.push(
            `<code class="rounded bg-muted px-1 py-0.5 font-mono text-[0.85em]">${escapeHtml(code)}</code>`,
        );

        return `\uE000CODE${index}\uE000`;
    });

    text = escapeHtml(text);

    text = text.replace(
        /@\[([^\]]+)\]\(user:\d+\)/g,
        (_match, name: string) =>
            `<span class="inline-flex items-center rounded bg-primary/10 px-1 py-0.5 text-[0.9em] font-medium text-primary">@${name}</span>`,
    );

    text = text.replace(
        /\[([^\]]+)\]\(([^)\s]+)\)/g,
        (_match, label: string, url: string) => {
            const safeUrl = sanitizeHref(url);

            if (safeUrl === null) {
                return label;
            }

            return `<a href="${safeUrl}" target="_blank" rel="noopener noreferrer" class="text-primary underline underline-offset-2 hover:opacity-80">${label}</a>`;
        },
    );

    text = text
        .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
        .replace(/__([^_]+)__/g, '<strong>$1</strong>')
        .replace(/~~([^~]+)~~/g, '<del>$1</del>')
        .replace(/(^|[^*])\*([^*\n]+)\*(?!\*)/g, '$1<em>$2</em>')
        .replace(/(^|[^_])_([^_\n]+)_(?!_)/g, '$1<em>$2</em>');

    return text.replace(
        /\uE000CODE(\d+)\uE000/g,
        (_match, index: string) => codeSpans[Number(index)] ?? '',
    );
}

/**
 * Render untrusted Markdown text into sanitized HTML for issue descriptions and comments.
 */
export function renderMarkdown(source: string): string {
    const normalized = source.replace(/\r\n?/g, '\n').trim();

    if (normalized === '') {
        return '';
    }

    const codeBlocks: string[] = [];
    const withPlaceholders = normalized.replace(
        /```([a-zA-Z0-9_-]*)\n([\s\S]*?)```/g,
        (_match, _lang: string, code: string) => {
            const index = codeBlocks.length;
            const trimmedCode = code.replace(/\n$/, '');
            codeBlocks.push(
                `<pre class="overflow-x-auto rounded-lg border border-border bg-muted/60 p-3 font-mono text-xs leading-relaxed"><code>${escapeHtml(trimmedCode)}</code></pre>`,
            );

            return `\n\uE000BLOCK${index}\uE000\n`;
        },
    );

    const lines = withPlaceholders.split('\n');
    const html: string[] = [];
    let paragraph: string[] = [];
    let listKind: 'ul' | 'ol' | null = null;
    let listItems: string[] = [];
    let quoteLines: string[] = [];

    const flushParagraph = (): void => {
        if (paragraph.length === 0) {
            return;
        }

        html.push(
            `<p class="leading-relaxed">${paragraph.map(renderInline).join('<br />')}</p>`,
        );
        paragraph = [];
    };

    const flushList = (): void => {
        if (listKind === null || listItems.length === 0) {
            listKind = null;
            listItems = [];

            return;
        }

        const listClass =
            listKind === 'ul'
                ? 'list-disc space-y-1 pl-5'
                : 'list-decimal space-y-1 pl-5';
        html.push(
            `<${listKind} class="${listClass}">${listItems.join('')}</${listKind}>`,
        );
        listKind = null;
        listItems = [];
    };

    const flushQuote = (): void => {
        if (quoteLines.length === 0) {
            return;
        }

        html.push(
            `<blockquote class="border-l-2 border-border pl-3 text-muted-foreground italic">${quoteLines.map(renderInline).join('<br />')}</blockquote>`,
        );
        quoteLines = [];
    };

    for (const line of lines) {
        const trimmed = line.trim();

        const blockMatch = /^\uE000BLOCK(\d+)\uE000$/.exec(trimmed);
        if (blockMatch !== null) {
            flushParagraph();
            flushList();
            flushQuote();
            html.push(codeBlocks[Number(blockMatch[1])] ?? '');
            continue;
        }

        if (trimmed === '') {
            flushParagraph();
            flushList();
            flushQuote();
            continue;
        }

        if (/^(-{3,}|\*{3,}|_{3,})$/.test(trimmed)) {
            flushParagraph();
            flushList();
            flushQuote();
            html.push('<hr class="my-2 border-border" />');
            continue;
        }

        const headingMatch = /^(#{1,4})\s+(.+)$/.exec(trimmed);
        if (headingMatch !== null) {
            flushParagraph();
            flushList();
            flushQuote();
            const level = headingMatch[1].length;
            const sizes: Record<number, string> = {
                1: 'text-base font-semibold',
                2: 'text-sm font-semibold',
                3: 'text-sm font-medium',
                4: 'text-xs font-semibold uppercase tracking-wide',
            };
            html.push(
                `<h${level} class="${sizes[level] ?? 'text-sm font-semibold'}">${renderInline(headingMatch[2])}</h${level}>`,
            );
            continue;
        }

        const quoteMatch = /^>\s?(.*)$/.exec(trimmed);
        if (quoteMatch !== null) {
            flushParagraph();
            flushList();
            quoteLines.push(quoteMatch[1]);
            continue;
        }

        flushQuote();

        const ulMatch = /^[-*+]\s+(.+)$/.exec(trimmed);
        if (ulMatch !== null) {
            flushParagraph();
            if (listKind !== 'ul') {
                flushList();
                listKind = 'ul';
            }
            listItems.push(`<li>${renderInline(ulMatch[1])}</li>`);
            continue;
        }

        const olMatch = /^\d+\.\s+(.+)$/.exec(trimmed);
        if (olMatch !== null) {
            flushParagraph();
            if (listKind !== 'ol') {
                flushList();
                listKind = 'ol';
            }
            listItems.push(`<li>${renderInline(olMatch[1])}</li>`);
            continue;
        }

        flushList();
        paragraph.push(line);
    }

    flushParagraph();
    flushList();
    flushQuote();

    return html.join('\n');
}
