import suneditor, { plugins } from 'suneditor';
import ko from 'suneditor/langs/ko';
import 'suneditor/css/editor';

// Shared admin editor configuration based on OpenDamoa's RichTextEditor.
const editors = new WeakMap();

export function createAdminRichTextEditor(element, initialHtml = '') {
    const editor = suneditor.create(element, {
        lang: ko,
        height: '320px',
        fontSize: { sizeUnit: 'px', unitMap: { px: { default: 13, inc: 1, min: 8, max: 72, list: [8, 10, 12, 13, 14, 16, 18, 20, 22, 26, 28, 36, 48, 72] } } },
        plugins: [plugins.fontSize, plugins.fontColor, plugins.blockStyle, plugins.align, plugins.list, plugins.link, plugins.table],
        buttonList: [['undo', 'redo'], ['fontSize', 'fontColor'], ['bold', 'italic', 'underline', 'strike'], ['blockStyle'], ['align', 'list'], ['link', 'table'], ['codeView']],
        blockStyle: { items: ['p', 'h1', 'h2', 'h3', 'h4'] },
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
