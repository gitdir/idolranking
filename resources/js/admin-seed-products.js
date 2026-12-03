import { productTranslations } from './admin-product-translations';

const section = document.querySelector('[data-seed-products]');

if (section) {
    const endpoint = section.dataset.endpoint;
    const dialog = section.querySelector('.admin-seed-dialog');
    const form = dialog.querySelector('form');
    const translations = productTranslations(form);
    const weightsDialog = section.querySelector('.admin-seed-weights-dialog');
    const weightsForm = weightsDialog.querySelector('form');
    const rows = section.querySelector('[data-seed-rows]');
    const weightRows = section.querySelector('[data-weight-rows]');
    const imageInput = form.querySelector('input[type="file"]');
    const width = form.querySelector('[data-seed-width]');
    let products = JSON.parse(section.dataset.products);
    let selected = null;
    let busy = false;

    const current = () => products.find(product => product.idx === selected);
    const csrf = () => form.elements._token.value;
    const details = () => ({
        product_name: form.elements.product_name.value,
        translations: translations.values(),
        appearance_weight: form.elements.appearance_weight.value,
        is_active: form.elements.is_active.value,
        is_admin_only: form.elements.is_admin_only.checked,
    });
    const cell = (row, content) => {
        const td = row.insertCell();
        td.textContent = String(content);
        return td;
    };
    const preview = (parent, url, alt) => {
        const image = document.createElement('img');
        image.src = url;
        image.alt = alt;
        image.loading = 'lazy';
        parent.append(image);
    };

    function renderRows() {
        rows.replaceChildren();
        if (!products.length) {
            const row = rows.insertRow();
            const empty = cell(row, '등록된 씨앗 상품이 없습니다.');
            empty.colSpan = 6;
            empty.className = 'admin-table-empty';
            return;
        }
        for (const seed of products) {
            const row = rows.insertRow();
            row.dataset.seed = seed.idx;
            cell(row, seed.name);
            const imageCell = row.insertCell();
            if (seed.image) preview(imageCell, seed.image, seed.name);
            else imageCell.textContent = '미등록';
            const dimensions = document.createElement('small');
            dimensions.textContent = `${seed.width} × ${seed.height} px`;
            imageCell.append(dimensions);
            cell(row, seed.appearance_weight);
            cell(row, `${seed.probability}%`);
            cell(row, `${seed.is_active ? '사용' : '미사용'}${seed.is_admin_only ? ' · 관리자 전용' : ''}`);
            const actions = row.insertCell();
            for (const [label, action] of [['수정', 'edit'], ['꽃 가중치 설정', 'weights']]) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'admin-action-button';
                button.dataset.seedAction = action;
                button.textContent = label;
                actions.append(button);
            }
        }
    }

    function renderImage() {
        const seed = current();
        const image = dialog.querySelector('.admin-flower-preview img');
        if (seed?.image) image.src = seed.image;
        else image.removeAttribute('src');
        image.hidden = !seed?.image;
        dialog.querySelector('.admin-flower-preview span').hidden = !!seed?.image;
        if (seed) width.value = seed.width;
        dialog.querySelector('[data-seed-height]').value = seed ? `${seed.height} px` : '이미지 선택 후 계산';
    }

    function open(seed = null) {
        if (busy || dialog.open) return;
        form.reset();
        translations.reset(seed?.translations);
        selected = seed?.idx ?? null;
        form.querySelector('h2').textContent = seed ? '씨앗 상품 수정' : '씨앗 등록';
        form.elements.product_name.value = seed?.name ?? '';
        form.elements.appearance_weight.value = seed?.appearance_weight ?? 100;
        form.elements.is_active.value = seed?.is_active ? '1' : '0';
        form.elements.is_admin_only.checked = !!seed?.is_admin_only;
        width.value = seed?.width ?? 22;
        form.querySelector('[role="alert"]').hidden = true;
        renderImage();
        dialog.showModal();
    }

    async function request(path, method, data) {
        const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() };
        if (data && !(data instanceof FormData)) {
            headers['Content-Type'] = 'application/json';
            data = JSON.stringify(data);
        }
        const response = await fetch(endpoint + path, { method, headers, body: data });
        const result = response.headers.get('content-type')?.includes('application/json') ? await response.json() : null;
        if (!response.ok || !result) {
            throw new Error(Object.values(result?.errors ?? {}).flat()[0] ?? '저장하지 못했습니다. 다시 시도해 주세요.');
        }
        products = result.products;
        renderRows();
        return result;
    }

    async function ensureSeed() {
        if (selected !== null) return;
        const result = await request('', 'POST', details());
        selected = result.idx;
        form.querySelector('h2').textContent = '씨앗 상품 수정';
    }

    async function run(target, action) {
        if (busy) return;
        busy = true;
        const alert = target.querySelector('[role="alert"]');
        alert.hidden = true;
        const controls = [...target.querySelectorAll('input, select, button')];
        controls.forEach(control => { control.disabled = true; });
        try {
            await action();
        } catch (failure) {
            alert.textContent = failure instanceof TypeError ? '연결에 실패했습니다. 다시 시도해 주세요.' : failure.message;
            alert.hidden = false;
        } finally {
            busy = false;
            controls.forEach(control => { control.disabled = false; });
            if (target === form) renderImage();
        }
    }

    translations.bind(action => run(form, action));
    section.querySelector('[data-register-seed]').addEventListener('click', () => open());
    rows.addEventListener('click', async event => {
        const button = event.target.closest('[data-seed-action]');
        if (!button) return;
        const seed = products.find(product => String(product.idx) === button.closest('tr').dataset.seed);
        if (button.dataset.seedAction === 'edit') open(seed);
        else {
            if (busy || weightsDialog.open) return;
            busy = true;
            try {
                await request('', 'GET');
                busy = false;
                openWeights(products.find(product => product.idx === seed.idx));
            } catch (failure) {
                window.alert(failure instanceof TypeError ? '연결에 실패했습니다. 다시 시도해 주세요.' : failure.message);
            } finally {
                busy = false;
            }
        }
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        run(form, async () => {
            await ensureSeed();
            await request(`/${selected}`, 'PATCH', details());
            dialog.close();
        });
    });
    imageInput.addEventListener('change', () => {
        const upload = imageInput.files[0];
        if (!upload || !form.reportValidity() || !width.reportValidity()) return;
        const data = new FormData();
        data.set('width', width.value);
        data.set('image', upload);
        run(form, async () => {
            await ensureSeed();
            await request(`/${selected}/image`, 'POST', data);
            imageInput.value = '';
        });
    });
    width.addEventListener('change', () => {
        if (!current()?.image || !width.reportValidity()) return;
        const data = new FormData();
        data.set('width', width.value);
        run(form, () => request(`/${selected}/image`, 'POST', data));
    });

    function calculateWeights() {
        const entries = [...weightRows.querySelectorAll('tr')].map(row => {
            const flower = current().flowers.find(item => item.idx === Number(row.dataset.flower));
            const multiplier = Number(row.querySelector('input').value);
            const effective = Number.isFinite(multiplier) && multiplier >= 0
                ? flower.eligible_base_weight * multiplier : 0;
            row.cells[4].textContent = effective.toLocaleString('ko-KR', { maximumFractionDigits: 3 });
            return { row, effective };
        });
        const total = entries.reduce((sum, entry) => sum + entry.effective, 0);
        const selectable = current().is_active && Number(current().appearance_weight) > 0 && current().image_valid;
        for (const entry of entries) {
            entry.row.cells[5].textContent = `${(selectable && total ? 100 * entry.effective / total : 0).toFixed(2)}%`;
        }
    }

    function openWeights(seed) {
        if (busy || weightsDialog.open) return;
        selected = seed.idx;
        weightRows.replaceChildren();
        for (const flower of seed.flowers) {
            const row = weightRows.insertRow();
            row.dataset.flower = flower.idx;
            cell(row, flower.name);
            const imageCell = row.insertCell();
            if (flower.image) preview(imageCell, flower.image, flower.name);
            else imageCell.textContent = '미등록';
            cell(row, flower.base_weight);
            const input = document.createElement('input');
            input.type = 'number';
            input.min = '0';
            input.max = '1000';
            input.step = '0.001';
            input.required = true;
            input.value = flower.multiplier;
            row.insertCell().append(input);
            cell(row, '0');
            cell(row, '0.00%');
        }
        weightsDialog.querySelector('[role="alert"]').hidden = true;
        calculateWeights();
        weightsDialog.showModal();
    }
    weightRows.addEventListener('input', calculateWeights);
    weightsForm.addEventListener('submit', event => {
        event.preventDefault();
        if (!weightsForm.reportValidity()) return;
        const multipliers = {};
        for (const row of weightRows.rows) multipliers[row.dataset.flower] = row.querySelector('input').value;
        run(weightsForm, async () => {
            await request(`/${selected}/flower-weights`, 'PUT', { multipliers });
            weightsDialog.close();
        });
    });
    for (const modal of [dialog, weightsDialog]) {
        modal.querySelector('[data-close-admin-dialog]').addEventListener('click', () => { if (!busy) modal.close(); });
        modal.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    }
    renderRows();
}
