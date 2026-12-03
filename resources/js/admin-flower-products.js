import { productTranslations } from './admin-product-translations';

const section = document.querySelector('[data-flower-products]');

if (section) {
    const dialog = section.querySelector('dialog');
    const form = dialog.querySelector('form');
    const translations = productTranslations(form);
    const fields = [...form.querySelectorAll('[data-stage]')];
    const rows = section.querySelector('[data-flower-rows]');
    const empty = rows.querySelector('[data-flower-empty]');
    const template = section.querySelector('[data-flower-row]');
    const error = form.querySelector('[role="alert"]');
    let products = JSON.parse(section.dataset.products);
    let idx = null;
    let busy = false;

    const current = () => products.find((product) => product.idx === idx);
    const details = () => ({
        product_name: form.elements.product_name.value,
        translations: translations.values(),
        appearance_weight: form.elements.appearance_weight.value,
        is_active: form.elements.is_active.value,
        is_admin_only: form.elements.is_admin_only.checked,
    });

    function renderRows() {
        rows.querySelectorAll('[data-product]').forEach((row) => row.remove());
        const fragment = document.createDocumentFragment();
        for (const product of products) {
            const row = template.content.firstElementChild.cloneNode(true);
            row.dataset.product = product.idx;
            row.cells[0].textContent = product.name;
            fields.forEach((field, index) => {
                const image = product.stages[field.dataset.stage];
                const cell = row.cells[index + 1];
                if (image) {
                    cell.querySelector('img').src = image.url;
                    cell.querySelector('img').hidden = false;
                }
                cell.querySelector('small').textContent = image ? `${image.width} × ${image.height} px` : '미등록';
            });
            row.cells[6].textContent = product.appearance_weight;
            row.cells[7].textContent = `${product.probability}%`;
            row.cells[8].textContent = `${product.is_active ? '사용' : '미사용'}${product.is_admin_only ? ' · 관리자 전용' : ''}`;
            fragment.append(row);
        }
        rows.prepend(fragment);
        empty.hidden = products.length > 0;
    }

    function renderStage(field, resetWidth = false) {
        const image = current()?.stages[field.dataset.stage];
        const preview = field.querySelector('img');
        if (image) preview.src = image.url;
        else preview.removeAttribute('src');
        preview.hidden = !image;
        field.querySelector('.admin-flower-preview span').hidden = !!image;
        field.querySelector('[data-delete-image]').disabled = !image || busy;
        if (image || resetWidth) field.querySelector('[data-width]').value = image?.width ?? 68;
        field.querySelector('output').value = image ? `${image.height} px` : '—';
    }

    function open(product = null) {
        if (busy || dialog.open) return;
        form.reset();
        translations.reset(product?.translations);
        error.hidden = true;
        idx = product?.idx ?? null;
        form.querySelector('h2').textContent = product ? '꽃 상품 수정' : '꽃 등록';
        form.elements.product_name.value = product?.name ?? '';
        form.elements.appearance_weight.value = product?.appearance_weight ?? 100;
        form.elements.is_active.value = product?.is_active ? '1' : '0';
        form.elements.is_admin_only.checked = !!product?.is_admin_only;
        fields.forEach((field) => renderStage(field, true));
        dialog.showModal();
    }

    async function request(path, method, data) {
        const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': form.elements._token.value };
        if (data && !(data instanceof FormData)) {
            headers['Content-Type'] = 'application/json';
            data = JSON.stringify(data);
        }
        const response = await fetch(section.dataset.endpoint + path, { method, headers, body: data });
        const result = response.headers.get('content-type')?.includes('application/json') ? await response.json() : null;
        if (!response.ok || !result) {
            const message = Object.values(result?.errors ?? {}).flat()[0];
            throw new Error(message ?? '변경을 저장하지 못했습니다. 로그인 상태를 확인한 뒤 다시 시도해 주세요.');
        }
        products = result.products;
        renderRows();
        return result;
    }

    async function ensureProduct() {
        if (idx === null) {
            const result = await request('', 'POST', details());
            idx = result.idx;
            form.querySelector('h2').textContent = '꽃 상품 수정';
        }
    }

    async function run(action) {
        if (busy) return;
        busy = true;
        error.hidden = true;
        const controls = [...form.querySelectorAll('input, select, button')];
        controls.forEach((control) => { control.disabled = true; });
        try {
            await action();
        } catch (failure) {
            error.textContent = failure instanceof TypeError ? '연결에 실패했습니다. 다시 시도해 주세요.' : failure.message;
            error.hidden = false;
        } finally {
            busy = false;
            controls.forEach((control) => { control.disabled = false; });
            fields.forEach((field) => renderStage(field));
        }
    }

    translations.bind(run);
    section.querySelector('[data-register-flower]').addEventListener('click', () => open());
    rows.addEventListener('click', (event) => {
        const edit = event.target.closest('[data-edit-flower]');
        if (edit) open(products.find((product) => String(product.idx) === edit.closest('tr').dataset.product));

        const copy = event.target.closest('[data-copy-flower]');
        if (!copy || busy) return;
        const product = products.find((entry) => String(entry.idx) === copy.closest('tr').dataset.product);
        if (!product || !window.confirm(`${product.name} 상품을 복사하시겠습니까?`)) return;
        busy = true;
        request(`/${product.idx}/copy`, 'POST').then((result) => {
            busy = false;
            open(products.find((entry) => entry.idx === result.idx));
        }).catch((failure) => {
            busy = false;
            window.alert(failure.message);
        });
    });
    dialog.addEventListener('cancel', (event) => { if (busy) event.preventDefault(); });
    dialog.addEventListener('click', (event) => { if (busy && event.target === dialog) event.stopImmediatePropagation(); });

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        run(async () => {
            await ensureProduct();
            await request(`/${idx}`, 'PATCH', details());
            dialog.close();
        });
    });

    fields.forEach((field) => {
        const file = field.querySelector('input[type="file"]');
        const width = field.querySelector('[data-width]');
        const imagePath = () => `/${idx}/images/${field.dataset.stage}`;
        const saveImage = (upload) => {
            if (!width.reportValidity() || (idx === null && !form.reportValidity())) {
                file.value = '';
                return;
            }
            const data = new FormData();
            data.set('width', width.value);
            if (upload) data.set('image', upload);
            run(async () => {
                await ensureProduct();
                await request(imagePath(), 'POST', data);
            });
            file.value = '';
        };
        file.addEventListener('change', () => { if (file.files[0]) saveImage(file.files[0]); });
        width.addEventListener('change', () => {
            if (current()?.stages[field.dataset.stage]) saveImage();
        });
        field.querySelector('[data-delete-image]').addEventListener('click', () => {
            if (!window.confirm('단계 이미지를 삭제하시겠습니까?')) return;
            run(async () => {
                await request(imagePath(), 'DELETE');
                form.elements.is_active.value = current().is_active ? '1' : '0';
            });
        });
    });
}
