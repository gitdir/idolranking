const garden = document.querySelector('[data-fan-garden-member]');

if (garden) {
    const viewport = garden.querySelector('[data-garden-viewport]');
    const scene = viewport.querySelector('[data-garden-scene]');
    const slots = [...scene.querySelectorAll('[data-garden-plot]')];
    const seeds = [...garden.querySelectorAll('[data-garden-seed]')];
    const edit = viewport.querySelector('[data-garden-edit]');
    const actions = viewport.querySelector('[data-garden-edit-actions]');
    const tools = viewport.querySelector('[data-garden-item-tools]');
    const flip = tools.querySelector('[data-garden-item-action="flip"]');
    const storageKey = 'idol-ranking:fan-garden:' + garden.dataset.fanGardenMember;
    const defaultItem = (id, index) => ({
        id, position_x: [450, 218, 682][index], position_y: 259.6, flip_x: false, z_index: index,
    });
    let items = [];
    let draft = null;
    let selected = null;
    let drag = null;

    try {
        const saved = JSON.parse(sessionStorage.getItem(storageKey));
        if (Array.isArray(saved)) {
            for (const entry of saved) {
                if (items.length === slots.length) break;
                const id = typeof entry === 'string' ? entry : entry?.id;
                if (typeof id !== 'string' || items.some(item => item.id === id)) continue;
                const defaults = defaultItem(id, items.length);
                // 이전 미리보기에서 씨앗 ID만 저장한 배열도 불러온다.
                items.push(Number.isFinite(entry?.position_x) && Number.isFinite(entry?.position_y)
                    && Number.isSafeInteger(entry?.z_index) && entry.z_index >= 0
                    ? { id, position_x: entry.position_x, position_y: entry.position_y,
                        flip_x: entry.flip_x === true, z_index: entry.z_index }
                    : defaults);
            }
        }
    } catch {
        // 세션 저장소를 사용할 수 없으면 현재 페이지에서만 편집한다.
    }

    const save = () => {
        try {
            sessionStorage.setItem(storageKey, JSON.stringify(items));
        } catch {
            // 저장소를 사용할 수 없어도 현재 페이지의 배치는 유지한다.
        }
    };

    const place = (slot, item) => {
        slot.style.left = item.position_x + 'px';
        slot.style.top = item.position_y + 'px';
        slot.style.zIndex = item.z_index;
        slot.toggleAttribute('data-garden-flipped', item.flip_x);
    };

    const render = () => {
        const shown = draft ?? items;
        viewport.toggleAttribute('data-garden-editing', draft !== null);
        edit.hidden = draft !== null;
        actions.hidden = draft === null;
        tools.hidden = selected === null;
        flip.setAttribute('aria-pressed', String(selected?.flip_x ?? false));
        slots.forEach((slot, index) => {
            const item = shown[index];
            slot.hidden = !item;
            if (item) place(slot, item);
            if (item && draft) {
                slot.tabIndex = 0;
                slot.setAttribute('role', 'button');
                slot.setAttribute('aria-pressed', String(item === selected));
            } else {
                slot.removeAttribute('tabindex');
                slot.removeAttribute('role');
                slot.removeAttribute('aria-pressed');
            }
        });
        seeds.forEach(seed => {
            seed.disabled = draft !== null || seed.dataset.gardenRipe !== 'true'
                || items.length >= slots.length || items.some(item => item.id === seed.dataset.gardenSeed);
        });
    };

    const endDrag = event => {
        if (!drag || (event && event.pointerId !== drag.id)) return;
        const { slot, id } = drag;
        drag = null;
        viewport.removeAttribute('data-garden-item-dragging');
        if (slot.hasPointerCapture(id)) slot.releasePointerCapture(id);
    };

    const closeEditor = shouldSave => {
        endDrag();
        if (shouldSave) {
            items = draft;
            save();
        }
        draft = null;
        selected = null;
        render();
        edit.focus();
    };

    const scenePoint = event => {
        const bounds = scene.getBoundingClientRect();
        return {
            x: (event.clientX - bounds.left) * scene.offsetWidth / bounds.width,
            y: (event.clientY - bounds.top) * scene.offsetHeight / bounds.height,
        };
    };

    edit.addEventListener('click', () => {
        draft = items.map(item => ({ ...item }));
        render();
        actions.querySelector('[data-garden-save]').focus();
    });
    actions.querySelector('[data-garden-save]').addEventListener('click', () => closeEditor(true));
    actions.querySelector('[data-garden-cancel]').addEventListener('click', () => closeEditor(false));

    viewport.addEventListener('pointerdown', event => {
        if (draft && !drag && scene.contains(event.target) && !event.target.closest('[data-garden-plot]')) {
            selected = null;
            render();
        }
    });
    // 아이템 이동을 브라우저의 스크롤 제스처로 처리하면 다음 도구 탭이 무시될 수 있다.
    viewport.addEventListener('touchmove', event => {
        if (drag && event.cancelable) event.preventDefault();
    }, { passive: false });

    slots.forEach((slot, index) => {
        slot.addEventListener('pointerdown', event => {
            if (!draft?.[index] || drag || event.button !== 0 || viewport.hasAttribute('data-garden-pan-gesture')) return;
            selected = draft[index];
            const point = scenePoint(event);
            drag = { slot, id: event.pointerId, x: point.x - selected.position_x, y: point.y - selected.position_y };
            slot.setPointerCapture(event.pointerId);
            viewport.setAttribute('data-garden-item-dragging', '');
            render();
        });
        slot.addEventListener('pointermove', event => {
            if (drag?.id !== event.pointerId) return;
            const point = scenePoint(event);
            selected.position_x = point.x - drag.x;
            selected.position_y = point.y - drag.y;
            place(slot, selected);
        });
        for (const type of ['pointerup', 'pointercancel', 'lostpointercapture']) slot.addEventListener(type, endDrag);
        slot.addEventListener('keydown', event => {
            if (!draft || (event.key !== 'Enter' && event.key !== ' ')) return;
            event.preventDefault();
            selected = draft[index];
            render();
        });
    });

    tools.addEventListener('click', event => {
        const action = event.target.closest('[data-garden-item-action]')?.dataset.gardenItemAction;
        if (!selected || !action || drag) return;
        if (action === 'flip') selected.flip_x = !selected.flip_x;
        else {
            const others = draft.filter(item => item !== selected).sort((a, b) => a.z_index - b.z_index);
            const ordered = action === 'front' ? [...others, selected] : [selected, ...others];
            ordered.forEach((item, index) => { item.z_index = index; });
        }
        render();
    });

    seeds.forEach(seed => seed.addEventListener('click', () => {
        if (seed.disabled) return;
        const item = defaultItem(seed.dataset.gardenSeed, items.length);
        item.z_index = Math.max(-1, ...items.map(placed => placed.z_index)) + 1;
        items.push(item);
        save();
        render();
    }));

    render();
}
