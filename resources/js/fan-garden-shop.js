const shop = document.querySelector('#garden-shop');
const filters = shop?.querySelector('[data-shop-filters]');
const grid = shop?.querySelector('[data-shop-grid]');
const empty = shop?.querySelector('[data-shop-empty]');
const sort = shop?.querySelector('[data-shop-sort]');
const pagination = shop?.querySelector('[data-shop-pagination]');
let stockVersion = 0;
let purchasing = false;
let page = 1;
let renderPage = () => {};

function applyFilter(filter) {
    for (const button of filters.querySelectorAll('button')) {
        button.classList.toggle('is-active', button === filter);
        button.setAttribute('aria-pressed', String(button === filter));
    }
    page = 1;
    renderPage();
}

function refreshCategories() {
    if (!filters) return;
    const available = new Set(Array.from(grid?.children ?? [])
        .filter(card => card.dataset.shopAvailable === 'true')
        .map(card => card.dataset.shopCategory));
    for (const button of filters.querySelectorAll('[data-shop-filter]')) {
        if (button.dataset.shopFilter) button.hidden = !available.has(button.dataset.shopFilter);
    }
    const active = filters.querySelector('.is-active');
    if (active?.hidden) applyFilter(filters.querySelector('[data-shop-filter=""]'));
}

function updateStock(card, stock) {
    const quantity = card.querySelector('[data-shop-stock]');
    const button = card.querySelector('[data-shop-action]');
    const soldOut = stock?.remaining_quantity === 0;
    card.dataset.shopAvailable = String(!!stock && !soldOut && !button.hasAttribute('data-shop-stale'));
    const limited = stock?.sales_limit > 0;
    const format = value => value.toLocaleString(document.documentElement.lang);
    quantity.hidden = !limited;
    quantity.querySelector('[data-shop-stock-count]').textContent = limited
        ? `${format(stock.remaining_quantity)} / ${format(stock.sales_limit)}` : '';
    button.disabled = !stock || soldOut || button.hasAttribute('data-shop-stale');
    button.textContent = soldOut ? shop.dataset.soldOutLabel : shop.dataset.purchaseLabel;
}

if (grid) {
    const cards = [...grid.children];
    let columns = 0;
    renderPage = () => {
        const count = Math.max(1, getComputedStyle(grid).gridTemplateColumns.split(' ').length);
        columns = count;
        const perPage = count * (window.matchMedia('(max-width: 959px)').matches ? 4 : 2);
        const category = filters.querySelector('.is-active')?.dataset.shopFilter ?? '';
        const matching = [...grid.children].filter(card => !category || card.dataset.shopCategory === category);
        const pageCount = Math.max(1, Math.ceil(matching.length / perPage));
        page = Math.min(page, pageCount);
        for (const card of cards) card.hidden = true;
        for (const card of matching.slice((page - 1) * perPage, page * perPage)) card.hidden = false;
        empty.hidden = matching.length !== 0;
        pagination.replaceChildren();
        pagination.hidden = pageCount === 1;
        if (pageCount > 1) {
            const addPage = (number, label, disabled = false, ariaLabel = label) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = label;
                button.dataset.page = number;
                button.disabled = disabled;
                button.setAttribute('aria-label', ariaLabel);
                if (number === page) {
                    button.className = 'is-active';
                    button.setAttribute('aria-current', 'page');
                }
                pagination.append(button);
            };
            addPage(page - 1, '‹', page === 1, pagination.dataset.previousLabel);
            for (let number = 1; number <= pageCount; number++) addPage(number, String(number));
            addPage(page + 1, '›', page === pageCount, pagination.dataset.nextLabel);
        }
    };
    pagination.addEventListener('click', event => {
        const button = event.target.closest('[data-page]');
        if (!button || button.disabled) return;
        page = Number(button.dataset.page);
        renderPage();
    });
    new ResizeObserver(() => {
        const next = getComputedStyle(grid).gridTemplateColumns.split(' ').length;
        if (next !== columns) renderPage();
    }).observe(grid);
    window.matchMedia('(max-width: 959px)').addEventListener('change', renderPage);
    const newest = (a, b) => b.dataset.shopRelease.localeCompare(a.dataset.shopRelease)
        || Number(b.dataset.shopItem) - Number(a.dataset.shopItem);
    const sortCards = () => {
        const ordered = [...cards].sort((a, b) => {
            if (sort.value === 'release') return newest(a, b);
            const difference = Number(a.dataset.shopPrice) - Number(b.dataset.shopPrice);
            return (sort.value === 'price_asc' ? difference : -difference) || newest(a, b);
        });
        grid.append(...ordered);
        page = 1;
        renderPage();
    };
    sort.addEventListener('change', sortCards);
    sortCards();
    let visible = false;
    let refreshing = false;
    const refreshStock = async () => {
        if (!visible || document.hidden || purchasing || refreshing) return;
        refreshing = true;
        const version = stockVersion;
        try {
            const response = await fetch(shop.dataset.stockUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) return;
            const stocks = await response.json();
            if (version !== stockVersion || purchasing) return;
            for (const card of grid.children) updateStock(card, stocks[card.dataset.shopItem]);
            refreshCategories();
        } catch {
            // Keep the last known stock and retry on the next visible poll.
        } finally {
            refreshing = false;
        }
    };
    new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        if (visible) refreshStock();
    }).observe(shop);
    document.addEventListener('visibilitychange', refreshStock);
    window.setInterval(refreshStock, 30_000);
}

