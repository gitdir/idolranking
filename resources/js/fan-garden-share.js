async function loadImage(url, fallback) {
    const image = new Image();
    image.crossOrigin = 'anonymous';
    image.src = url;
    try {
        await image.decode();
    } catch (error) {
        if (!fallback || fallback === url) throw error;
        image.src = fallback;
        await image.decode();
    }
    return image;
}

async function readPlot(plot) {
    const art = plot.querySelector('.fan-garden-item-art');
    if (!art) return null;
    const style = getComputedStyle(art);
    return {
        x: parseFloat(plot.style.left),
        y: parseFloat(plot.style.top) - plot.offsetHeight / 2,
        width: parseFloat(style.width),
        height: parseFloat(style.height),
        transform: new DOMMatrixReadOnly(style.transform),
        grounded: art.classList.contains('fan-garden-item-art--grounded'),
        layer: Number(plot.style.zIndex),
        image: await loadImage(art.currentSrc || art.src, art.dataset.gardenFallback),
    };
}

function drawPlot(context, plot) {
    const { image, width, height, transform } = plot;
    const scale = Math.min(width / image.naturalWidth, height / image.naturalHeight);
    const drawnWidth = image.naturalWidth * scale;
    const drawnHeight = image.naturalHeight * scale;
    context.save();
    context.translate(plot.x, plot.y);
    // The artwork rotates and flips around the center of its logical box.
    context.transform(transform.a, transform.b, transform.c, transform.d, 0, 0);
    context.drawImage(image, -drawnWidth / 2, plot.grounded ? height / 2 - drawnHeight : -drawnHeight / 2,
        drawnWidth, drawnHeight);
    context.restore();
}

async function exportGarden(scene) {
    const viewport = scene.closest('[data-garden-viewport]');
    const width = viewport.clientWidth;
    const height = viewport.clientHeight;
    const transform = new DOMMatrixReadOnly(getComputedStyle(scene).transform);
    const resolution = 3;
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(width * resolution);
    canvas.height = Math.round(height * resolution);
    const context = canvas.getContext('2d');
    const background = scene.querySelector('.fan-garden-background');
    const style = getComputedStyle(background);
    const [tileWidth, tileHeight] = style.backgroundSize.split(' ').map(parseFloat);
    const backgroundUrl = style.backgroundImage.match(/^url\("(.*)"\)$/)?.[1] ?? background.dataset.defaultBackground;
    const [tile, plots] = await Promise.all([
        loadImage(backgroundUrl),
        Promise.all([...scene.querySelectorAll('[data-garden-plot]')].map(readPlot)),
    ]);

    context.fillStyle = style.backgroundColor;
    context.fillRect(0, 0, canvas.width, canvas.height);
    // 화면에 보이는 장면의 변환을 그대로 적용하고 캔버스 경계에서 잘라낸다.
    context.setTransform(resolution * transform.a, resolution * transform.b,
        resolution * transform.c, resolution * transform.d,
        resolution * transform.e, resolution * transform.f);
    const left = -transform.e / transform.a;
    const top = -transform.f / transform.d;
    const right = (width - transform.e) / transform.a;
    const bottom = (height - transform.f) / transform.d;
    for (let y = Math.floor(top / tileHeight) * tileHeight; y < bottom; y += tileHeight) {
        for (let x = Math.floor(left / tileWidth) * tileWidth; x < right; x += tileWidth) {
            context.drawImage(tile, x, y, tileWidth, tileHeight);
        }
    }
    plots.filter(Boolean).sort((a, b) => a.layer - b.layer).forEach(plot => drawPlot(context, plot));

    return new Promise((resolve, reject) => {
        canvas.toBlob(blob => blob ? resolve(blob) : reject(new Error('PNG export failed')), 'image/png');
    });
}

const trigger = document.querySelector('.fan-garden-share-button');
if (trigger) {
    const dialog = document.getElementById(trigger.getAttribute('aria-controls'));
    const scene = trigger.closest('[data-garden-viewport]').querySelector('[data-garden-scene]');
    const preview = dialog.querySelector('[data-garden-share-image]');
    const message = dialog.querySelector('[data-garden-share-message]');
    const download = dialog.querySelector('[data-garden-share-download]');
    let generation = 0;

    function releasePreview() {
        if (download.href) URL.revokeObjectURL(download.href);
        download.removeAttribute('href');
        download.hidden = true;
        preview.removeAttribute('src');
        preview.hidden = true;
    }

    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        generation++;
        releasePreview();
    });
    trigger.addEventListener('click', async () => {
        const current = ++generation;
        releasePreview();
        message.textContent = message.dataset.loading;
        let timeout;
        try {
            const deadline = new Promise((_, reject) => {
                timeout = setTimeout(() => reject(new Error('Garden export timed out')), 10000);
            });
            const blob = await Promise.race([exportGarden(scene), deadline]);
            if (!dialog.open || current !== generation) return;
            download.href = preview.src = URL.createObjectURL(blob);
            download.hidden = preview.hidden = false;
            message.textContent = '';
        } catch {
            if (dialog.open && current === generation) message.textContent = message.dataset.error;
        } finally {
            clearTimeout(timeout);
        }
    });
}
