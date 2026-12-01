const editor = document.querySelector('[data-garden-title-edit]');

if (editor) {
    const title = document.querySelector('[data-garden-title]');
    const dialog = document.querySelector('#garden-title-dialog');
    const form = dialog.querySelector('form');
    const input = form.elements.title;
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
        input.value = title.textContent;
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
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.dataset.csrf },
                body: JSON.stringify({ title: input.value.trim() }),
            });
            const result = await response.json();
            if (response.ok) {
                title.textContent = result.title;
                dialog.close();
            } else {
                error.textContent = result.errors?.title?.[0] ?? form.dataset.error;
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
