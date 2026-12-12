const garden = document.querySelector('[data-fan-garden-member]');
const dialog = garden?.querySelector('[data-garden-inventory-dialog]');

if (dialog) {
    const labels = JSON.parse(dialog.querySelector('[data-garden-inventory-labels]').textContent);
    const categories = JSON.parse(dialog.querySelector('[data-garden-inventory-categories]').textContent);
    const filters = dialog.querySelector('[data-garden-inventory-filters]');
    const grid = dialog.querySelector('[data-garden-inventory-grid]');
    const empty = dialog.querySelector('[data-garden-inventory-empty]');
    const pagination = dialog.querySelector('[data-garden-inventory-pagination]');
    const capacity = dialog.querySelector('[data-garden-inventory-capacity]');
    const canPlace = dialog.dataset.canPlace === 'true';
    let state = JSON.parse(garden.querySelector('[data-garden-state]').textContent);
    let category = 'all';
    let page = 1;
    let columns = 0;

    const selectedItems = () => state.inventory ?? [];
    const deleted = id => state.delete_items?.includes(id) ?? false;
    const placed = item => item.type === 'background'
        ? state.background_id === item.id
        : state.items.some(placement => placement.key === `item:${item.id}`);
    const expired = item => item.expires_at && Date.parse(item.expires_at) <= Date.now();
    const element = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };
    const days = (item) => {
        if (item.duration_days === null) return labels.permanent;
        if (!item.expires_at) return `${labels.duration}: ${item.duration_days} ${labels.days}`;
        const remaining = Math.max(0, Date.parse(item.expires_at) - Date.now());
        return remaining < 86400000
            ? `${labels.remaining}: < 1 ${labels.days}`
            : `${labels.remaining}: ${Math.ceil(remaining / 86400000)} ${labels.days}`;
    };

    function renderFilters() {
        filters.replaceChildren();
        const available = new Set(selectedItems().map(item => item.category));
        if (state.background_id !== null) available.add('backgrounds');
        const options = [['all', labels.all], ...Object.entries(categories).filter(([code]) => available.has(code))];
        if (!options.some(([code]) => code === category)) {
            category = 'all';
            page = 1;
        }
        for (const [code, label] of options) {
            const button = element('button', code === category ? 'is-active' : '', label);
            button.type = 'button';
            button.dataset.category = code;
            button.setAttribute('aria-pressed', String(code === category));
            filters.append(button);
        }
    }

    function actionButton(text, action, id, disabled = false) {
        const button = element('button', 'fan-garden-inventory-action', text);
        button.type = 'button';
        button.dataset.action = action;
        if (id !== null) button.dataset.id = id;
        button.disabled = disabled;
        return button;
    }

    function render() {
        columns = Math.max(1, getComputedStyle(grid).gridTemplateColumns.split(' ').length);
        const perPage = columns * 4;
        const limit = Number(capacity.dataset.limit);
        capacity.textContent = `(${state.inventory_count}/${limit})`;
        capacity.dataset.full = String(state.inventory_count >= limit);
        renderFilters();
        grid.replaceChildren();
        const items = selectedItems().filter(item => !deleted(item.id) && !expired(item)
            && (category === 'all' || item.category === category))
            .sort((a, b) => Number(placed(a)) - Number(placed(b))
                || String(b.acquired_at ?? '').localeCompare(String(a.acquired_at ?? ''))
                || b.id - a.id);
        const current = selectedItems().find(item => item.id === state.background_id);
        const showDefault = (category === 'all' || category === 'backgrounds') && state.background_id !== null
            && canPlace && (!current || current.is_removable);
        const total = items.length + Number(showDefault);
        const pageCount = Math.max(1, Math.ceil(total / perPage));
        page = Math.min(page, pageCount);
        for (const item of items.slice((page - 1) * perPage, page * perPage)) {
            const card = element('article', 'fan-garden-inventory-card');
            const preview = element('div', 'fan-garden-inventory-preview');
            if (item.image) {
                const image = document.createElement('img');
                image.src = item.image;
                image.alt = '';
                image.loading = 'lazy';
                preview.append(image);
            }
            card.append(preview, element('strong', '', item.name), element('span', 'fan-garden-inventory-duration', days(item)));
            const controls = element('div', 'fan-garden-inventory-card-actions');
            const isPlaced = placed(item);
            const lockedBackground = item.type === 'background' && state.background_id !== null
                && state.background_id !== item.id
                && selectedItems().some(existing => existing.id === state.background_id && !existing.is_removable);
            controls.append(actionButton(isPlaced ? labels.retrieve
                : item.type === 'background' ? labels.apply : labels.place,
                isPlaced ? 'retrieve' : item.type === 'background' ? 'background' : 'place', item.id,
                !canPlace || (isPlaced ? !item.is_removable : lockedBackground || !item.image)));
            if (item.is_deletable && canPlace) controls.append(actionButton(labels.delete, 'delete', item.id));
            card.append(controls);
            grid.append(card);
        }
        if (showDefault && items.length >= (page - 1) * perPage && items.length < page * perPage) {
                const card = element('article', 'fan-garden-inventory-card');
                card.append(element('div', 'fan-garden-inventory-preview fan-garden-inventory-preview--default'),
                    element('strong', '', labels.default));
                card.append(actionButton(labels.apply, 'default', null));
                grid.append(card);
        }
        empty.hidden = total !== 0;
        if (!canPlace && items.length) {
            const note = element('p', 'fan-garden-inventory-note', labels.unavailable);
            grid.prepend(note);
        }
        pagination.replaceChildren();
        pagination.hidden = pageCount === 1;
        if (pageCount > 1) {
            const addPage = (number, label, disabled = false, ariaLabel = label) => {
                const button = element('button', number === page ? 'is-active' : '', label);
                button.type = 'button';
                button.dataset.page = number;
                button.disabled = disabled;
                button.setAttribute('aria-label', ariaLabel);
                if (number === page) button.setAttribute('aria-current', 'page');
                pagination.append(button);
            };
            addPage(page - 1, '‹', page === 1, pagination.dataset.previousLabel);
            for (let number = 1; number <= pageCount; number++) addPage(number, String(number));
            addPage(page + 1, '›', page === pageCount, pagination.dataset.nextLabel);
        }
    }

    garden.querySelector('[data-garden-inventory-open]').addEventListener('click', () => {
        dialog.showModal();
        render();
    });
    new ResizeObserver(() => {
        if (!dialog.open) return;
        const next = Math.max(1, getComputedStyle(grid).gridTemplateColumns.split(' ').length);
        if (next !== columns) render();
    }).observe(grid);
    dialog.querySelector('[data-garden-inventory-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
    filters.addEventListener('click', event => {
        const button = event.target.closest('[data-category]');
        if (!button) return;
        category = button.dataset.category;
        page = 1;
        render();
    });
    pagination.addEventListener('click', event => {
        const button = event.target.closest('[data-page]');
        if (!button || button.disabled) return;
        page = Number(button.dataset.page);
        render();
    });
    grid.addEventListener('click', event => {
        const button = event.target.closest('[data-action]');
        if (!button || button.disabled || !canPlace) return;
        const id = Number(button.dataset.id);
        if (button.dataset.action === 'delete' && !window.confirm(labels.confirm)) return;
        if (button.dataset.action === 'delete') dialog.close();
        garden.dispatchEvent(new CustomEvent('garden:inventory-action', {
            detail: { action: button.dataset.action, id: button.dataset.id ? id : null },
        }));
    });
    garden.addEventListener('garden:inventory-state', event => {
        state = event.detail;
        if (dialog.open) render();
    });
    garden.addEventListener('garden:inventory-purchase', event => {
        if (canPlace) return; // The editor owns the inventory state for editable gardens.
        if (!state.inventory.some(item => item.id === event.detail.id)) state.inventory_count++;
        state.inventory = state.inventory.filter(item => item.id !== event.detail.id).concat(event.detail);
        if (dialog.open) render();
    });
}
