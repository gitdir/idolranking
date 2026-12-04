import { initIdolSearchDialog } from './idol-search-dialog';

export function initFavoriteIdols() {
    const section = document.querySelector('.my-favorite-idols');
    const slots = section.querySelector('[data-favorite-slots]');
    const dialog = document.querySelector('#favorite-idol-dialog');
    let activeSlot = 0;
    let saving = false;
    let refreshAfterSave = false;
    let refreshRequest;
    const error = document.createElement('p');
    error.className = 'my-favorite-error';
    error.setAttribute('role', 'alert');
    error.hidden = true;
    slots.after(error);

    const selectedIds = () => Array.from(slots.children, (slot) => slot.dataset.favoriteId || null);

    const refreshRankings = async () => {
        if (saving) {
            refreshAfterSave = true;
            return;
        }

        refreshRequest?.abort();
        const request = new AbortController();
        refreshRequest = request;
        try {
            const response = await fetch(slots.dataset.refreshUrl, {
                cache: 'no-store',
                signal: request.signal,
            });
            if (!response.ok) return;
            const fragment = document.createElement('template');
            fragment.innerHTML = await response.text();
            if (request.signal.aborted) return;

            for (const [index, slot] of Array.from(slots.children).entries()) {
                const updated = fragment.content.children[index];
                if (!slot.dataset.favoriteId || slot.dataset.favoriteId !== updated?.dataset.favoriteId) continue;

                for (const selector of ['.idol-ranking-position', '.idol-ranking-hearts', '.idol-ranking-progress']) {
                    slot.querySelector(selector).replaceWith(updated.querySelector(selector));
                }
                const vote = slot.querySelector('[data-heart-vote-open]');
                const updatedVote = updated.querySelector('[data-heart-vote-open]');
                vote.dataset.voteTotal = updatedVote.dataset.voteTotal;
                vote.dataset.voteMonth = updatedVote.dataset.voteMonth;
            }
        } catch {
            // The vote modal has already applied the confirmed total and balance.
        } finally {
            if (refreshRequest === request) refreshRequest = null;
        }
    };

    const persist = async (index, favoriteId) => {
        if (saving) return false;
        saving = true;
        const refreshWasPending = Boolean(refreshRequest);
        refreshRequest?.abort();
        error.hidden = true;
        const next = selectedIds();
        next[index] = favoriteId;
        try {
            const response = await fetch(section.dataset.saveUrl, {
                method: 'PUT',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': section.dataset.csrf },
                body: JSON.stringify({ favorite_idols: Object.fromEntries(next.map((id, slot) => [slot + 1, id])) }),
            });
            if (!response.ok) throw new Error();
            const { html } = await response.json();
            slots.innerHTML = html;
            return true;
        } catch {
            refreshAfterSave ||= refreshWasPending;
            error.textContent = section.dataset.saveError;
            error.hidden = false;
            return false;
        } finally {
            saving = false;
            if (refreshAfterSave) {
                refreshAfterSave = false;
                void refreshRankings();
            }
        }
    };

    const searchDialog = initIdolSearchDialog(dialog, {
        isDisabled: (idx) => selectedIds().includes(idx),
        onSelect: async (favorite) => {
            const index = activeSlot;
            if (!await persist(index, favorite.idx)) return false;
            dialog.addEventListener('close', () => slots.children[index].querySelector('[data-favorite-remove]')?.focus(), { once: true });
            return true;
        },
    });

    slots.addEventListener('click', async (event) => {
        const control = event.target.closest('[data-favorite-add], [data-favorite-remove]');
        if (!control || saving) return;
        const index = Array.from(slots.children).indexOf(control.closest('.my-favorite-slot'));
        if (control.hasAttribute('data-favorite-add')) {
            activeSlot = index;
            searchDialog.open();
        } else if (window.confirm(dialog.dataset.removeConfirmation) && await persist(index, null)) {
            slots.children[index].querySelector('[data-favorite-add]')?.focus();
        }
    });

    document.addEventListener('idolranking:heart-vote-success', (event) => {
        if (selectedIds().includes(String(event.detail.idol_idx))) void refreshRankings();
    });
}
