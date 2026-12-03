import { productTranslations } from './admin-product-translations';

const section = document.querySelector('[data-garden-products]');

if (section) {
    const welcome = section.dataset.welcome === '1';
    const endpoint = section.dataset.endpoint;
    const dialog = section.querySelector('dialog');
    const form = dialog.querySelector('form');
    const translations = productTranslations(form);
    const rows = section.querySelector('[data-product-rows]');
    const welcomeStatus = section.querySelector('[data-welcome-status]');
    const imageInput = form.querySelector('input[type="file"]');
    const preview = form.querySelector('.admin-flower-preview img');
    const previewPlaceholder = form.querySelector('.admin-flower-preview span');
    const height = form.querySelector('[data-product-height]');
    const width = form.querySelector('[data-product-width]');
    const category = form.elements.category_code;
    const categoryPlaceholder = category.options[0];
    const error = form.querySelector('[role="alert"]');
    let products = JSON.parse(section.dataset.products);
    let selected = null;
    let busy = false;
    let pendingWelcomeActions = 0;
    let previewUrl = null;
    const welcomeOptions = {
        enabled: { column: 'welcome_enabled', label: '신규 지급' },
        place: { column: 'welcome_auto_place', label: '배치' },
    };
    const field = name => form.elements[name];
    const current = () => products.find(item => item.idx === selected);
    const detailFields = [
        'product_name', 'category_code', 'item_type', 'heart_price', 'duration_mode', 'duration_days', 'sales_limit',
    ];
    const optionFields = [
        'is_flippable', 'is_rotatable', 'is_removable', 'is_deletable', 'is_on_sale', 'is_active', 'is_admin_only',
    ];
    const details = () => ({ ...Object.fromEntries([
        ...detailFields.map(name => [name, field(name).value]),
        ...optionFields.map(name => [name, field(name).checked ? '1' : '0']),
    ]), translations: translations.values() });

    function renderStock() {
        const sold = current()?.sold_quantity ?? 0;
        const limit = Number(field('sales_limit').value);
        form.querySelector('[data-product-sold]').value = sold.toLocaleString('ko-KR');
        form.querySelector('[data-product-remaining]').value = !field('sales_limit').validity.valid ? '—'
            : limit === 0 ? '무제한' : Math.max(0, limit - sold).toLocaleString('ko-KR');
    }

    function renderRows() {
        rows.replaceChildren();
        if (!products.length) {
            const cell = rows.insertRow().insertCell();
            cell.colSpan = welcome ? 8 : 11;
            cell.textContent = welcome ? '등록된 웰컴 아이템이 없습니다. 상품을 등록해 주세요.' : '등록된 일반 상품이 없습니다.';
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
            if (!welcome) {
                cell(`${Number(item.heart_price).toLocaleString('ko-KR')} 하트`);
                cell(item.duration_days === null ? '영구' : `${item.duration_days}일`);
                cell(item.is_on_sale ? '판매' : '판매 안 함');
            }
            cell(welcome ? (item.is_active ? '사용' : '미사용')
                : `${item.is_active ? '사용' : '미사용'}${item.is_admin_only ? ' · 관리자 전용' : ''}`);
            if (!welcome) {
                cell(`${item.owning_members.toLocaleString('ko-KR')}명`);
                cell(`${item.using_members.toLocaleString('ko-KR')}명`);
            }
            if (welcome) {
                for (const [field, { column, label }] of Object.entries(welcomeOptions)) {
                    const toggle = document.createElement('input');
                    toggle.type = 'checkbox';
                    toggle.className = 'admin-feature-switch';
                    toggle.dataset.welcomeOption = field;
                    toggle.setAttribute('role', 'switch');
                    toggle.setAttribute('aria-label', `${item.name} ${label}`);
                    toggle.checked = item[column] === 1;
                    row.insertCell().append(toggle);
                }
            }
            const actions = row.insertCell();
            const edit = document.createElement('button');
            edit.type = 'button';
            edit.className = 'admin-action-button';
            edit.textContent = '수정';
            actions.append(edit);
            if (!welcome) {
                const copy = document.createElement('button');
                copy.type = 'button';
                copy.className = 'admin-action-button';
                copy.dataset.copyProduct = '';
                copy.textContent = '복사';
                actions.append(copy);
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'admin-danger-button';
                remove.dataset.deleteProduct = '';
                remove.textContent = '삭제';
                actions.append(remove);
            }
            if (welcome) {
                const test = document.createElement('button');
                test.type = 'button';
                test.className = 'admin-action-button';
                test.dataset.testGrant = '';
                test.textContent = '테스트 지급';
                actions.className = 'admin-welcome-actions';
                actions.append(test);
            }
        }
    }

    function syncOptions() {
        const timed = field('duration_mode').value === 'days';
        field('duration_days').disabled = !timed;
        field('duration_days').required = timed;
        const background = field('item_type').value === 'background';
        if (background) width.value = 900;
        width.disabled = background;
        form.querySelector('[data-background-note]').hidden = !background;
        for (const name of ['is_flippable', 'is_rotatable']) {
            field(name).disabled = background;
            if (background) field(name).checked = false;
        }
        renderHeight();
    }

    function renderImage() {
        const source = previewUrl ?? current()?.image;
        if (source) preview.src = source;
        else preview.removeAttribute('src');
        preview.hidden = !source;
        previewPlaceholder.hidden = !!source;
        renderHeight();
    }

    function renderHeight() {
        if (field('item_type').value === 'background') {
            height.value = '정원 전체';
        } else if (!previewUrl && current()?.image && Number(width.value) === current().width) {
            height.value = `${current().height} px`;
        } else if (previewUrl || current()?.image) {
            height.value = preview.complete && preview.naturalWidth && width.validity.valid && Number(width.value) > 0
                ? `약 ${Math.max(1, Math.round(Number(width.value) * preview.naturalHeight / preview.naturalWidth))} px`
                : '저장 시 계산';
        } else {
            height.value = '이미지 선택 후 계산';
        }
    }

    function clearPreview() {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
    }

    function open(item = null) {
        if (busy || dialog.open || pendingWelcomeActions) return;
        form.reset();
        translations.reset(item?.translations);
        selected = item?.idx ?? null;
        categoryPlaceholder.textContent = '카테고리 선택';
        form.querySelector('h2').textContent = item ? (welcome ? '웰컴 아이템 수정' : '일반 상품 수정') : (welcome ? '웰컴 아이템 등록' : '상품 등록');
        if (item) {
            for (const name of ['product_name', 'category_code', 'item_type', 'heart_price', 'sales_limit']) {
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
        if (welcome) {
            field('item_type').value = 'placeable';
            field('heart_price').value = '0';
            field('sales_limit').value = '0';
            field('duration_mode').value = 'permanent';
            field('is_on_sale').checked = false;
            field('is_admin_only').checked = false;
        }
        field('item_type').disabled = !!item;
        field('duration_mode').value = item?.duration_days == null ? 'permanent' : 'days';
        if (welcome) field('duration_mode').value = 'permanent';
        field('duration_days').value = item?.duration_days ?? 30;
        error.hidden = true;
        width.value = item?.width ?? 68;
        renderImage();
        renderStock();
        syncOptions();
        if (welcome) for (const name of ['item_type', 'heart_price', 'sales_limit', 'duration_mode', 'is_on_sale', 'is_admin_only']) field(name).disabled = true;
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
        if (result.products) {
            products = result.products;
            renderRows();
        }
        return result;
    }

    async function ensureProduct() {
        if (selected !== null) return;
        const result = await request('', 'POST', details());
        selected = result.idx;
        field('item_type').disabled = true;
        form.querySelector('h2').textContent = welcome ? '웰컴 아이템 수정' : '일반 상품 수정';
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
            if (welcome) for (const name of ['item_type', 'heart_price', 'sales_limit', 'duration_mode', 'is_on_sale', 'is_admin_only']) field(name).disabled = true;
        }
    }

    translations.bind(run);
    section.querySelector('[data-register-product]').addEventListener('click', () => open());
    function rowItem(control) {
        return products.find(item => String(item.idx) === control.closest('tr').dataset.product);
    }

    async function runWelcomeAction(control, action) {
        pendingWelcomeActions++;
        control.disabled = true;
        welcomeStatus.textContent = '';
        try {
            await action();
        } catch (exception) {
            welcomeStatus.textContent = exception instanceof TypeError
                ? '연결에 실패했습니다. 다시 시도해 주세요.' : exception.message;
        } finally {
            control.disabled = false;
            pendingWelcomeActions--;
        }
    }

    rows.addEventListener('change', event => {
        const toggle = event.target;
        const field = toggle.dataset.welcomeOption;
        if (!field) return;
        const item = rowItem(toggle);
        const { column, label } = welcomeOptions[field];
        runWelcomeAction(toggle, async () => {
            try {
                const result = await request(`/${item.idx}/grant`, 'PATCH', { [field]: toggle.checked });
                item[column] = result[field];
                welcomeStatus.textContent = `${label} 설정을 저장했습니다.`;
            } finally {
                toggle.checked = item[column] === 1;
            }
        });
    });
    rows.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        const item = rowItem(button);
        if ('testGrant' in button.dataset) {
            runWelcomeAction(button, async () => {
                await request(`/${item.idx}/test-grant`, 'POST');
                welcomeStatus.textContent = `${item.name} 1개를 내 인벤토리에 지급했습니다.`;
            });
        } else if ('deleteProduct' in button.dataset) {
            if (busy || dialog.open || !window.confirm(`${item.name} 상품을 삭제하시겠습니까?`)) return;
            busy = true;
            button.disabled = true;
            request(`/${item.idx}`, 'DELETE').catch(exception => {
                window.alert(exception.message);
            }).finally(() => {
                busy = false;
                button.disabled = false;
            });
        } else if ('copyProduct' in button.dataset) {
            if (busy || dialog.open || !window.confirm(`${item.name} 상품을 복사하시겠습니까?`)) return;
            busy = true;
            request(`/${item.idx}/copy`, 'POST').then(result => {
                busy = false;
                open(products.find(product => product.idx === result.idx));
            }).catch(exception => {
                busy = false;
                window.alert(exception.message);
            });
        } else {
            open(item);
        }
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        if (!form.reportValidity()) return;
        run(async () => {
            const upload = imageInput.files[0];
            await ensureProduct();
            const item = current();
            if (upload || (item?.image && Number(width.value) !== item.width)) {
                const data = new FormData();
                data.set('width', width.value);
                if (upload) data.set('image', upload);
                await request(`/${selected}/image`, 'POST', data);
                imageInput.value = '';
                clearPreview();
                renderImage();
            }
            await request(`/${selected}`, 'PATCH', details());
            dialog.close();
        });
    });
    imageInput.addEventListener('change', () => {
        clearPreview();
        const upload = imageInput.files[0];
        if (upload) previewUrl = URL.createObjectURL(upload);
        renderImage();
    });
    preview.addEventListener('load', renderHeight);
    width.addEventListener('input', renderHeight);
    field('sales_limit').addEventListener('input', renderStock);
    field('duration_mode').addEventListener('change', syncOptions);
    field('item_type').addEventListener('change', () => {
        if (field('item_type').value === 'placeable') width.value = width.defaultValue;
        syncOptions();
    });
    dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    dialog.addEventListener('close', clearPreview);
    form.querySelector('[data-close-admin-dialog]').addEventListener('click', () => dialog.close());
    renderRows();
}
