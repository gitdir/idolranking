const openOriginalImage = (image) => {
    window.open(image.dataset.originalSrc || image.src, '_blank', 'popup=yes,width=900,height=700,scrollbars=yes,resizable=yes,noopener,noreferrer');
};

document.querySelectorAll('img[data-idol-image-popup]').forEach((image) => {
    image.addEventListener('click', () => openOriginalImage(image));
    image.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        event.preventDefault();
        openOriginalImage(image);
    });
});

document.querySelectorAll('[data-cover-exclude]').forEach((button) => {
    const image = button.parentElement.querySelector('[data-idol-image-popup]');

    button.addEventListener('click', async () => {
        if (button.disabled || button.hidden || !window.confirm(button.dataset.confirm)) return;
        button.disabled = true;

        try {
            const response = await fetch(button.dataset.url, {
                method: 'PATCH',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': button.dataset.csrf,
                },
                body: JSON.stringify({ fan_post_idx: button.dataset.fanPostIdx }),
            });
            if (response.status === 409) {
                window.alert(button.dataset.stale);
                return;
            }
            if (!response.ok) throw new Error();

            const next = await response.json();
            image.src = next.url;
            image.dataset.originalSrc = next.original_url;
            button.dataset.fanPostIdx = next.fan_post_idx ?? '';
            if (!next.fan_post_idx) {
                if (next.url === document.querySelector('meta[name="default-image"]')?.content) {
                    image.alt = '';
                }
                button.hidden = true;
                image.focus();
            }
        } catch {
            window.alert(button.dataset.error);
        } finally {
            button.disabled = false;
        }
    });
});
