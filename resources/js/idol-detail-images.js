const openOriginalImage = (image) => {
    window.open(image.dataset.originalSrc || image.src, '_blank', 'popup=yes,width=900,height=700,scrollbars=yes,resizable=yes,noopener,noreferrer');
};

document.querySelectorAll('.idol-detail-images img[data-idol-image-popup]').forEach((image) => {
    image.addEventListener('click', () => openOriginalImage(image));
    image.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        event.preventDefault();
        openOriginalImage(image);
    });
});
