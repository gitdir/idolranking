<script>
(() => {
    const root = document.querySelector(@json($selector));
    if (!root) return;

    const linkImage = image => {
        const source = image.getAttribute('src');
        let link = image.parentElement?.matches('a[data-garden-original-image]') ? image.parentElement : null;
        if (!link && source) {
            link = document.createElement('a');
            link.dataset.gardenOriginalImage = '';
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.style.display = 'contents';
            image.before(link);
            link.append(image);
        }
        if (!link) return;
        if (source && !image.hidden) {
            link.href = source;
            link.hidden = false;
            image.style.cursor = 'pointer';
        } else {
            link.removeAttribute('href');
            link.hidden = image.hidden;
            image.style.cursor = '';
        }
    };
    const observer = new MutationObserver(records => {
        const images = new Set();
        for (const record of records) {
            if (record.type === 'attributes') images.add(record.target);
            for (const node of record.addedNodes) {
                if (node instanceof HTMLImageElement) images.add(node);
                else if (node instanceof Element) node.querySelectorAll('img').forEach(image => images.add(image));
            }
        }
        images.forEach(linkImage);
    });
    observer.observe(root, { subtree: true, childList: true, attributes: true, attributeFilter: ['src', 'hidden'] });
    root.querySelectorAll('img').forEach(linkImage);
})();
</script>
