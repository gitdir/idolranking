const viewport = document.querySelector('[data-garden-viewport]');
const card = document.querySelector('#garden-flower-info');
const information = document.querySelector('#garden-flower-information');

if (viewport && card && information) {
    const flowers = JSON.parse(information.textContent);
    const dialog = document.querySelector('#garden-flower-nickname');
    const form = dialog?.querySelector('form');
    const input = form?.elements.nickname;
    const save = form?.querySelector('[type="submit"]');
    const alert = form?.querySelector('[role="alert"]');
    const add = card.querySelector('[data-flower-add]');
    const rename = card.querySelector('[data-flower-rename]');
    const field = name => card.querySelector(`[data-flower-${name}]`);
    let anchor = null;
    let pointer = null;
    let moved = false;
    let saving = false;

    const close = () => {
        anchor?.setAttribute('aria-expanded', 'false');
        anchor = null;
        card.hidden = true;
    };
    const editing = () => viewport.hasAttribute('data-garden-editing');
    const blocked = () => editing() || ['dragging', 'item-dragging', 'pan-gesture']
        .some(state => viewport.hasAttribute(`data-garden-${state}`));

    const position = () => {
        if (!anchor) return;
        if (!anchor.isConnected) return close();
        const target = anchor.querySelector('.fan-garden-item-hitbox').getBoundingClientRect();
        const canvas = viewport.getBoundingClientRect();
        const width = document.documentElement.clientWidth;
        const height = window.innerHeight;
        const leftEdge = Math.max(0, canvas.left, target.left);
        const rightEdge = Math.min(width, canvas.right, target.right);
        const topEdge = Math.max(0, canvas.top, target.top);
        const bottomEdge = Math.min(height, canvas.bottom, target.bottom);
        if (rightEdge <= leftEdge || bottomEdge <= topEdge) return close();

        const center = (leftEdge + rightEdge) / 2;
        const x = Math.max(8, Math.min(width - card.offsetWidth - 8, center - card.offsetWidth / 2));
        const above = topEdge - card.offsetHeight - 10;
        const below = above < 8 && height - bottomEdge > topEdge;
        const y = Math.max(8, Math.min(height - card.offsetHeight - 8, below ? bottomEdge + 10 : above));
        card.style.left = `${x}px`;
        card.style.top = `${y}px`;
        card.style.setProperty('--flower-arrow-x', `${Math.max(12, Math.min(card.offsetWidth - 12, center - x))}px`);
        card.toggleAttribute('data-below', below);
    };

    const paint = () => {
        const info = flowers[anchor.dataset.gardenFlower];
        field('nickname').textContent = info.nickname || (add ? '' : info.idol);
        field('nickname').hidden = !field('nickname').textContent;
        if (add) add.hidden = Boolean(info.nickname);
        if (rename) rename.hidden = !info.nickname;
        field('duration').textContent = info.duration;
        field('idol').textContent = info.idol;
        field('idol').hidden = !info.nickname && !add;
        field('group').textContent = info.group ?? '';
        field('group').hidden = !info.group;
        field('stage').textContent = info.stage;
        field('affection').textContent = info.affection;
        field('current').textContent = info.affection;
        field('threshold').textContent = info.next ?? '';
        field('next').hidden = info.next === null;
        card.querySelector('progress').value = info.progress ?? 0;
        card.hidden = false;
        position();
    };

    const toggle = flower => {
        if (blocked() || !flowers[flower.dataset.gardenFlower]) return;
        const alreadyOpen = anchor === flower;
        close();
        if (alreadyOpen) return;
        anchor = flower;
        anchor.setAttribute('aria-expanded', 'true');
        paint();
    };

    document.addEventListener('pointerdown', event => {
        if (pointer) {
            moved = true;
            close();
            return;
        }
        moved = false;
        if (viewport.contains(event.target)) pointer = { id: event.pointerId, x: event.clientX, y: event.clientY };
    });
    document.addEventListener('pointermove', event => {
        if (pointer?.id === event.pointerId && Math.hypot(event.clientX - pointer.x, event.clientY - pointer.y) > 6) {
            moved = true;
            close();
        }
    });
    const endPointer = event => {
        if (pointer?.id === event.pointerId) pointer = null;
    };
    document.addEventListener('pointerup', endPointer);
    document.addEventListener('pointercancel', endPointer);
    viewport.addEventListener('garden:scene-gesture', () => {
        moved = true;
        close();
    });

    document.addEventListener('click', event => {
        if (card.contains(event.target) || dialog?.open || dialog?.contains(event.target)) return;
        const flower = event.target.closest('[data-garden-flower]');
        if (flower && viewport.contains(flower)) {
            if (!moved || event.detail === 0) toggle(flower);
        } else {
            close();
        }
    });
    viewport.addEventListener('keydown', event => {
        const flower = event.target.closest('[data-garden-flower]');
        if (!flower || editing() || !['Enter', ' '].includes(event.key)) return;
        event.preventDefault();
        if (!event.repeat) toggle(flower);
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !dialog?.open) close();
    });
    new MutationObserver(() => {
        if (editing()) close();
        else for (const flower of viewport.querySelectorAll('[data-garden-flower]')) {
            const info = flowers[flower.dataset.gardenFlower];
            if (info) flower.setAttribute('aria-label', info.nickname || info.idol);
        }
    }).observe(viewport, { attributes: true, attributeFilter: ['data-garden-editing'] });
    window.addEventListener('resize', position);
    window.addEventListener('scroll', position, { capture: true, passive: true });

    if (dialog) {
        const count = () => {
            const length = [...input.value].length;
            form.querySelector('output').textContent = `${length} / 20`;
            save.disabled = saving || length > 20;
        };
        const openDialog = () => {
            if (!anchor) return;
            dialog.dataset.flowerId = anchor.dataset.gardenFlower;
            input.value = flowers[dialog.dataset.flowerId].nickname;
            alert.hidden = true;
            count();
            dialog.showModal();
        };
        add.addEventListener('click', openDialog);
        rename.addEventListener('click', openDialog);
        input.addEventListener('input', count);
        dialog.querySelector('[data-nickname-cancel]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', event => {
            if (event.target === dialog && !saving) dialog.close();
        });
        dialog.addEventListener('cancel', event => {
            if (saving) event.preventDefault();
        });

        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (save.disabled) return;
            saving = true;
            count();
            const cancel = dialog.querySelector('[data-nickname-cancel]');
            cancel.disabled = true;
            alert.hidden = true;
            const id = dialog.dataset.flowerId;
            try {
                const response = await fetch(form.dataset.url, {
                    method: 'PUT',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.dataset.csrf },
                    body: JSON.stringify({ flower_idx: id, nickname: input.value.trim() }),
                });
                const data = await response.json();
                if (!response.ok) throw new Error(data.errors?.nickname?.[0] || form.dataset.error);
                flowers[id].nickname = data.nickname;
                const flower = viewport.querySelector(`[data-garden-flower="${id}"]`);
                flower?.setAttribute('aria-label', data.nickname || flowers[id].idol);
                dialog.close();
                if (anchor?.dataset.gardenFlower === id) {
                    paint();
                    (data.nickname ? rename : add).focus();
                }
            } catch (error) {
                alert.textContent = error instanceof SyntaxError ? form.dataset.error : error.message || form.dataset.error;
                alert.hidden = false;
            } finally {
                saving = false;
                cancel.disabled = false;
                count();
            }
        });
    }
}
