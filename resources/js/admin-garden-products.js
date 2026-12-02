const section = document.querySelector('[data-garden-products]');

if (section) {
    const endpoint = section.dataset.endpoint;
    const dialog = section.querySelector('dialog');
    const form = dialog.querySelector('form');
    const rows = section.querySelector('[data-product-rows]');
    const imageInput = form.querySelector('input[type="file"]');
    const width = form.querySelector('[data-product-width]');
    const category = form.elements.category_code;
    const categoryPlaceholder = category.options[0];
    const error = form.querySelector('[role="alert"]');
    let products = JSON.parse(section.dataset.products);
    let selected = null;
    let busy = false;
    const field = name => form.elements[name];
    const current = () => products.find(item => item.idx === selected);
    const detailFields = [
        'product_name', 'category_code', 'item_type', 'heart_price', 'duration_mode', 'duration_days',
    ];
    const optionFields = [
        'is_flippable', 'is_rotatable', 'is_removable', 'is_deletable', 'is_on_sale', 'is_active',
    ];
    const details = () => Object.fromEntries([
        ...detailFields.map(name => [name, field(name).value]),
        ...optionFields.map(name => [name, field(name).checked ? '1' : '0']),
    ]);

    function renderRows() {
        rows.replaceChildren();
        if (!products.length) {
            const cell = rows.insertRow().insertCell();
            cell.colSpan = 9;
            cell.textContent = '등록된 일반 상품이 없습니다.';
            return;
        }
        for (const item of products) {
            const row = rows.insertRow();
            row.dataset.product = item.idx;
            const cell = value => { const td = row.insertCell(); td.textContent = value; return td; };
            cell(item.name);
            cell(item.category_label);
            const imageCell = row.insertCell();
            if (item.image) {
                const img = document.createElement('img');
                img.src = item.image;
                img.alt = item.name;
                img.loading = 'lazy';
                imageCell.append(img);
            } else imageCell.textContent = '미등록';
            cell(item.item_type === 'background' ? '정원 전체' : `${item.width} × ${item.height} px`);
            cell(`${Number(item.heart_price).toLocaleString('ko-KR')} 하트`);
            cell(item.duration_days === null ? '영구' : `${item.duration_days}일`);
            cell(item.is_on_sale ? '판매' : '판매 안 함');
            cell(item.is_active ? '사용' : '미사용');
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'admin-action-button';
            button.textContent = '수정';
            row.insertCell().append(button);
        }
    }

    function syncOptions() {
        const timed = field('duration_mode').value === 'days';
        field('duration_days').disabled = !timed;
        field('duration_days').required = timed;
        const background = field('item_type').value === 'background';
        if (background) width.value = 900;
        else if (!current() && width.value === '900') width.value = 68;
        width.disabled = background;
        form.querySelector('[data-background-note]').hidden = !background;
        for (const name of ['is_flippable', 'is_rotatable']) {
            field(name).disabled = background;
            if (background) field(name).checked = false;
        }
        if (background) form.querySelector('[data-product-height]').value = '정원 전체';
    }

    function renderImage() {
        const item = current();
        const image = dialog.querySelector('.admin-flower-preview img');
        if (item?.image) image.src = item.image;
        else image.removeAttribute('src');
        image.hidden = !item?.image;
        dialog.querySelector('.admin-flower-preview span').hidden = !!item?.image;
        width.value = item?.width ?? 68;
        form.querySelector('[data-product-height]').value = item?.image ? `${item.height} px` : '이미지 선택 후 계산';
        syncOptions();
    }

    function open(item = null) {
        if (busy || dialog.open) return;
        form.reset();
        selected = item?.idx ?? null;
        categoryPlaceholder.textContent = '카테고리 선택';
        form.querySelector('h2').textContent = item ? '일반 상품 수정' : '상품 등록';
        if (item) {
            for (const name of ['product_name', 'category_code', 'item_type', 'heart_price']) {
                field(name).value = String(item[name]);
            }
            for (const name of optionFields) {
                field(name).checked = item[name] === 1;
            }
            if (category.selectedIndex === -1) {
                categoryPlaceholder.textContent = `기존 코드: ${item.category_code} · 카테고리 선택`;
                category.value = '';
            }
        }
        field('item_type').disabled = !!item;
        field('duration_mode').value = item?.duration_days == null ? 'permanent' : 'days';
        field('duration_days').value = item?.duration_days ?? 30;
        error.hidden = true;
        renderImage();
        dialog.showModal();
    }

    async function request(path, method, data) {
        const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': field('_token').value };
        if (data && !(data instanceof FormData)) {
            headers['Content-Type'] = 'application/json';
            data = JSON.stringify(data);
        }
        const response = await fetch(endpoint + path, { method, headers, body: data });
        const result = response.headers.get('content-type')?.includes('application/json') ? await response.json() : null;
        if (!response.ok || !result) throw new Error(Object.values(result?.errors ?? {}).flat()[0] ?? '저장하지 못했습니다. 다시 시도해 주세요.');
        products = result.products;
        renderRows();
        return result;
    }

    async function ensureProduct() {
        if (selected !== null) return;
        const result = await request('', 'POST', details());
        selected = result.idx;
        field('item_type').disabled = true;
        form.querySelector('h2').textContent = '일반 상품 수정';
    }

    async function run(action) {
        if (busy) return;
        busy = true;
        error.hidden = true;
        const controls = [...form.querySelectorAll('input, select, button')];
        controls.forEach(control => { control.disabled = true; });
        try { await action(); }
        catch (exception) {
            error.textContent = exception instanceof TypeError ? '연결에 실패했습니다. 다시 시도해 주세요.' : exception.message;
            error.hidden = false;
        } finally {
            busy = false;
            controls.forEach(control => { control.disabled = false; });
            field('item_type').disabled = selected !== null;
            syncOptions();
        }
    }

    section.querySelector('[data-register-product]').addEventListener('click', () => open());
    rows.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (button) open(products.find(item => String(item.idx) === button.closest('tr').dataset.product));
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        if (!form.reportValidity()) return;
        run(async () => {
            await ensureProduct();
            await request(`/${selected}`, 'PATCH', details());
            dialog.close();
        });
    });
    imageInput.addEventListener('change', () => {
        const upload = imageInput.files[0];
        if (!upload || !form.reportValidity()) return;
        const data = new FormData();
        data.set('width', field('item_type').value === 'background' ? '900' : width.value);
        data.set('image', upload);
        run(async () => {
            await ensureProduct();
            await request(`/${selected}/image`, 'POST', data);
            imageInput.value = '';
            renderImage();
        });
    });
    width.addEventListener('change', () => {
        if (!current()?.image || !width.reportValidity()) return;
        const data = new FormData();
        data.set('width', width.value);
        run(async () => { await request(`/${selected}/image`, 'POST', data); renderImage(); });
    });
    field('duration_mode').addEventListener('change', syncOptions);
    field('item_type').addEventListener('change', syncOptions);
    form.querySelector('[data-close-admin-dialog]').addEventListener('click', () => dialog.close());
    renderRows();
}
