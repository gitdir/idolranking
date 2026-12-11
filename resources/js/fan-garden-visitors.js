const visitors = document.querySelector('[data-garden-visitors]');
const dialog = visitors?.querySelector('#garden-visitor-delete');

if (dialog) {
    const form = dialog.querySelector('form');
    const cancel = dialog.querySelector('[data-visitor-delete-cancel]');
    const submit = form.querySelector('[type="submit"]');
    let selected = null;
    let pending = false;

    visitors.addEventListener('click', event => {
        const button = event.target.closest('[data-visitor-delete]');
        if (!button || pending) return;
        selected = button;
        dialog.showModal();
    });
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => { if (pending) event.preventDefault(); });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (!selected || pending) return;
        pending = submit.disabled = cancel.disabled = true;
        try {
            const response = await fetch(selected.dataset.visitorDelete, {
                method: 'DELETE', credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': form.elements._token.value },
            });
            if (!response.ok) throw new Error();
            selected.closest('li').remove();
            if (!visitors.querySelector('.fan-garden-visitor-list li')) {
                visitors.querySelector('.fan-garden-visitor-list').remove();
                const empty = document.createElement('p');
                empty.className = 'fan-garden-note';
                empty.textContent = visitors.dataset.empty;
                visitors.querySelector('h2').after(empty);
            }
            dialog.close();
            selected = null;
        } catch {
            window.alert(form.dataset.error);
        } finally {
            pending = submit.disabled = cancel.disabled = false;
        }
    });
}