filters?.addEventListener('click', event => {
    const filter = event.target.closest('[data-shop-filter]');
    if (!filter || filter.hidden) return;
    applyFilter(filter);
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
        if (!button || button.disabled || pending) return;
        product = button;
        const card = button.closest('[data-shop-category]');
        dialog.querySelector('[data-shop-confirm-image]').src = card.querySelector('img').src;
        dialog.querySelector('[data-shop-confirm-name]').textContent = card.querySelector('[data-shop-name]').textContent;
        dialog.querySelector('[data-shop-confirm-duration]').textContent = card.querySelector('[data-shop-duration]').textContent;
        dialog.querySelector('[data-shop-confirm-price]').textContent = card.querySelector('[data-shop-price]').textContent;
        submit.disabled = false;
        error.hidden = true;
        error.classList.remove('is-shortage');
        dialog.showModal();
    });
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => { if (pending) event.preventDefault(); });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (pending || submit.disabled || !product) return;
        pending = submit.disabled = cancel.disabled = true;
        purchasing = true;
        stockVersion++;
        error.hidden = true;
        error.classList.remove('is-shortage');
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
                if (result.stock) updateStock(product.closest('[data-shop-item]'), result.stock);
                else if (staleProduct) {
                    product.disabled = true;
                    product.setAttribute('data-shop-stale', '');
                    product.closest('[data-shop-item]').dataset.shopAvailable = 'false';
                }
                refreshCategories();
                if ([409, 422].includes(response.status)) requestKeys.delete(id);
                error.textContent = [409, 422].includes(response.status) ? result.message : form.dataset.error;
                error.classList.toggle('is-shortage', response.status === 422 && result.message === form.dataset.shortage);
                error.hidden = false;
                return;
            }
            if (!Number.isInteger(result.balance)) throw new Error();
            updateStock(product.closest('[data-shop-item]'), result.stock);
            refreshCategories();
            requestKeys.delete(id);
            for (const balance of document.querySelectorAll('[data-member-heart-balance]')) {
                balance.textContent = result.balance.toLocaleString(document.documentElement.lang);
            }
            if (garden.querySelector('[data-garden-inventory-dialog]') && shop.dataset.ownGarden === 'true') {
                for (const owned of result.inventory_items ?? (result.inventory_item ? [result.inventory_item] : [])) {
                    garden.dispatchEvent(new CustomEvent('garden:inventory-purchase', { detail: owned }));
                }
            }
            dialog.close();
            document.dispatchEvent(new CustomEvent('idolranking:notify', {
                detail: { message: result.inventory_item?.name
                    ? `${result.inventory_item.name} ${form.dataset.success}` : form.dataset.success },
            }));
        } catch {
            error.textContent = form.dataset.error;
            error.hidden = false;
        } finally {
            purchasing = false;
            pending = cancel.disabled = false;
            submit.disabled = staleProduct;
        }
    });
}
