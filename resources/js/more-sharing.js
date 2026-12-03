export function bindMoreSharing(button, shareData, copy) {
    button.hidden = false;
    button.addEventListener('click', async () => {
        if (typeof navigator.share === 'function'
            && (typeof navigator.canShare !== 'function' || navigator.canShare(shareData))) {
            try {
                await navigator.share(shareData);
                return;
            } catch (error) {
                if (error.name === 'AbortError') return;
            }
        }
        copy();
    });
}
