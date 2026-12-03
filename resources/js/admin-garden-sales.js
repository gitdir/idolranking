const refundDialog = document.querySelector('[data-refund-dialog]');

if (refundDialog) {
    const form = refundDialog.querySelector('[data-refund-form]');
    document.querySelectorAll('[data-refund-open]').forEach((button) => button.addEventListener('click', () => {
        form.action = button.dataset.action;
        form.reset();
        refundDialog.querySelector('[data-refund-product]').textContent = button.dataset.product;
        refundDialog.querySelector('[data-refund-buyer]').textContent = button.dataset.buyer;
        refundDialog.querySelector('[data-refund-status]').textContent = button.dataset.status;
        refundDialog.querySelector('[data-refund-heart]').textContent = button.dataset.heart;
        const image = refundDialog.querySelector('[data-refund-image]');
        image.hidden = !button.dataset.image;
        if (button.dataset.image) image.src = button.dataset.image;
        refundDialog.querySelector('[data-refund-warning]').hidden = button.dataset.warning !== '1';
        refundDialog.showModal();
    }));
    refundDialog.querySelector('[data-refund-cancel]').addEventListener('click', () => refundDialog.close());
}
