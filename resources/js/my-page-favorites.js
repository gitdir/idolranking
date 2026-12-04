import { initIdolSearchDialog } from './idol-search-dialog';

export function initFavoriteIdols() {
    const section = document.querySelector('.my-favorite-idols');
    const slots = section.querySelector('[data-favorite-slots]');
    const dialog = document.querySelector('#favorite-idol-dialog');
    let selected = JSON.parse(slots.dataset.saved);
    let activeSlot = 0;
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

    const isSelected = (idx) => selected.some((favorite) => favorite?.idx === idx);
    const rows = [...slots.children];
    const searchDialog = initIdolSearchDialog(dialog, {
        isDisabled: isSelected,
        onSelect: async (favorite) => {
            const slot = rows[activeSlot];
            if (!await persist(activeSlot, favorite)) return false;
            slot.querySelector('[data-favorite-remove]').focus();
            return true;
        },
    });
    rows.forEach((slot, index) => {
        const add = slot.querySelector('[data-favorite-add]');
        add.addEventListener('click', () => {
            activeSlot = index;
            searchDialog.open();
        });
        slot.querySelector('[data-favorite-remove]').addEventListener('click', async () => {
            if (!window.confirm(dialog.dataset.removeConfirmation)) return;
            if (await persist(index, null)) add.focus();
        });
    });
}
