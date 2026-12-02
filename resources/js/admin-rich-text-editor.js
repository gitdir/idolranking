import suneditor, { plugins } from 'suneditor';
import ko from 'suneditor/langs/ko';
import 'suneditor/css/editor';

// Shared admin editor configuration based on OpenDamoa's RichTextEditor.
const editors = new WeakMap();

function cleanLegalPaste(editor, { event, from }) {
    const html = event.clipboardData?.getData('text/html');
    if (!html) return;

    const template = document.createElement('template');
    template.innerHTML = html;
    const paragraphs = template.content.querySelectorAll('li > p');
    if (!paragraphs.length && (from === 'MS'
        || (from === 'GOOGLE' && !template.content.querySelector('a > *')))) {
        // Keep the editor's conversion of source-specific list and document markup.
        return;
    }

    // SunEditor moves a paragraph's children out of a list item in reverse order.
    // Flatten these wrappers in source order before running the same HTML cleaner.
    for (const paragraph of paragraphs) {
        let next = paragraph.nextSibling;
        while (next && (next.nodeType === Node.COMMENT_NODE
            || (next.nodeType === Node.TEXT_NODE && !next.textContent.trim()))) {
            next = next.nextSibling;
        }
        const nodes = [...paragraph.childNodes];
        if (next && !['BR', 'OL', 'UL'].includes(next.nodeName)) {
            nodes.push(document.createElement('br'));
        }
        paragraph.replaceWith(...nodes);
    }

    // Start with the clipboard HTML to keep links already supplied by the source.
    // The default auto-link pass can split a link whose text is nested in a span.
    return editor.$.html.clean(template.innerHTML, { forceFormat: false });
}

export function createAdminRichTextEditor(element, initialHtml = '') {
    const isLegalDocument = element.closest('[data-legal-editor]') !== null;
    const editor = suneditor.create(element, {
        lang: ko,
        height: '320px',
        fontSize: { sizeUnit: 'px', unitMap: { px: { default: 13, inc: 1, min: 8, max: 72, list: [8, 10, 12, 13, 14, 16, 18, 20, 22, 26, 28, 36, 48, 72] } } },
        plugins: [plugins.fontSize, plugins.fontColor, plugins.blockStyle, plugins.align, plugins.list, plugins.link, plugins.table],
        buttonList: [['undo', 'redo'], ['fontSize', 'fontColor'], ['bold', 'italic', 'underline', 'strike'], ['blockStyle'], ['align', 'list'], ['link', 'table'], ['codeView']],
        blockStyle: { items: ['p', 'h1', 'h2', 'h3', 'h4'] },
        ...(isLegalDocument && { events: { onPaste: (params) => cleanLegalPaste(editor, params) } }),
    });
    editor.$.html.set(initialHtml);
    editors.set(element, { editor, initialHtml: editor.$.html.get() });
    return editor;
}

export function hasUnsavedRichText(element) {
    const state = editors.get(element);
    if (!state) return false;
    state.editor.$.viewer.codeView(false);
    return state.editor.$.html.get() !== state.initialHtml;
}

export function mountAdminRichTextEditors() {
    document.querySelectorAll('[data-admin-rich-text]').forEach((field) => {
        const form = field.closest('form');
        const editor = createAdminRichTextEditor(field, field.value);
        form?.addEventListener('submit', () => {
            // Leaving source mode applies the latest HTML source to the visual document.
            editor.$.viewer.codeView(false);
            field.value = editor.$.html.get();
        });
    });

    document.querySelectorAll('[data-legal-locale]').forEach((locale) => {
        locale.addEventListener('change', () => {
            const field = locale.closest('form')?.querySelector('[data-admin-rich-text]');
            if (field && hasUnsavedRichText(field) && !window.confirm('저장하지 않은 변경 사항이 있습니다. 다른 언어로 이동할까요?')) {
                locale.value = locale.dataset.currentLocale;
                return;
            }
            window.location.href = `${locale.dataset.url}?locale=${encodeURIComponent(locale.value)}`;
        });
    });
}
