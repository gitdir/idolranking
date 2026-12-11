import { placementArea } from './fan-garden-area';

const garden = document.querySelector('[data-fan-garden-member]');
const edit = garden?.querySelector('[data-garden-edit]');
const seedForm = garden?.querySelector('#garden-plant-seed');
const plantDialog = garden?.querySelector('#garden-plant-confirmation');

if (seedForm && plantDialog) {
    let pendingSeed = null;
    let confirmedSeed = null;
    let submitting = false;

    seedForm.addEventListener('submit', event => {
        const seed = event.submitter;
        if (!submitting && seed && seed === confirmedSeed) {
            submitting = true;
            return;
        }

        event.preventDefault();
        if (submitting || pendingSeed || seed?.dataset.gardenRipe !== 'true' || seed.disabled) return;
        pendingSeed = seed;
        plantDialog.returnValue = '';
        plantDialog.showModal();
    });

    plantDialog.querySelector('[data-garden-plant-cancel]').addEventListener('click', () => plantDialog.close());
    plantDialog.addEventListener('click', event => {
        if (event.target === plantDialog) plantDialog.close();
    });
    plantDialog.addEventListener('close', () => {
        const seed = pendingSeed;
        pendingSeed = null;
        if (plantDialog.returnValue !== 'yes' || !seed || seed.disabled || seed.dataset.gardenRipe !== 'true') return;
        confirmedSeed = seed;
        seedForm.requestSubmit(seed);
        confirmedSeed = null;
    });
    window.addEventListener('pageshow', () => {
        submitting = false;
    });
}

