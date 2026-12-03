const fields = ['description', 'agency', 'position', 'genre', 'leader'];
const getField = (row, field) => row?.querySelector(`[name$="[${field}]"]`);

for (const controls of document.querySelectorAll('[data-profile-translation]')) {
    const form = controls.closest('form');
    const button = controls.querySelector('[data-profile-translate]');
    const sourceSelect = controls.querySelector('[data-translation-source]');
    const status = controls.querySelector('[data-profile-translation-status]');

    button.addEventListener('click', async () => {
        const source = sourceSelect.value;
        const locales = new Set([...sourceSelect.options].map(option => option.value));
        const rows = new Map();
        for (const row of form.querySelectorAll('[data-localization-row], [data-review-locale]')) {
            const locale = row.dataset.reviewLocale ?? row.querySelector('[data-language-code]')?.value;
            if (locales.has(locale)) rows.set(locale, row);
        }
        const sourceRow = rows.get(source);
        const sourceSubmitted = JSON.parse(sourceRow?.dataset.submitted ?? '{}');
        const useBase = controls.querySelector('[data-translation-base]').checked;
        const replace = controls.querySelector('[data-translation-replace]').checked;
        const retry = controls.querySelector('[data-translation-retry]').checked;
        const englishName = form.elements.namedItem('english_name')?.value.trim();
        const koreanName = getField(rows.get('ko'), 'localized_name')?.value.trim()
            || form.elements.namedItem('name')?.value.trim();
        const names = [...new Set([
            englishName, koreanName, form.elements.namedItem('name')?.value.trim(),
            getField(sourceRow, 'localized_name')?.value.trim(), sourceSubmitted.localized_name?.trim(),
        ].filter(Boolean))];
        const jobs = [];
        for (const [target, row] of rows) {
            if (target === source) continue;
            const submitted = JSON.parse(row.dataset.submitted ?? '{}');
            for (const field of fields) {
                const base = form.elements.namedItem(field === 'description' ? 'content' : field);
                const readSource = () => getField(sourceRow, field)?.value.trim() || sourceSubmitted[field]?.trim()
                    || (useBase ? base?.value.trim() : '');
                const text = readSource();
                const destination = getField(row, field);
                if (!text || !destination || destination.disabled || submitted[field]?.trim()
                    || (!replace && destination.value.trim())) continue;
                jobs.push({ target, row, field, text, destination, before: destination.value, readSource });
            }
        }
        if (!jobs.length) {
            status.textContent = '입력된 원문에서 번역할 항목이 없습니다.';
            return;
        }
        if (useBase && sourceRow) {
            for (const field of fields) {
                const input = getField(sourceRow, field);
                const base = form.elements.namedItem(field === 'description' ? 'content' : field)?.value.trim();
                if (input && !input.disabled && !input.value.trim() && !sourceSubmitted[field]?.trim()
                    && base && base.length <= input.maxLength) {
                    input.value = base;
                    sourceRow.open = true;
                }
            }
        }
        button.disabled = true;
        let completed = 0;
        let failed = 0;
        let skipped = 0;
        try {
            for (const job of jobs) {
                if (sourceSelect.value !== source) {
                    skipped += jobs.length - completed - failed - skipped;
                    break;
                }
                status.textContent = `자동 번역 중 (${completed + failed + skipped + 1}/${jobs.length})`;
                if (job.destination.value !== job.before || job.readSource() !== job.text) {
                    skipped++;
                    continue;
                }
                try {
                    const response = await fetch(controls.dataset.url, {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': form.elements.namedItem('_token').value,
                        },
                        body: JSON.stringify({
                            source, target: job.target, field: job.field, text: job.text, names,
                            official_name: job.target === 'ko' ? koreanName : englishName,
                            retry_failed: retry,
                        }),
                    });
                    const result = await response.json();
                    if (!response.ok || typeof result.text !== 'string' || result.text.length > job.destination.maxLength) {
                        failed++;
                        if ([401, 403, 419, 429].includes(response.status)) {
                            skipped += jobs.length - completed - failed - skipped;
                            break;
                        }
                        continue;
                    }
                    if (sourceSelect.value !== source || job.destination.value !== job.before || job.readSource() !== job.text) {
                        skipped++;
                        continue;
                    }
                    job.destination.value = result.text;
                    job.row.open = true;
                    completed++;
                } catch {
                    failed++;
                }
            }
        } finally {
            status.textContent = `완료 ${completed}개, 실패 ${failed}개, 건너뜀 ${skipped}개. 내용을 확인한 뒤 저장하세요.`;
            button.disabled = false;
        }
    });
}
