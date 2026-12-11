for (const field of ['title', 'description']) {
    const editor = document.querySelector(`[data-garden-${field}-edit]`);
    if (!editor) continue;
    const display = document.querySelector(`[data-garden-${field}]`);
    const dialog = document.querySelector(`#garden-${field}-dialog`);
    const form = dialog.querySelector('form');
    const input = form.elements[field];
    const counter = form.querySelector('output');
    const save = form.querySelector('[type="submit"]');
    const cancel = form.querySelector('[data-garden-text-cancel]');
    const error = form.querySelector('[role="alert"]');
    const limit = Number(counter.dataset.limit);
    let saving = false;

    const count = () => {
        const length = [...input.value].length;
        counter.value = length + ' / ' + limit;
        save.disabled = saving || length > limit;
    };
    editor.addEventListener('click', () => {
        error.hidden = true;
        count();
        dialog.showModal();
    });
    input.addEventListener('input', count);
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
        if (event.target === dialog && !saving) dialog.close();
    });
    dialog.addEventListener('cancel', event => {
        if (saving) event.preventDefault();
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (save.disabled) return;
        saving = cancel.disabled = true;
        error.hidden = true;
        count();
        try {
            const response = await fetch(form.dataset.url, {
                method: 'PUT',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.dataset.csrf },
                body: JSON.stringify({ [field]: input.value.trim() }),
            });
            const result = await response.json();
            if (response.ok) {
                display.textContent = result[field];
                input.value = result[`custom_${field}`] ?? '';
                dialog.close();
            } else {
                error.textContent = result.errors?.[field]?.[0] ?? form.dataset.error;
                error.hidden = false;
            }
        } catch {
            error.textContent = form.dataset.error;
            error.hidden = false;
        } finally {
            saving = cancel.disabled = false;
            count();
        }
    });
}
