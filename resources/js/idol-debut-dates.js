document.querySelectorAll('[data-debut-date-editor]').forEach((editor) => {
    const list = editor.querySelector('[data-debut-date-list]');
    const template = editor.querySelector('[data-debut-date-template]');
    const addButton = editor.querySelector('[data-add-debut-date]');
    let nextIndex = Number(editor.dataset.nextIndex || 0);

    editor.addEventListener('click', (event) => {
        const removeButton = event.target.closest('[data-remove-debut-date]');
        if (removeButton) {
            removeButton.closest('[data-debut-date-row]').remove();
            return;
        }
        if (!event.target.closest('[data-add-debut-date]')) return;

        const row = template.content.firstElementChild.cloneNode(true);
        [row, ...row.querySelectorAll('*')].forEach((element) => {
            [...element.attributes].forEach((attribute) => {
                if (attribute.value.includes('__INDEX__')) {
                    element.setAttribute(attribute.name, attribute.value.replaceAll('__INDEX__', String(nextIndex)));
                }
            });
        });
        nextIndex += 1;
        list.append(row);
        window.initializeCountryPicker?.(row.querySelector('[data-country-picker]'));
    });
});

const monthNames = JSON.parse(document.querySelector('[data-idol-date-months]')?.textContent ?? '{}');

const normalizeDate = (value) => {
    const input = value.normalize('NFKC').trim().toLowerCase()
        .replace(/^([0-9]{4}(?:\s*\.\s*[0-9]{1,2}){1,2})\s*\.$/u, '$1');
    const numeric = /^([0-9]{4})(?:\s*([-/.])\s*([0-9]{1,2})(?:\s*\2\s*([0-9]{1,2}))?)?$/.exec(input);
    const suffixes = /^([0-9]{4})\s*[年년](?:\s*([0-9]{1,2})\s*[月월](?:\s*([0-9]{1,2})\s*[日일])?)?$/u.exec(input);
    const monthFirst = /^(\p{L}+)\.?\s+([0-9]{1,2}),?\s+([0-9]{4})$/u.exec(input);
    const yearLast = /^(?:([0-9]{1,2})\s+(?:de\s+)?)?(\p{L}+)\.?\s+(?:de\s+)?([0-9]{4})$/u.exec(input);
    let year;
    let month;
    let day;

    if (numeric) [, year, , month, day] = numeric;
    else if (suffixes) [, year, month, day] = suffixes;
    else if (monthFirst || yearLast) {
        let name;
        if (monthFirst) [, name, day, year] = monthFirst;
        else [, day, name, year] = yearLast;
        month = Object.keys(monthNames).find((key) => monthNames[key].split(' ').includes(name));
        if (!month) return null;
    } else return null;

    const date = new Date(0);
    date.setUTCFullYear(Number(year), Number(month ?? 1) - 1, Number(day ?? 1));
    if (Number(year) < 1 || date.getUTCFullYear() !== Number(year)
        || date.getUTCMonth() + 1 !== Number(month ?? 1) || date.getUTCDate() !== Number(day ?? 1)) return null;

    return [year, month?.padStart(2, '0'), day?.padStart(2, '0')].filter(Boolean).join('-');
};

const normalizeInput = (input) => {
    const value = normalizeDate(input.value);
    if (value) input.value = value;
    const picker = input.closest('[data-iso-date-control]')?.querySelector('[data-iso-date-picker]');
    if (picker) picker.value = value?.length === 10 ? value : '';
};

document.querySelectorAll('[data-iso-date-text]').forEach(normalizeInput);
document.addEventListener('focusout', (event) => {
    if (event.target.matches('[data-iso-date-text]')) normalizeInput(event.target);
});

document.addEventListener('paste', (event) => {
    const input = event.target;
    if (!input.matches('[data-iso-date-text]') || !event.clipboardData) return;

    const text = event.clipboardData.getData('text');
    const candidate = input.value.slice(0, input.selectionStart) + text + input.value.slice(input.selectionEnd);
    const normalized = normalizeDate(candidate);
    if (!normalized) return;

    event.preventDefault();
    input.value = normalized;
    normalizeInput(input);
    input.dispatchEvent(new Event('input', { bubbles: true }));
});

document.addEventListener('change', (event) => {
    const picker = event.target.closest('[data-iso-date-picker]');
    if (picker) {
        const control = picker.closest('[data-iso-date-control]');
        control.querySelector('[data-iso-date-text]').value = picker.value;
    }
});

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-open-iso-date-picker]');
    if (!button) return;

    const control = button.closest('[data-iso-date-control]');
    normalizeInput(control.querySelector('[data-iso-date-text]'));
    const picker = control.querySelector('[data-iso-date-picker]');
    try {
        if (typeof picker.showPicker === 'function') picker.showPicker();
        else {
            picker.focus({ preventScroll: true });
            picker.click();
        }
    } catch {
        picker.focus({ preventScroll: true });
        picker.click();
    }
});
