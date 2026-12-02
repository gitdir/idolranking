const guestbook = document.querySelector('#garden-guestbook');
const compose = guestbook?.querySelector('.fan-garden-guestbook-compose');

if (compose) {
    const body = compose.elements.guestbook_body;
    const counter = compose.querySelector('output');
    const error = compose.querySelector('[role="alert"]');
    const limit = Number(counter.dataset.max);
    const links = new RegExp(compose.dataset.linkPattern, 'iu');

    const count = () => {
        const length = [...body.value].length;
        counter.value = length + ' / ' + limit;
        return length;
    };
    const validate = () => {
        const length = count();
        const value = body.value.normalize('NFKC').replace(/[。｡．]/gu, '.').replace(/\p{Cf}/gu, '');
        const message = length > limit ? compose.dataset.lengthError : links.test(value) ? compose.dataset.linkError : '';
        error.textContent = message;
        error.hidden = !message;
        body.setAttribute('aria-invalid', String(Boolean(message)));
        return !message;
    };

    count();
    body.addEventListener('input', validate);
    compose.addEventListener('submit', event => {
        if (!validate()) {
            event.preventDefault();
            body.focus();
        }
    });
}

const deleteDialog = guestbook?.querySelector('#garden-guestbook-delete');
if (deleteDialog) {
    const form = deleteDialog.querySelector('form');
    const title = deleteDialog.querySelector('#garden-guestbook-delete-title');
    const submit = form.querySelector('button[type="submit"]');
    const deleteConfirm = title.textContent;
    const deleteLabel = submit.textContent;
    for (const button of guestbook.querySelectorAll('[data-guestbook-delete]')) {
        button.addEventListener('click', () => {
            form.action = button.dataset.guestbookDelete;
            title.textContent = button.dataset.confirm || deleteConfirm;
            submit.textContent = button.dataset.actionLabel || deleteLabel;
            deleteDialog.showModal();
        });
    }
    deleteDialog.querySelector('[data-guestbook-delete-cancel]').addEventListener('click', () => deleteDialog.close());
    deleteDialog.addEventListener('click', event => {
        if (event.target === deleteDialog) deleteDialog.close();
    });
}