if (edit) {
    const viewport = garden.querySelector('[data-garden-viewport]');
    const scene = viewport.querySelector('[data-garden-scene]');
    const area = placementArea(scene);
    const layer = scene.querySelector('.fan-garden-plots');
    const grass = scene.querySelector('.fan-garden-background');
    const actions = garden.querySelector('[data-garden-edit-actions]');
    const inventoryDialog = garden.querySelector('[data-garden-inventory-dialog]');
    const tools = garden.querySelector('[data-garden-item-tools]');
    const alertDialog = garden.querySelector('#garden-save-alert');
    const alertMessage = alertDialog.querySelector('[data-garden-save-alert-message]');
    const showSaveError = message => {
        alertMessage.textContent = message;
        if (!alertDialog.open) alertDialog.showModal();
    };
    const saveButton = actions.querySelector('[data-garden-save]');
    const cancelButton = actions.querySelector('[data-garden-cancel]');
    const flip = tools.querySelector('[data-garden-item-action="flip"]');
    const rotate = tools.querySelector('[data-garden-item-action="rotate"]');
    const remove = tools.querySelector('[data-garden-item-action="remove"]');
    const deletePlaced = tools.querySelector('[data-garden-item-action="delete"]');
    const flowerDeleteDialog = garden.querySelector('#garden-flower-delete-confirmation');
    const nodes = new Map([...layer.children].map(node => [node.dataset.itemKey, node]));
    let state = JSON.parse(garden.querySelector('[data-garden-state]').textContent);
    let draft = null;
    let selected = null;
    let drag = null;
    let saving = false;
    let pendingFlower = null;
    const purchasesDuringSave = new Map();

    function addPurchase(target, item) {
        if (!target.inventory.some(existing => existing.id === item.id)) {
            target.inventory.push(item);
            target.inventory_count++;
        }
    }

    garden.addEventListener('garden:inventory-purchase', event => {
        const item = event.detail;
        addPurchase(state, item);
        if (draft) addPurchase(draft, item);
        if (saving) purchasesDuringSave.set(item.id, item);
        garden.dispatchEvent(new CustomEvent('garden:inventory-state', { detail: draft ?? state }));
    });

    const addImage = (parent, src, className) => {
        const image = document.createElement('img');
        image.src = src;
        image.alt = '';
        image.draggable = false;
        image.className = className;
        parent.append(image);
    };

    const replaceImage = async (node, item) => {
        const current = node.querySelector('.fan-garden-item-art');
        if (!item.image || current?.getAttribute('src') === item.image) return;
        const image = new Image();
        image.src = item.image;
        try {
            await image.decode();
        } catch {
            if (!item.fallback_image || current) return;
            image.src = item.fallback_image;
            try {
                await image.decode();
            } catch {
                return;
            }
        }
        if (!node.isConnected || node.dataset.itemKey !== item.key) return;
        image.alt = '';
        image.draggable = false;
        image.className = item.grounded ? 'fan-garden-item-art fan-garden-item-art--grounded' : 'fan-garden-item-art';
        if (item.fallback_image) image.dataset.gardenFallback = item.fallback_image;
        current?.replaceWith(image);
        if (!current) node.prepend(image);
    };

    garden.addEventListener('error', event => {
        const image = event.target;
        if (!(image instanceof HTMLImageElement) || !image.classList.contains('fan-garden-item-art')) return;
        const fallback = image.dataset.gardenFallback;
        if (fallback && !image.dataset.gardenFallbackAttempted && image.getAttribute('src') !== fallback) {
            image.dataset.gardenFallbackAttempted = '1';
            image.src = fallback;
        }
    }, true);
    for (const image of garden.querySelectorAll('.fan-garden-item-art[data-garden-fallback]')) {
        if (image.complete && image.naturalWidth === 0 && image.getAttribute('src') !== image.dataset.gardenFallback) {
            image.dataset.gardenFallbackAttempted = '1';
            image.src = image.dataset.gardenFallback;
        }
    }

    const paintItem = (node, item) => {
        node.style.left = item.position_x + 'px';
        node.style.top = item.position_y + 'px';
        node.style.setProperty('--garden-item-width', item.width * (item.scale ?? 1) + 'px');
        node.style.setProperty('--garden-item-height', item.height * (item.scale ?? 1) + 'px');
        node.style.setProperty('--garden-item-angle', item.rotation_angle + 'deg');
        node.toggleAttribute('data-garden-quarter-turn', item.rotation_angle % 180 === 90);
        node.style.zIndex = item.z_index;
        node.toggleAttribute('data-garden-flipped', item.flip_x);
        const [left, top, right, bottom] = hitbox(item);
        Object.assign(node.querySelector('.fan-garden-item-hitbox').style, {
            left: left + 'px', top: top + 'px', width: right - left + 'px', height: bottom - top + 'px',
        });
        const resizeHandle = node.querySelector('[data-garden-resize]');
        if (resizeHandle) {
            // 회전·반전된 실제 그림 경계의 오른쪽 아래에 핸들 중심을 맞춘다.
            resizeHandle.style.left = right + 'px';
            resizeHandle.style.top = bottom + 'px';
            resizeHandle.hidden = !(draft && item === selected && item.resizable);
        }
        if (draft) {
            node.tabIndex = 0;
            node.setAttribute('role', 'button');
            node.setAttribute('aria-pressed', String(item === selected));
        } else {
            if (!node.hasAttribute('data-garden-flower')) {
                node.removeAttribute('tabindex');
                node.removeAttribute('role');
            }
            node.removeAttribute('aria-pressed');
        }
    };

    const renderItem = item => {
        const node = document.createElement('div');
        node.dataset.gardenPlot = '';
        node.dataset.itemKey = item.key;
        if (item.grounded) {
            node.dataset.gardenFlower = item.key.slice(7);
            node.setAttribute('role', 'button');
            node.tabIndex = 0;
            node.setAttribute('aria-controls', 'garden-flower-info');
            node.setAttribute('aria-expanded', 'false');
        }
        node.setAttribute('aria-label', item.name);
        if (item.image) {
            const style = item.grounded ? 'fan-garden-item-art fan-garden-item-art--grounded' : 'fan-garden-item-art';
            addImage(node, item.image, style);
        }
        const target = document.createElement('span');
        target.className = 'fan-garden-item-hitbox';
        target.setAttribute('aria-hidden', 'true');
        node.append(target);
        const handle = document.createElement('span');
        handle.className = 'fan-garden-resize-handle';
        handle.dataset.gardenResize = '';
        handle.setAttribute('aria-hidden', 'true');
        handle.hidden = true;
        node.append(handle);
        return node;
    };

    const render = () => {
        const shown = draft ?? state;
        const planting = garden.querySelector('[data-garden-plant-form]');
        if (planting) planting.hidden = Boolean(draft);
        for (const seed of garden.querySelectorAll('[form="garden-plant-seed"]')) {
            seed.disabled = Boolean(draft) || seed.dataset.gardenRipe !== 'true';
        }
        viewport.toggleAttribute('data-garden-editing', !!draft);
        edit.hidden = !!draft;
        actions.hidden = !draft;
        tools.hidden = !selected;
        remove.disabled = !selected?.is_removable;
        deletePlaced.disabled = !selected?.is_deletable;
        flip.disabled = !selected?.is_flippable;
        flip.setAttribute('aria-pressed', String(selected?.flip_x ?? false));
        rotate.hidden = !selected?.is_rotatable;
        if (!rotate.hidden) {
            const [left, top, right, bottom] = hitbox(selected, (selected.rotation_angle + 90) % 360);
            const width = right - left;
            const height = bottom - top;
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
            void replaceImage(node, item);
        }
        garden.dispatchEvent(new CustomEvent('garden:inventory-state', { detail: shown }));
    };

    const endDrag = event => {
        if (!drag || (event && event.pointerId !== drag.id)) return;
        const { node, id, resize } = drag;
        drag = null;
        viewport.removeAttribute('data-garden-item-dragging');
        if (resize) viewport.removeAttribute('data-garden-item-resizing');
        if (node.hasPointerCapture(id)) node.releasePointerCapture(id);
    };

    const closeEditor = () => {
        endDrag();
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

    const dimensions = (item, angle = item.rotation_angle) => (angle % 180 === 90
        ? [item.height, item.width] : [item.width, item.height]).map(value => value * (item.scale ?? 1));

    const hitbox = (item, angle = item.rotation_angle) => {
        let [left, top, right, bottom] = item.visible_bounds;
        const { width, height } = item;
        if (item.flip_x) [left, right] = [width - right, width - left];
        switch (angle) {
            case 90: [left, top, right, bottom] = [height - bottom, left, height - top, right]; break;
            case 180: [left, top, right, bottom] = [width - right, height - bottom, width - left, height - top]; break;
            case 270: [left, top, right, bottom] = [top, width - right, bottom, width - left]; break;
        }
        return [left, top, right, bottom].map(value => value * (item.scale ?? 1));
    };

    const position = (item, x, y) => {
        const [width, height] = dimensions(item);
        const [left, top, right, bottom] = hitbox(item);
        item.position_x = Math.min(area.maxX, area.maxX + width / 2 - right, Math.max(area.minX, area.minX + width / 2 - left, x));
        item.position_y = Math.min(area.maxY, area.maxY + height - bottom, Math.max(area.minY, area.minY + height - top, y));
    };

    const beginEditor = () => {
        if (draft) return;
        draft = { ...structuredClone(state), delete_items: [], delete_flowers: [] };
        render();
        if (!inventoryDialog?.open) saveButton.focus();
    };
    edit.addEventListener('click', beginEditor);
    cancelButton.addEventListener('click', () => { if (!saving) closeEditor(); });
    saveButton.addEventListener('click', async () => {
        if (!draft || saving || drag) return;
        saving = true;
        saveButton.disabled = cancelButton.disabled = true;
        try {
            const items = [...draft.items].sort((a, b) => a.z_index - b.z_index)
                .map(({ key, position_x, position_y, flip_x, rotation_angle, scale }) => ({ key, position_x, position_y, flip_x, rotation_angle, scale: scale ?? 1 }));
            const response = await fetch(actions.dataset.saveUrl, {
                method: 'PUT', credentials: 'same-origin', headers: {
                    Accept: 'application/json', 'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': actions.dataset.csrf,
                },
                body: JSON.stringify({ revision: draft.revision, items, background_id: draft.background_id,
                    delete_items: draft.delete_items, delete_flowers: draft.delete_flowers }),
            });
            if (!response.ok) {
                const result = response.status === 422 ? await response.json().catch(() => null) : null;
                const validationMessage = result?.errors && Object.values(result.errors).flat()[0];
                showSaveError(response.status === 409 ? actions.dataset.conflict
                    : validationMessage || result?.message || actions.dataset.invalid);
                return;
            }
            state = await response.json();
            for (const item of purchasesDuringSave.values()) addPurchase(state, item);
            if (draft.delete_flowers.length && garden.querySelector('#garden-plant-seed')) {
                window.location.reload();
                return;
            }
            for (const row of garden.querySelectorAll('[data-garden-affection]')) {
                const affection = state.affection?.[row.dataset.gardenAffection];
                if (!affection) continue;
                const meter = row.querySelector('.fan-garden-vote-meter');
                meter.setAttribute('aria-valuenow', affection.progress);
                meter.setAttribute('aria-valuetext', affection.label);
                meter.firstElementChild.style.width = affection.progress + '%';
                row.querySelector('.fan-garden-vote-degree').textContent = affection.label;
                const seed = row.querySelector('[data-garden-seed]');
                if (seed) seed.dataset.gardenRipe = String(affection.can_plant);
            }
            // 서버에서 삭제·만료로 변경한 꽃의 화분도 다시 그린다.
            layer.replaceChildren();
            nodes.clear();
            closeEditor();
        } catch {
            showSaveError(actions.dataset.invalid);
        } finally {
            saving = false;
            purchasesDuringSave.clear();
            saveButton.disabled = cancelButton.disabled = false;
        }
    });

    viewport.addEventListener('pointerdown', event => {
        const handle = event.target.closest('[data-garden-resize]');
        if (!handle || !draft || drag || saving || event.button !== 0) return;
        const node = handle.closest('[data-garden-plot]');
        const item = draft.items.find(row => row.key === node?.dataset.itemKey);
        if (!item?.resizable || item !== selected) return;
        event.stopPropagation();
        const point = scenePoint(event);
        const [width, height] = dimensions(item);
        drag = { node: handle, id: event.pointerId, resize: true, item, point, width, height, scale: item.scale ?? 1 };
        handle.setPointerCapture(event.pointerId);
        viewport.setAttribute('data-garden-item-resizing', '');
    }, true);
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
        if (drag.resize) {
            // 장면 배율을 제거한 이동량을 회전 후 가로·세로 대각선에 투영해 원본 비율을 유지한다.
            const dx = point.x - drag.point.x;
            const dy = point.y - drag.point.y;
            const ratio = 1 + (dx * drag.width + dy * drag.height) / (drag.width ** 2 + drag.height ** 2);
            drag.item.scale = Math.min(2, Math.max(.5, Math.round(drag.scale * ratio * 1000) / 1000));
            position(drag.item, drag.item.position_x, drag.item.position_y);
            paintItem(drag.node.closest('[data-garden-plot]'), drag.item);
            return;
        }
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

    const markDeleted = key => {
        const [kind, rawId] = key.split(':');
        const id = Number(rawId);
        draft[kind === 'flower' ? 'delete_flowers' : 'delete_items'].push(id);
        if (kind === 'item' && draft.background_id === id) {
            draft.background_id = null;
            draft.background = null;
        }
        dropItem(key);
        render();
    };

    flowerDeleteDialog.querySelector('[data-garden-flower-delete-cancel]').addEventListener('click', () => flowerDeleteDialog.close());
    flowerDeleteDialog.addEventListener('click', event => {
        if (event.target === flowerDeleteDialog) flowerDeleteDialog.close();
    });
    flowerDeleteDialog.addEventListener('close', () => {
        const key = pendingFlower;
        pendingFlower = null;
        if (flowerDeleteDialog.returnValue !== 'delete' || !draft || !key || saving) return;
        markDeleted(key);
        saveButton.focus();
    });

    tools.addEventListener('click', event => {
        const button = event.target.closest('[data-garden-item-action]');
        const action = button?.dataset.gardenItemAction;
        if (!selected || !action || button.disabled || button.hidden || drag || saving) return;
        if (action === 'delete') {
            if (selected.key.startsWith('flower:')) {
                pendingFlower = selected.key;
                flowerDeleteDialog.returnValue = '';
                flowerDeleteDialog.showModal();
            } else if (window.confirm(actions.dataset.confirmDelete)) {
                markDeleted(selected.key);
            }
            return;
        }
        if (action === 'flip') {
            selected.flip_x = !selected.flip_x;
            position(selected, selected.position_x, selected.position_y);
        }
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

    garden.addEventListener('garden:inventory-action', event => {
        if (saving || drag) return;
        const { action, id } = event.detail;
        if (!draft) beginEditor();
        if (action === 'default') {
            const previous = draft.inventory.find(item => item.id === draft.background_id);
            if (previous && !previous.is_removable) return;
            draft.background_id = null;
            draft.background = null;
        } else {
            const item = draft.inventory.find(candidate => candidate.id === id);
            if (!item || draft.delete_items.includes(id) || (item.expires_at && Date.parse(item.expires_at) <= Date.now())) return;
            if (action === 'delete') {
                if (!item.is_deletable) return;
                markDeleted(`item:${id}`);
                saveButton.focus();
                return;
            }
            if (action === 'retrieve') {
                if (!item.is_removable) return;
                if (item.type === 'background' && draft.background_id === id) {
                    draft.background_id = null;
                    draft.background = null;
                } else if (item.type === 'placeable' && draft.items.some(placed => placed.key === `item:${id}`)) {
                    dropItem(`item:${id}`);
                } else return;
            } else if (action === 'background') {
                if (item.type !== 'background') return;
                const previous = draft.inventory.find(candidate => candidate.id === draft.background_id);
                if (previous && previous.id !== id && !previous.is_removable) return;
                draft.background_id = id;
                draft.background = item.image;
            } else if (action === 'place') {
                if (item.type !== 'placeable' || !item.image || draft.items.some(placed => placed.key === `item:${id}`)) return;
                const nextCount = draft.items.length + 1;
                if (nextCount > Number(inventoryDialog.dataset.placedLimit) && nextCount > state.items.length) {
                    showSaveError(inventoryDialog.dataset.placementFull);
                    return;
                }
                const placed = {
                    ...item, key: `item:${id}`, position_x: 0, position_y: 0, flip_x: false,
                    rotation_angle: 0, scale: 1, resizable: true,
                    z_index: Math.max(-1, ...draft.items.map(row => row.z_index)) + 1,
                };
                position(placed, scene.offsetWidth / 2, scene.offsetHeight / 2);
                draft.items.push(placed);
                selected = placed;
            }
        }
        render();
        if (!inventoryDialog?.open && action !== 'retrieve') saveButton.focus();
    });
}
