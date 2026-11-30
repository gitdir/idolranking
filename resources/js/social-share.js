document.querySelectorAll('[data-social-share-open]').forEach((trigger) => {
    const dialog = document.getElementById(trigger.getAttribute('aria-controls'));
    const url = dialog.querySelector('[data-social-share-url]');
    const copy = dialog.querySelector('[data-social-share-copy]');
    const status = dialog.querySelector('[data-social-share-status]');
    const native = dialog.querySelector('[data-social-share-native]');
    const shareData = { title: dialog.dataset.title, url: url.value };
    let pointerOnBackdrop = false;

    native.hidden = typeof navigator.share !== 'function'
        || (typeof navigator.canShare === 'function' && !navigator.canShare(shareData));

    trigger.addEventListener('click', () => {
        status.textContent = '';
        dialog.showModal();
    });
    dialog.addEventListener('close', () => trigger.focus());
    dialog.addEventListener('pointerdown', (event) => {
        pointerOnBackdrop = event.target === dialog;
    });
    dialog.addEventListener('click', (event) => {
        if (pointerOnBackdrop && event.target === dialog) dialog.close();
    });
    url.addEventListener('click', () => url.select());

    copy.addEventListener('click', async () => {
        status.textContent = '';
        try {
            await navigator.clipboard.writeText(url.value);
        } catch {
            url.focus();
            url.select();
            if (!document.execCommand('copy')) {
                status.textContent = dialog.dataset.copyError;
                return;
            }
            copy.focus();
        }
        status.textContent = dialog.dataset.copied;
    });

    native.addEventListener('click', async () => {
        try {
            await navigator.share(shareData);
        } catch (error) {
            if (error.name !== 'AbortError') {
                url.focus();
                url.select();
            }
        }
    });
});
