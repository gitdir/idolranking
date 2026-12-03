export function productTranslations(form) {
    const section = form.querySelector('[data-product-translations]');
    const disclosure = section.querySelector('details');
    const heading = disclosure.querySelector('summary');
    const button = section.querySelector('[data-translate-product]');
    const status = section.querySelector('[data-translation-status]');
    const source = form.elements.product_name;
    const fields = [...section.querySelectorAll('[data-translation-locale]')];
    let original = {};
    const updateHeading = () => {
        heading.classList.toggle('admin-product-translation-complete',
            fields.length === 8 && fields.every(field => field.value.trim() !== ''));
    };
    for (const field of fields) field.addEventListener('input', updateHeading);

    return {
        reset(translations = {}) {
            original = translations;
            for (const field of fields) {
                field.value = translations[field.dataset.translationLocale] ?? '';
            }
            status.hidden = true;
            disclosure.open = false;
            updateHeading();
        },
        values() {
            return Object.fromEntries(fields.map(field => [field.dataset.translationLocale, field.value.trim()])
                .filter(([locale, value]) => value !== (original[locale] ?? '')));
        },
        bind(run) {
            button.addEventListener('click', () => {
                if (!source.reportValidity()) return;
                run(async () => {
                    status.hidden = true;
                    const response = await fetch(section.dataset.url, {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.elements._token.value },
                        body: JSON.stringify({ product_name: source.value }),
                    });
                    const result = response.headers.get('content-type')?.includes('application/json') ? await response.json() : null;
                    if (!response.ok || !result?.translations) {
                        throw new Error(Object.values(result?.errors ?? {}).flat()[0] ?? result?.message ?? '자동 번역에 실패했습니다.');
                    }
                    for (const field of fields) {
                        const name = result.translations[field.dataset.translationLocale];
                        if (typeof name === 'string') field.value = name;
                    }
                    updateHeading();
                    disclosure.open = true;
                    status.textContent = result.missing.length
                        ? '일부 언어를 번역하지 못했습니다. 확인 후 직접 입력할 수 있습니다.'
                        : '번역을 검토한 뒤 저장해 주세요.';
                    status.hidden = false;
                });
            });
        },
    };
}
