const garden = document.querySelector('[data-fan-garden-member]');
const edit = garden?.querySelector('[data-garden-edit]');

if (edit) {
    const viewport = garden.querySelector('[data-garden-viewport]');
    const scene = viewport.querySelector('[data-garden-scene]');
    const layer = scene.querySelector('.fan-garden-plots');
    const grass = scene.querySelector('.fan-garden-background');
    const actions = garden.querySelector('[data-garden-edit-actions]');
    const tools = garden.querySelector('[data-garden-item-tools]');
    const panel = garden.querySelector('[data-garden-inventory]');
    const choice = panel.querySelector('[data-garden-choice]');
    const add = panel.querySelector('[data-garden-add]');
    const deleteOwned = panel.querySelector('[data-garden-delete-owned]');
    const duration = panel.querySelector('[data-garden-duration]');
    const error = panel.querySelector('[data-garden-error]');
    const saveButton = actions.querySelector('[data-garden-save]');
    const cancelButton = actions.querySelector('[data-garden-cancel]');
    const flip = tools.querySelector('[data-garden-item-action="flip"]');
    const rotate = tools.querySelector('[data-garden-item-action="rotate"]');
    const remove = tools.querySelector('[data-garden-item-action="remove"]');
    const nodes = new Map([...layer.children].map(node => [node.dataset.itemKey, node]));
    const relativeTime = new Intl.RelativeTimeFormat(document.documentElement.lang || 'en');
    let state = JSON.parse(garden.querySelector('[data-garden-state]').textContent);
    let draft = null;
    let selected = null;
    let drag = null;
    let saving = false;

    const addImage = (parent, src, className) => {
        const image = document.createElement('img');
        image.src = src;
        image.alt = '';
        image.draggable = false;
        image.className = className;
        parent.append(image);
    };

    const paintItem = (node, item) => {
        node.style.left = item.position_x + 'px';
        node.style.top = item.position_y + 'px';
        node.style.setProperty('--garden-item-width', item.width + 'px');
        node.style.setProperty('--garden-item-height', item.height + 'px');
        node.style.setProperty('--garden-item-angle', item.rotation_angle + 'deg');
        node.toggleAttribute('data-garden-quarter-turn', item.rotation_angle % 180 === 90);
        node.style.zIndex = item.z_index;
        node.toggleAttribute('data-garden-flipped', item.flip_x);
        if (draft) {
            node.tabIndex = 0;
            node.setAttribute('role', 'button');
            node.setAttribute('aria-pressed', String(item === selected));
        } else {
            node.removeAttribute('tabindex');
            node.removeAttribute('role');
            node.removeAttribute('aria-pressed');
        }
    };

    const renderItem = item => {
        const node = document.createElement('div');
        node.dataset.gardenPlot = '';
        node.dataset.itemKey = item.key;
        node.setAttribute('aria-label', item.name);
        node.toggleAttribute('data-garden-ordinary', !('pot' in item));
        if ('pot' in item) {
            const art = document.createElement('div');
            art.className = 'fan-garden-item-art';
            addImage(art, item.image, 'fan-garden-flower-art');
            if (item.pot) addImage(art, item.pot, 'fan-garden-item-pot');
            else {
                const pot = document.createElement('span');
                pot.className = 'fan-garden-pot';
                art.append(pot);
            }
            const label = document.createElement('span');
            label.className = 'fan-garden-placed-name';
            label.textContent = item.name;
            node.append(art, label);
        } else if (item.image) {
            addImage(node, item.image, 'fan-garden-item-art');
        } else {
            const placeholder = document.createElement('span');
            placeholder.className = 'fan-garden-item-art fan-garden-pot';
            node.append(placeholder);
        }
        return node;
    };

    const remaining = item => {
        if (!item?.expires_at) return '';
        const hours = Math.max(0, (Date.parse(item.expires_at) - Date.now()) / 3600000);
        return hours >= 24 ? relativeTime.format(Math.ceil(hours / 24), 'day') : relativeTime.format(Math.ceil(hours), 'hour');
    };

    const refreshChoice = () => {
        const item = draft?.inventory.find(item => String(item.id) === choice.value);
        const available = item && !draft.delete_items.includes(item.id);
        add.disabled = saving || (choice.value !== 'default' && (!available || item.attached
            || (item.type === 'placeable' && draft.items.some(placed => placed.key === 'item:' + item.id))));
        deleteOwned.disabled = saving || !available;
        duration.textContent = remaining(item ?? selected);
    };

    const render = () => {
        const shown = draft ?? state;
        viewport.toggleAttribute('data-garden-editing', !!draft);
        edit.hidden = !!draft;
        actions.hidden = !draft;
        panel.hidden = !draft;
        tools.hidden = !selected;
        remove.disabled = selected?.key.startsWith('flower:') ?? false;
        flip.setAttribute('aria-pressed', String(selected?.flip_x ?? false));
        rotate.hidden = !selected?.is_rotatable;
        if (!rotate.hidden) {
            const [width, height] = dimensions(selected, (selected.rotation_angle + 90) % 360);
            rotate.disabled = width > scene.offsetWidth || height > scene.offsetHeight;
        }
        grass.style.backgroundImage = 'url("' + (shown.background ?? grass.dataset.defaultBackground) + '")';
        const keys = new Set(shown.items.map(item => item.key));
        for (const [key, node] of nodes) {
            if (!keys.has(key)) {
                node.remove();
                nodes.delete(key);
            }
        }
        for (const item of shown.items) {
            const node = nodes.get(item.key) ?? renderItem(item);
            if (!nodes.has(item.key)) {
                layer.append(node);
                nodes.set(item.key, node);
            }
            paintItem(node, item);
        }
        if (draft) {
            const value = choice.value;
            choice.length = 2;
            for (const item of draft.inventory) {
                if (!draft.delete_items.includes(item.id)) {
                    const date = remaining(item);
                    choice.add(new Option(item.name + (date ? ' · ' + date : ''), String(item.id)));
                }
            }
            choice.value = value;
            if (choice.selectedIndex < 0) choice.selectedIndex = 0;
            refreshChoice();
        }
    };

    const endDrag = event => {
        if (!drag || (event && event.pointerId !== drag.id)) return;
        const { node, id } = drag;
        drag = null;
        viewport.removeAttribute('data-garden-item-dragging');
        if (node.hasPointerCapture(id)) node.releasePointerCapture(id);
    };

    const closeEditor = () => {
        endDrag();
        draft = null;
        selected = null;
        error.hidden = true;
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

    const dimensions = (item, angle = item.rotation_angle) => angle % 180 === 90
        ? [item.height, item.width] : [item.width, item.height];

    const position = (item, x, y) => {
        const [width, height] = dimensions(item);
        item.position_x = Math.min(scene.offsetWidth - width / 2, Math.max(width / 2, x));
        item.position_y = Math.min(scene.offsetHeight, Math.max(height, y));
    };

    edit.addEventListener('click', () => {
        draft = { ...structuredClone(state), delete_items: [], delete_flowers: [] };
        choice.selectedIndex = 0;
        render();
        saveButton.focus();
    });
    cancelButton.addEventListener('click', () => { if (!saving) closeEditor(); });
    panel.addEventListener('submit', event => event.preventDefault());
    saveButton.addEventListener('click', async () => {
        if (!draft || saving || drag) return;
        saving = true;
        saveButton.disabled = cancelButton.disabled = choice.disabled = true;
        refreshChoice();
        error.hidden = true;
        try {
            const items = [...draft.items].sort((a, b) => a.z_index - b.z_index)
                .map(({ key, position_x, position_y, flip_x, rotation_angle }) => ({ key, position_x, position_y, flip_x, rotation_angle }));
            const response = await fetch(panel.action, {
                method: 'PUT', credentials: 'same-origin', headers: {
                    Accept: 'application/json', 'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': panel.elements._token.value,
                },
                body: JSON.stringify({ revision: draft.revision, items, background_id: draft.background_id,
                    delete_items: draft.delete_items, delete_flowers: draft.delete_flowers }),
            });
            if (!response.ok) {
                error.textContent = response.status === 409 ? panel.dataset.conflict : panel.dataset.invalid;
                error.hidden = false;
                return;
            }
            state = await response.json();
            for (const row of garden.querySelectorAll('[data-garden-affection]')) {
                const affection = state.affection?.[row.dataset.gardenAffection];
                if (!affection) continue;
                const meter = row.querySelector('.fan-garden-vote-meter');
                meter.setAttribute('aria-valuenow', affection.progress);
                meter.setAttribute('aria-valuetext', affection.label);
                meter.firstElementChild.style.width = affection.progress + '%';
                row.querySelector('.fan-garden-vote-degree').textContent = affection.label;
                row.querySelector('[data-garden-seed]').dataset.gardenRipe = String(affection.can_plant);
            }
            // 서버에서 삭제·만료로 변경한 꽃의 화분도 다시 그린다.
            layer.replaceChildren();
            nodes.clear();
            closeEditor();
        } catch {
            error.textContent = panel.dataset.invalid;
            error.hidden = false;
        } finally {
            saving = false;
            saveButton.disabled = cancelButton.disabled = choice.disabled = false;
            if (draft) refreshChoice();
        }
    });

    viewport.addEventListener('pointerdown', event => {
        if (!draft || drag || saving || !scene.contains(event.target)) return;
        const node = event.target.closest('[data-garden-plot]');
        if (!node) {
            selected = null;
            render();
        } else if (event.button === 0 && !viewport.hasAttribute('data-garden-pan-gesture')) {
            selected = draft.items.find(item => item.key === node.dataset.itemKey);
            if (!selected) return;
            const point = scenePoint(event);
            drag = { node, id: event.pointerId, x: point.x - selected.position_x, y: point.y - selected.position_y };
            node.setPointerCapture(event.pointerId);
            viewport.setAttribute('data-garden-item-dragging', '');
            render();
        }
    });
    // 아이템 이동이 브라우저 스크롤 제스처로 처리되면 다음 도구 탭이 무시될 수 있다.
    viewport.addEventListener('touchmove', event => {
        if (drag && event.cancelable) event.preventDefault();
    }, { passive: false });
    layer.addEventListener('pointermove', event => {
        if (drag?.id !== event.pointerId) return;
        const point = scenePoint(event);
        position(selected, point.x - drag.x, point.y - drag.y);
        paintItem(drag.node, selected);
    });
    for (const type of ['pointerup', 'pointercancel', 'lostpointercapture']) layer.addEventListener(type, endDrag);
    layer.addEventListener('keydown', event => {
        if (!draft || saving || (event.key !== 'Enter' && event.key !== ' ')) return;
        const item = draft.items.find(item => item.key === event.target.dataset.itemKey);
        if (!item) return;
        event.preventDefault();
        selected = item;
        render();
    });

    const dropItem = key => {
        draft.items = draft.items.filter(item => item.key !== key);
        if (selected?.key === key) selected = null;
    };

    const deleteItem = key => {
        const [kind, id] = key.split(':');
        if (!window.confirm(kind === 'flower' ? panel.dataset.confirmFlower : panel.dataset.confirmDelete)) return;
        draft[kind === 'flower' ? 'delete_flowers' : 'delete_items'].push(Number(id));
        if (kind === 'item' && draft.background_id === Number(id)) {
            draft.background_id = null;
            draft.background = null;
        }
        dropItem(key);
        render();
    };

    choice.addEventListener('change', refreshChoice);
    deleteOwned.addEventListener('click', () => {
        if (!deleteOwned.disabled) deleteItem('item:' + choice.value);
    });
    add.addEventListener('click', () => {
        if (add.disabled) return;
        const item = draft.inventory.find(item => String(item.id) === choice.value);
        if (!item || item.type === 'background') {
            draft.background_id = item?.id ?? null;
            draft.background = item?.image ?? null;
        } else {
            selected = { ...item, key: 'item:' + item.id, flip_x: false, rotation_angle: 0,
                z_index: Math.max(-1, ...draft.items.map(item => item.z_index)) + 1 };
            position(selected, scene.offsetWidth / 2, scene.offsetHeight * .65);
            draft.items.push(selected);
        }
        render();
    });
    tools.addEventListener('click', event => {
        const action = event.target.closest('[data-garden-item-action]')?.dataset.gardenItemAction;
        if (!selected || !action || drag || saving) return;
        if (action === 'delete') {
            deleteItem(selected.key);
            return;
        }
        if (action === 'flip') selected.flip_x = !selected.flip_x;
        else if (action === 'rotate') {
            if (rotate.hidden || rotate.disabled) return;
            const [, previousHeight] = dimensions(selected);
            selected.rotation_angle = (selected.rotation_angle + 90) % 360;
            const [, nextHeight] = dimensions(selected);
            // 화면 중심을 유지하도록 하단 기준점을 새 높이에 맞춘다.
            position(selected, selected.position_x, selected.position_y + (nextHeight - previousHeight) / 2);
        }
        else if (action === 'remove') dropItem(selected.key);
        else {
            const others = draft.items.filter(item => item !== selected).sort((a, b) => a.z_index - b.z_index);
            const ordered = action === 'front' ? [...others, selected] : [selected, ...others];
            ordered.forEach((item, index) => { item.z_index = index; });
        }
        render();
    });
}
