export function initIdolSearchDialog(dialog, { onSelect, isDisabled = () => false }) {
    const input = dialog.querySelector('input[type="search"]');
    const results = dialog.querySelector('[data-favorite-results]');
    const status = dialog.querySelector('[data-favorite-search-status]');
    const guidance = dialog.querySelector('[data-favorite-guidance]');
    const heading = dialog.querySelector('[data-favorite-heading]');
    const favorites = JSON.parse(dialog.dataset.favorites ?? '[]');
    let pending;
    let version = 0;

    const renderCards = (cards) => {
        for (const idol of cards) {
            const button = document.createElement('button');
            button.className = 'favorite-idol-result-card';
            button.type = 'button';
            button.disabled = isDisabled(idol.idx);
            const image = new Image(72, 72);
            image.alt = '';
            image.src = idol.image_url;
            const label = document.createElement('span');
            const name = document.createElement('strong');
            const category = document.createElement('small');
            name.textContent = idol.name;
            category.textContent = idol.category;
            label.append(name, category);
            button.append(image, label);
            button.addEventListener('click', async () => {
                if (!isDisabled(idol.idx) && await onSelect(idol)) dialog.close();
            });
            results.append(button);
        }
    };

    const clear = () => {
        version++;
        pending?.abort();
        pending = null;
        results.replaceChildren();
        status.textContent = '';
        status.hidden = true;
        guidance.hidden = false;
        if (heading) heading.hidden = true;
    };

    const showInitial = () => {
        clear();
        if (heading) {
            guidance.hidden = true;
            heading.hidden = false;
            renderCards(favorites);
        }
    };

    const search = async () => {
        const query = input.value.trim();
        if (!query) { input.focus(); return; }
        clear();
        guidance.hidden = true;
        const current = version;
        const request = new AbortController();
        pending = request;
        const url = new URL(dialog.dataset.endpoint, window.location.origin);
        url.searchParams.set('q', query);
        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: request.signal });
            if (!response.ok) throw new Error();
            const { results: matches } = await response.json();
            if (request.signal.aborted || current !== version) return;
            status.textContent = matches.length ? '' : dialog.dataset.noResults;
            status.hidden = matches.length > 0;
            renderCards(matches);
        } catch {
            if (!request.signal.aborted && current === version) {
                status.textContent = dialog.dataset.error;
                status.hidden = false;
            }
        }
    };

    dialog.querySelector('[data-favorite-search]').addEventListener('click', search);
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
    if (dialog.dataset.favorites !== undefined) {
        input.addEventListener('input', () => {
            if (!input.value.trim()) showInitial();
        });
    }
    dialog.addEventListener('close', clear);
    return { open() { input.value = ''; showInitial(); dialog.showModal(); input.focus(); } };
}
