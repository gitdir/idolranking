const shop = document.querySelector('#garden-shop');
const filters = shop?.querySelector('[data-shop-filters]');
const grid = shop?.querySelector('[data-shop-grid]');

filters?.addEventListener('click', event => {
    const filter = event.target.closest('[data-shop-filter]');
    if (!filter) return;
    for (const button of filters.querySelectorAll('button')) {
        button.classList.toggle('is-active', button === filter);
        button.setAttribute('aria-pressed', String(button === filter));
    }
    for (const card of grid.children) {
        card.hidden = !!filter.dataset.shopFilter && card.dataset.shopCategory !== filter.dataset.shopFilter;
    }
    grid.scrollTop = 0;
});

const dialog = shop?.querySelector('#garden-purchase-dialog');
if (dialog) {
    const form = dialog.querySelector('form');
    const error = dialog.querySelector('[data-shop-error]');
    const submit = form.querySelector('[type="submit"]');
    const cancel = form.querySelector('[data-shop-cancel]');
    const garden = shop.closest('.fan-garden-page');
    // Keep the same key after an uncertain response, even if the buyer closes the dialog.
    const requestKeys = new Map();
    let product;
    let pending = false;

    grid.addEventListener('click', event => {
        const button = event.target.closest('[data-shop-buy]');
        if (!button || pending) return;
        product = button;
        const card = button.closest('[data-shop-category]');
        dialog.querySelector('[data-shop-confirm-image]').src = card.querySelector('img').src;
        dialog.querySelector('[data-shop-confirm-name]').textContent = card.querySelector('[data-shop-name]').textContent;
        dialog.querySelector('[data-shop-confirm-duration]').textContent = card.querySelector('[data-shop-duration]').textContent;
        dialog.querySelector('[data-shop-confirm-price]').textContent = card.querySelector('[data-shop-price]').textContent;
        submit.disabled = false;
        error.hidden = true;
        dialog.showModal();
    });
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => { if (pending) event.preventDefault(); });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (pending || submit.disabled || !product) return;
        pending = submit.disabled = cancel.disabled = true;
        error.hidden = true;
        const id = product.dataset.shopBuy;
        let staleProduct = false;
        try {
            if (!requestKeys.has(id)) {
                const bytes = crypto.getRandomValues(new Uint8Array(16));
                requestKeys.set(id, Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join(''));
            }
            const response = await fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json', 'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': form.elements._token.value,
                },
                body: JSON.stringify({
                    item_id: id, price: product.dataset.price,
                    duration_days: product.dataset.duration || null, request_key: requestKeys.get(id),
                }),
            });
            if (response.status === 401) {
                dialog.close();
                document.dispatchEvent(new CustomEvent('idolranking:sign-in'));
                return;
            }
            const result = await response.json();
            if (!response.ok) {
                staleProduct = response.status === 409;
                if (staleProduct) product.disabled = true;
                if ([409, 422].includes(response.status)) requestKeys.delete(id);
                error.textContent = [409, 422].includes(response.status) ? result.message : form.dataset.error;
                error.hidden = false;
                return;
            }
            if (!Number.isInteger(result.balance)) throw new Error();
            requestKeys.delete(id);
            for (const balance of document.querySelectorAll('[data-member-heart-balance]')) {
                balance.textContent = result.balance.toLocaleString(document.documentElement.lang);
            }
            if (result.inventory_item && garden.querySelector('[data-garden-inventory-dialog]') && shop.dataset.ownGarden === 'true') {
                garden.dispatchEvent(new CustomEvent('garden:inventory-purchase', { detail: result.inventory_item }));
            }
            dialog.close();
            document.dispatchEvent(new CustomEvent('idolranking:notify', {
                detail: { message: form.dataset.success },
            }));
        } catch {
            error.textContent = form.dataset.error;
            error.hidden = false;
        } finally {
            pending = cancel.disabled = false;
            submit.disabled = staleProduct;
        }
    });
}
