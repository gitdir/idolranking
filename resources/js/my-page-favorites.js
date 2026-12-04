export function initFavoriteIdols() {
    const section = document.querySelector('.my-favorite-idols');
    const slots = section.querySelector('[data-favorite-slots]');
    const dialog = document.querySelector('#favorite-idol-dialog');
    const input = dialog.querySelector('input[type="search"]');
    const results = dialog.querySelector('[data-favorite-results]');
    const status = dialog.querySelector('[data-favorite-search-status]');
    const guidance = dialog.querySelector('[data-favorite-guidance]');
    const searchButton = dialog.querySelector('[data-favorite-search]');
    let selected = JSON.parse(slots.dataset.saved);
    let activeSlot = 0;
    let pending;
    let searchVersion = 0;
    let saving = false;
    const error = document.createElement('p');
    error.className = 'my-favorite-error';
    error.setAttribute('role', 'alert');
    error.hidden = true;
    slots.after(error);

    const persist = async (index, favorite) => {
        if (saving) return false;
        saving = true;
        error.hidden = true;
        const next = [...selected];
        next[index] = favorite;
        try {
            const response = await fetch(section.dataset.saveUrl, {
                method: 'PUT',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': section.dataset.csrf },
                body: JSON.stringify({ favorite_idols: Object.fromEntries(next.map((item, slot) => [slot + 1, item?.idx ?? null])) }),
            });
            if (!response.ok) throw new Error();
            selected = next;
            renderSlot(rows[index], favorite);
            return true;
        } catch {
            error.textContent = section.dataset.saveError;
            error.hidden = false;
            return false;
        } finally {
            saving = false;
        }
    };

    const renderSlot = (slot, favorite) => {
        const selection = slot.querySelector('.my-favorite-selection');
        const image = selection.querySelector('img');
        slot.querySelector('input').value = favorite?.idx ?? '';
        slot.querySelector('[data-favorite-add]').hidden = Boolean(favorite);
        selection.hidden = !favorite;
        selection.querySelector('span').textContent = favorite?.name ?? '';
        if (favorite) image.src = favorite.image_url;
        else image.removeAttribute('src');
    };

    const clearSearch = () => {
        searchVersion++;
        pending?.abort();
        pending = null;
        results.replaceChildren();
        status.textContent = '';
        status.hidden = true;
        guidance.hidden = false;
    };

    const isSelected = (idx) => selected.some((favorite) => favorite?.idx === idx);
    const rows = [...slots.children];
    rows.forEach((slot, index) => {
        const add = slot.querySelector('[data-favorite-add]');
        add.addEventListener('click', () => {
            activeSlot = index;
            input.value = '';
            clearSearch();
            dialog.showModal();
            input.focus();
        });
        slot.querySelector('[data-favorite-remove]').addEventListener('click', async () => {
            if (!window.confirm(dialog.dataset.removeConfirmation)) return;
            if (await persist(index, null)) add.focus();
        });
    });
    dialog.addEventListener('close', clearSearch);

    const search = async () => {
        const query = input.value.trim();
        if (!query) {
            input.focus();
            return;
        }

        searchVersion++;
        pending?.abort();
        results.replaceChildren();
        guidance.hidden = true;
        status.hidden = true;
        const version = searchVersion;
            const request = new AbortController();
            pending = request;
            const url = new URL(dialog.dataset.endpoint);
            url.searchParams.set('q', query);
            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    signal: request.signal,
                });
                if (!response.ok) throw new Error();
                const { results: matches } = await response.json();
                if (request.signal.aborted || version !== searchVersion) return;
                status.textContent = matches.length ? '' : dialog.dataset.noResults;
                status.hidden = matches.length > 0;

                for (const favorite of matches) {
                    const button = document.createElement('button');
                    button.className = 'favorite-idol-result-card';
                    button.type = 'button';
                    button.disabled = isSelected(favorite.idx);
                    const image = new Image(72, 72);
                    image.alt = '';
                    image.src = favorite.image_url;
                    const label = document.createElement('span');
                    const name = document.createElement('strong');
                    const category = document.createElement('small');
                    name.textContent = favorite.name;
                    category.textContent = favorite.category;
                    label.append(name, category);
                    button.append(image, label);
                    button.addEventListener('click', async () => {
                        if (isSelected(favorite.idx)) return;
                        const slot = rows[activeSlot];
                        if (await persist(activeSlot, favorite)) {
                            dialog.close();
                            slot.querySelector('[data-favorite-remove]').focus();
                        }
                    });
                    results.append(button);
                }
            } catch {
                if (!request.signal.aborted && version === searchVersion) {
                    status.textContent = dialog.dataset.error;
                    status.hidden = false;
                }
            }
    };

    searchButton.addEventListener('click', search);
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.isComposing && event.keyCode !== 229) {
            event.preventDefault();
            search();
        }
        if (event.key === 'Escape' && !event.isComposing) {
            event.preventDefault();
            dialog.close();
        }
    });
}
