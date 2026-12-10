import { placementArea } from './fan-garden-area';

const viewport = document.querySelector('[data-garden-viewport]');

if (viewport) {
    const stage = viewport.parentElement;
    const scene = viewport.querySelector('[data-garden-scene]');
    const area = placementArea(scene);
    const grass = scene.querySelector('.fan-garden-background');
    const controls = stage.querySelector('[data-garden-controls]');
    const slider = controls?.querySelector('[data-garden-zoom-slider]');
    const zoomValue = controls?.querySelector('[data-garden-zoom-value]');
    const minPercent = Number(slider?.min ?? 100);
    const maxPercent = Number(slider?.max ?? 300);
    const initialProgress = (Number(viewport.dataset.gardenInitialZoom) - minPercent) / (maxPercent - minPercent);
    const minFitRatio = 0.85 * 0.85 * (2 / 3);
    // 기존 300%의 실제 렌더링 배율을 20% 높인다.
    const maxFitRatio = (0.85 + (3 - 0.85) * 0.75) * (2 / 3) * 1.2;
    const width = scene.offsetWidth;
    const height = scene.offsetHeight;
    const pointers = new Map();
    const clamp = (value, min, max) => Math.min(max, Math.max(min, value));
    const epsilon = 0.0001;
    let viewWidth = 0;
    let viewHeight = 0;
    let clipWidth = 0;
    let clipHeight = 0;
    let grassX = 0;
    let grassY = 0;
    let fit = 0;
    let maxScale = 0;
    let scale = 1;
    let x = 0;
    let y = 0;
    let dragged = false;

    const zoomPercent = () => Math.round(minPercent + (maxPercent - minPercent) * (scale - fit) / (maxScale - fit));

    const constrainOffset = (offset, available, min, max) => {
        if ((max - min) * scale <= available) return (available - (min + max) * scale) / 2;
        return clamp(offset, available - max * scale, -min * scale);
    };

    const render = () => {
        const percent = zoomPercent();
        const zoomed = percent > minPercent;
        // 낮은 배율에서도 확장된 잔디가 덮는 범위 안에서 장면을 이동한다.
        x = constrainOffset(x, clipWidth, area.minX, area.maxX);
        y = constrainOffset(y, clipHeight, area.minY, area.maxY);
        scene.style.transform = `translate(${x}px, ${y}px) scale(${scale})`;
        viewport.toggleAttribute('data-garden-zoomed', zoomed);
        if (!controls) return;
        controls.querySelector('[data-garden-zoom="out"]').disabled = !zoomed;
        controls.querySelector('[data-garden-zoom="reset"]').disabled = !zoomed;
        controls.querySelector('[data-garden-zoom="in"]').disabled = scale >= maxScale - epsilon;
        slider.value = percent;
        slider.setAttribute('aria-valuetext', `${percent}%`);
        zoomValue.textContent = `${percent}%`;
    };

    const zoomTo = (target, from, to = from) => {
        viewport.dispatchEvent(new Event('garden:scene-gesture'));
        const next = clamp(target, fit, maxScale);
        // 확대 전 입력 기준점 아래에 있던 장면 좌표를 유지한다.
        x = to.x - (from.x - x) * next / scale;
        y = to.y - (from.y - y) * next / scale;
        scale = next;
        render();
    };

    const resize = () => {
        const centerX = fit ? (viewWidth / 2 - x) / scale : width / 2;
        const centerY = fit ? (viewHeight / 2 - y) / scale : height / 2;
        const zoom = fit ? scale / fit : null;
        viewWidth = viewport.clientWidth;
        viewHeight = viewport.clientHeight;
        if (!viewWidth || !viewHeight) return;
        const viewportFit = Math.min(viewWidth / width, viewHeight / height);
        fit = viewportFit * minFitRatio;
        maxScale = viewportFit * maxFitRatio;
        // 실제 화면의 소수점 크기까지 덮되 기존 타일 원점은 유지한다.
        const bounds = viewport.getBoundingClientRect();
        clipWidth = Math.max(viewWidth, bounds.width);
        clipHeight = Math.max(viewHeight, bounds.height);
        grassX = Math.ceil((clipWidth - (viewWidth + width * fit) / 2) / fit);
        grassY = Math.ceil((clipHeight - (viewHeight + height * fit) / 2) / fit);
        grass.style.inset = `-${grassY}px -${grassX}px`;
        grass.style.backgroundPosition = `${grassX}px ${grassY}px`;
        scale = zoom === null ? fit + (maxScale - fit) * initialProgress : fit * zoom;
        x = viewWidth / 2 - centerX * scale;
        y = viewHeight / 2 - centerY * scale;
        render();
    };

    const point = (event) => {
        const bounds = viewport.getBoundingClientRect();
        return { x: event.clientX - bounds.left, y: event.clientY - bounds.top };
    };
    const midpoint = (a, b) => ({ x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 });
    const distance = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);
    const center = () => ({ x: viewWidth / 2, y: viewHeight / 2 });

    slider?.addEventListener('input', () => {
        const progress = (slider.valueAsNumber - minPercent) / (maxPercent - minPercent);
        if (fit) zoomTo(fit + (maxScale - fit) * progress, center());
    });

    controls?.addEventListener('click', (event) => {
        const action = event.target.closest('[data-garden-zoom]')?.dataset.gardenZoom;
        if (!action || !fit) return;
        const target = action === 'reset' ? fit : scale * (action === 'in' ? 1.25 : 0.8);
        zoomTo(target, center());
    });

    stage.addEventListener('wheel', (event) => {
        if (!fit || event.ctrlKey || !event.cancelable || viewport.hasAttribute('data-garden-item-resizing')) return;
        const anchor = point(event);
        if (anchor.x < 0 || anchor.y < 0 || anchor.x >= viewWidth || anchor.y >= viewHeight) return;
        const unit = event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? viewHeight : 1;
        const target = clamp(scale * Math.exp(-event.deltaY * unit / 480), fit, maxScale);
        if (Math.abs(target - scale) < epsilon) return;

        event.preventDefault();
        zoomTo(target, anchor);
    }, { passive: false });

    viewport.addEventListener('pointerdown', (event) => {
        if (!fit || event.button !== 0 || !scene.contains(event.target) || pointers.size >= 2) return;
        if (viewport.hasAttribute('data-garden-item-dragging') || viewport.hasAttribute('data-garden-item-resizing') || event.target.closest('[data-garden-resize]')) return;
        if (!pointers.size) dragged = false;
        const current = point(event);
        pointers.set(event.pointerId, { current });
        viewport.setAttribute('data-garden-pan-gesture', '');
        if (pointers.size === 2) {
            dragged = true;
            pointers.forEach((_, id) => viewport.setPointerCapture(id));
        }
    });

    viewport.addEventListener('pointermove', (event) => {
        const pointer = pointers.get(event.pointerId);
        if (!pointer) return;
        const next = point(event);
        if (pointers.size === 2) {
            const other = [...pointers.values()].find(item => item !== pointer).current;
            const before = distance(pointer.current, other);
            if (before > 0) zoomTo(scale * distance(next, other) / before, midpoint(pointer.current, other), midpoint(next, other));
        } else if (next.x !== pointer.current.x || next.y !== pointer.current.y) {
            if (!dragged) viewport.dispatchEvent(new Event('garden:scene-gesture'));
            if (!dragged) viewport.setPointerCapture(event.pointerId);
            dragged = true;
            viewport.setAttribute('data-garden-dragging', '');
            x += next.x - pointer.current.x;
            y += next.y - pointer.current.y;
            render();
        }
        pointer.current = next;
    });

    const endPointer = (event) => {
        pointers.delete(event.pointerId);
        if (!pointers.size) {
            viewport.removeAttribute('data-garden-dragging');
            viewport.removeAttribute('data-garden-pan-gesture');
        }
    };
    viewport.addEventListener('pointerup', endPointer);
    viewport.addEventListener('pointercancel', endPointer);
    viewport.addEventListener('lostpointercapture', (event) => {
        if (event.target === viewport) endPointer(event);
    });
    viewport.addEventListener('pointerleave', (event) => {
        if (event.pointerType === 'mouse' && !viewport.hasPointerCapture(event.pointerId)) endPointer(event);
    });
    viewport.addEventListener('dragstart', (event) => {
        if (scene.contains(event.target)) event.preventDefault();
    });
    viewport.addEventListener('click', (event) => {
        if (dragged && scene.contains(event.target) && event.detail !== 0 && !event.target.closest('[data-garden-controls], [data-garden-editor-controls], .fan-garden-edit-button')) {
            event.preventDefault();
            event.stopPropagation();
        }
    }, true);

    resize();
    new ResizeObserver(resize).observe(viewport);
}
