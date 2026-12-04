import { initSquareImageCrop } from './square-image-crop';
import { initIdolSearchDialog } from './idol-search-dialog';

document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-registration-toggle]');
    if (!toggle) return;

    const registrationHelp = toggle.closest('[data-idol-registration-help]');
    const panel = registrationHelp?.querySelector('[data-registration-panel]');
    if (!panel) return;

    panel.hidden = !panel.hidden;
    toggle.setAttribute('aria-expanded', String(!panel.hidden));
});

const form = document.querySelector('[data-fan-post-create]');

if (form) {
    const target = form.querySelector('[data-post-idol-selection]');
    if (target) {
        const idolIdx = form.querySelector('[data-post-idol-idx]');
        const category = form.querySelector('[data-post-idol-category]');
        const other = form.querySelector('[data-post-idol-other-toggle]');
        const open = target.querySelector('[data-post-idol-open]');
        const chosen = target.querySelector('[data-post-idol-chosen]');
        const placeholder = target.querySelector('[data-post-idol-placeholder]');
        const otherLabel = target.querySelector('[data-post-idol-other]');
        const render = () => {
            chosen.hidden = !idolIdx.value || other.checked;
            otherLabel.hidden = !other.checked;
            placeholder.hidden = Boolean(idolIdx.value || other.checked);
            open.hidden = other.checked;
            open.textContent = idolIdx.value ? target.dataset.changeLabel : target.dataset.chooseLabel;
        };
        const dialog = initIdolSearchDialog(document.querySelector('#fan-post-idol-dialog'), {
            onSelect: (idol) => {
                idolIdx.value = idol.idx;
                category.value = '';
                other.checked = false;
                chosen.querySelector('img').src = idol.image_url;
                chosen.querySelector('[data-post-idol-name]').textContent = idol.name;
                chosen.querySelector('[data-post-idol-group]').textContent = idol.category;
                render();
                return true;
            },
        });
        open.addEventListener('click', () => dialog.open());
        other.addEventListener('change', () => {
            category.value = other.checked ? 'other' : '';
            if (other.checked) idolIdx.value = '';
            render();
        });
        render();
    }

    if (!form.classList.contains('fan-post-edit-form')) {
        const validationMessage = form.dataset.validationAlertMessage;
        const fieldLabel = (control) => {
            if (control.name === 'idol_category') {
                return form.querySelector('.idol-request-type-row > .fan-post-create-label')?.textContent.replace(/\s*\*\s*$/, '').trim() || control.name;
            }
            const explicitLabel = control.labels?.[0]?.textContent.replace(/\s*\*\s*$/, '').trim();
            if (explicitLabel) return explicitLabel;
            const field = control.closest('.fan-post-create-field');
            const label = field?.querySelector(':scope > label, :scope > .fan-post-create-label');
            return label?.textContent.replace(/\s*\*\s*$/, '').trim() || control.name;
        };
        const focusInvalidField = (control) => {
            control.focus({ preventScroll: true });
            control.scrollIntoView({ behavior: 'smooth', block: 'center' });
        };

        form.addEventListener('submit', (event) => {
            const invalidFields = [...form.querySelectorAll('[required]:not(:disabled)')]
                .filter((control) => !control.closest('[hidden]') && !control.validity.valid);
            const mediaTypeInput = form.querySelector('[data-media-type]');
            const imageInput = form.querySelector('[data-image-input]');
            const youtubeInput = form.querySelector('#fan-post-youtube');
            const contentInput = form.querySelector('#fan-post-content');
            if (form.querySelector('[data-media-tab="youtube"][aria-selected="true"]')) {
                mediaTypeInput.value = youtubeInput?.value.trim() ? 'youtube' : 'text';
            }
            const mediaType = mediaTypeInput?.value;
            if (target && !form.querySelector('[data-post-idol-idx]').value && !form.querySelector('[data-post-idol-other-toggle]').checked) {
                invalidFields.unshift(form.querySelector('[data-post-idol-open]'));
            }
            if (mediaTypeInput && !['text', 'image', 'youtube'].includes(mediaType)) invalidFields.push(mediaTypeInput);
            if (mediaType === 'image' && imageInput && !imageInput.files.length) invalidFields.push(imageInput);
            if (mediaType === 'text' && !contentInput?.value.trim()) invalidFields.push(contentInput);

            const uniqueInvalidFields = [...new Set(invalidFields)];
            if (!uniqueInvalidFields.length) return;

            event.preventDefault();
            const labels = [...new Set(uniqueInvalidFields.map(fieldLabel))];
            window.alert(`${validationMessage}\n\n- ${labels.join('\n- ')}`);
            focusInvalidField(uniqueInvalidFields[0]);
        });
    }

    const mediaType = form.querySelector('[data-media-type]');
    const tabs = [...form.querySelectorAll('[data-media-tab]')];
    if (tabs.length) {
        const panels = [...form.querySelectorAll('[data-media-panel]')];
        const imageInput = form.querySelector('[data-image-input]');
        const youtubeInput = form.querySelector('#fan-post-youtube');
        const selection = form.querySelector('[data-image-selection]');
        const preview = form.querySelector('[data-image-preview]');
        const existingImage = form.dataset.existingImage;
        let crop;

        const clearImage = () => {
            crop.clear();
            if (mediaType.value !== 'youtube') mediaType.value = 'text';
        };
        const setMedia = (type, force = false) => {
            const currentTab = mediaType.value === 'youtube' ? 'youtube' : 'image';
            if (!force && type !== currentTab && ((type === 'youtube' && (imageInput.files.length || existingImage)) || (type === 'image' && youtubeInput.value.trim()))) {
                if (!window.confirm(window.idolRankingT('switch_media_confirm'))) return;
            }
            mediaType.value = type === 'youtube' ? 'youtube' : (imageInput.files.length || (!selection.hidden && preview.src) ? 'image' : 'text');
            tabs.forEach((tab) => {
                const active = tab.dataset.mediaTab === type;
                tab.setAttribute('aria-selected', String(active));
                tab.tabIndex = active ? 0 : -1;
            });
            panels.forEach((panel) => { panel.hidden = panel.dataset.mediaPanel !== type; });
            if (type === 'image') youtubeInput.value = '';
            else clearImage();
        };
        tabs.forEach((tab) => tab.addEventListener('click', () => setMedia(tab.dataset.mediaTab)));

        crop = initSquareImageCrop({
            imageInput,
            selection,
            preview,
            dialog: document.querySelector('[data-crop-dialog]'),
            openButton: form.querySelector('[data-crop-open]'),
            existingImage,
            outputName: 'fan-post-image.png',
            onSelect: () => { mediaType.value = 'image'; },
            onClear: () => { if (mediaType.value !== 'youtube') mediaType.value = 'text'; },
        });
        form.querySelector('[data-image-remove]').addEventListener('click', clearImage);
        setMedia(mediaType.value === 'youtube' ? 'youtube' : 'image', true);
    }

    const updateCounter = (field) => {
        form.querySelector(`output[for="${field.id}"]`).textContent = `${field.value.length}/${field.maxLength}`;
    };
    ['fan-post-content'].forEach((id) => {
        const field = document.getElementById(id);
        field.addEventListener('input', () => updateCounter(field));
    });

    const tagsValue = form.querySelector('[data-tags-value]');
    const tagEntry = document.getElementById('fan-post-tag-entry');
    const chips = form.querySelector('[data-tag-chips]');
    let tags = tagsValue?.value.split(',').map((tag) => tag.trim()).filter(Boolean) ?? [];
    const renderTags = () => {
        if (!tagsValue || !chips) return;
        chips.replaceChildren(...tags.map((tag) => {
            const chip = document.createElement('span'); chip.className = 'fan-post-tag'; chip.append(`#${tag}`);
            const remove = document.createElement('button'); remove.type = 'button'; remove.setAttribute('aria-label', window.idolRankingT('remove_tag', { tag })); remove.textContent = '×';
            remove.addEventListener('click', () => { tags = tags.filter((value) => value !== tag); renderTags(); });
            chip.append(remove); return chip;
        }));
        tagsValue.value = tags.join(',');
    };
    tagEntry?.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' && event.key !== ',') return;
        event.preventDefault();
        const tag = tagEntry.value.trim().replace(/^#/, '');
        if (tag && /^[\p{L}\p{N}_-]+$/u.test(tag) && tag.length <= 30 && tags.length < 20 && !tags.some((value) => value.toLowerCase() === tag.toLowerCase())) tags.push(tag);
        tagEntry.value = ''; renderTags();
    });
    if (tagsValue && chips) renderTags();
}
