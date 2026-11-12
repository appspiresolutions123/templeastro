/**
 * Minimal, escaped markdown rendering for admin previews only
 * (headings, paragraphs, bullet/numbered lists, bold, italics, links).
 */
const escape = (text: string) =>
    text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

const inline = (text: string) =>
    escape(text)
        .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
        .replace(/\*(.+?)\*/g, '<em>$1</em>')
        .replace(
            /\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/g,
            '<a href="$2" rel="noopener" target="_blank" class="underline">$1</a>',
        );

export function renderMarkdown(source: string | null | undefined): string {
    const lines = (source ?? '').replace(/\r\n/g, '\n').split('\n');
    const html: string[] = [];
    let list: 'ul' | 'ol' | null = null;
    let paragraph: string[] = [];

    const flushParagraph = () => {
        if (paragraph.length) {
            html.push(`<p>${inline(paragraph.join(' '))}</p>`);
            paragraph = [];
        }
    };

    const closeList = () => {
        if (list) {
            html.push(`</${list}>`);
            list = null;
        }
    };

    for (const raw of lines) {
        const line = raw.trim();
        const heading = line.match(/^(#{1,4})\s+(.*)$/);
        const bullet = line.match(/^[-*]\s+(.*)$/);
        const numbered = line.match(/^\d+[.)]\s+(.*)$/);

        if (!line) {
            flushParagraph();
            closeList();
        } else if (heading) {
            flushParagraph();
            closeList();
            const level = Math.min(heading[1].length + 1, 4);
            html.push(`<h${level}>${inline(heading[2])}</h${level}>`);
        } else if (bullet || numbered) {
            flushParagraph();
            const kind = bullet ? 'ul' : 'ol';

            if (list !== kind) {
                closeList();
                html.push(`<${kind}>`);
                list = kind;
            }

            html.push(`<li>${inline((bullet ?? numbered)![1])}</li>`);
        } else {
            closeList();
            paragraph.push(line);
        }
    }

    flushParagraph();
    closeList();

    return html.join('');
}
