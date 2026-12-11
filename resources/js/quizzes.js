import { initSquareImageCrop } from './square-image-crop';
import { initIdolSearchDialog } from './idol-search-dialog';

const form = document.querySelector('[data-quiz-create] [data-quiz-form]');

if (form) {
    const root = form.closest('[data-quiz-create]');
    const idolIdx = root.querySelector('[data-quiz-idol-idx]');
    const idolCategory = root.querySelector('[data-quiz-idol-category]');
    const idolSelection = root.querySelector('[data-quiz-idol-selection]');
    const idolOpen = root.querySelector('[data-quiz-idol-open]');
    const idolChosen = root.querySelector('[data-quiz-idol-chosen]');
    const idolPlaceholder = root.querySelector('[data-quiz-idol-placeholder]');
    let panels = [...root.querySelectorAll('[data-question-panel]')];
    let tabs = [...root.querySelectorAll('[data-question-tab]')];
    panels.forEach((panel) => { panel.dataset.questionActive = panel.hidden ? 'false' : 'true'; });
    let nextQuestionId = panels.length;
    let activeIndex = 0;

    const idolDialog = initIdolSearchDialog(root.querySelector('#quiz-idol-dialog'), {
        onSelect: (idol) => {
            if (!['individual', 'group'].includes(idol.type) || !['male', 'female'].includes(idol.gender)) return false;
            idolIdx.value = idol.idx;
            idolCategory.value = `${idol.gender === 'male' ? 'boy' : 'girl'}${idol.type === 'group' ? '_group' : ''}`;
            idolChosen.querySelector('[data-quiz-idol-image]').src = idol.image_url;
            idolChosen.querySelector('[data-quiz-idol-name]').textContent = idol.name;
            idolChosen.querySelector('[data-quiz-idol-group]').textContent = idol.category;
            idolChosen.hidden = false;
            idolPlaceholder.hidden = true;
            idolOpen.textContent = idolSelection.dataset.changeLabel;
            return true;
        },
    });
    idolOpen.addEventListener('click', () => idolDialog.open());

    const coverSelection = root.querySelector('[data-cover-selection]');
    const coverImageInput = root.querySelector('[data-cover-image]');
    const coverFileName = root.querySelector('[data-cover-filename]');
    const removeCoverImage = root.querySelector('[data-remove-cover-image]');
    const coverCrop = initSquareImageCrop({
        imageInput: coverImageInput,
        selection: coverSelection,
        preview: coverSelection.querySelector('[data-cover-preview]'),
        dialog: root.querySelector('#quiz-cover-crop-dialog'),
        openButton: coverSelection.querySelector('[data-crop-open]'),
        allowedTypes: ['image/jpeg', 'image/png', 'image/webp'],
        invalidMessage: root.dataset.imageInvalidMessage,
        outputName: 'quiz-cover.png',
        existingImage: coverSelection.dataset.existingImage || '',
        onSelect: () => {
            coverFileName.textContent = coverImageInput.files[0]?.name ?? root.dataset.coverNoFile;
            removeCoverImage.value = '0';
        },
        onClear: () => {
            coverFileName.textContent = root.dataset.coverNoFile;
            removeCoverImage.value = '1';
        },
    });
    coverSelection.querySelector('[data-image-remove]').addEventListener('click', coverCrop.clear);
    let questionCrops = panels.map((panel, index) => {
        const selection = panel.querySelector('[data-question-image-selection]');
        const existingQuestionInput = panel.querySelector('[data-existing-question-idx]');
        const crop = initSquareImageCrop({
            imageInput: panel.querySelector('[data-question-image]'),
            selection,
            preview: selection.querySelector('[data-question-image-preview]'),
            dialog: root.querySelector(`#quiz-question-crop-dialog-${index}`),
            openButton: selection.querySelector('[data-crop-open]'),
            allowedTypes: ['image/jpeg', 'image/png', 'image/webp'],
            invalidMessage: root.dataset.imageInvalidMessage,
            outputName: `quiz-question-${index + 1}.png`,
            existingImage: selection.dataset.existingImage || '',
            onSelect: () => { existingQuestionInput.value = ''; },
            onClear: () => { existingQuestionInput.value = ''; },
        });
        selection.querySelector('[data-image-remove]').addEventListener('click', crop.clear);
        return crop;
    });

    const setPanelEnabled = (panel, enabled) => {
        panel.querySelectorAll('input, textarea, select').forEach((control) => {
            if (control.matches('[data-question-prompt], [data-question-type]')) {
                control.disabled = !enabled;
                return;
            }

            const typeFields = control.closest('[data-type-fields]');
            const typeEnabled = !typeFields || typeFields.dataset.typeFields.split(' ').includes(panel.querySelector('[data-question-type]').value);
            const imageField = control.closest('[data-image-field]');
            const imageEnabled = !imageField || panel.querySelector('[data-question-type]').value === 'image';
            control.disabled = !enabled || !typeEnabled || !imageEnabled;
        });
    };

    const updateCorrectChoice = (panel) => {
        panel.querySelectorAll('[data-correct-choice]').forEach((input) => {
            const row = input.closest('.quiz-choice-row');
            const selected = input.checked;
            row?.classList.toggle('is-correct', selected);
            const marker = row?.querySelector('.quiz-correct-marker');
            if (marker) marker.hidden = !selected;
        });
    };

    const updatePanel = (index) => {
        const panel = panels[index];
        if (!panel) return;
        const type = panel.querySelector('[data-question-type]').value;
        panel.querySelectorAll('[data-select-type]').forEach((button) => {
            const selected = button.dataset.selectType === type;
            button.classList.toggle('is-active', selected);
            button.setAttribute('aria-pressed', selected ? 'true' : 'false');
        });
        panel.querySelectorAll('[data-type-fields]').forEach((fields) => {
            fields.hidden = !fields.dataset.typeFields.split(' ').includes(type);
        });
        const imageField = panel.querySelector('[data-image-field]');
        if (imageField) imageField.hidden = type !== 'image';
        setPanelEnabled(panel, index < visibleCount());
    };

    const visibleCount = () => panels.filter((panel) => panel.dataset.questionActive === 'true').length;

    const showPanel = (index) => {
        const activePanel = panels[index];
        if (!activePanel) return;

        activeIndex = index;
        panels.forEach((panel, panelIndex) => {
            const visible = panelIndex < visibleCount() && panelIndex === index;
            panel.hidden = !visible;
            setPanelEnabled(panel, panelIndex < visibleCount());
        });
        tabs.forEach((tab, tabIndex) => {
            tab.hidden = tabIndex >= visibleCount();
            tab.setAttribute('aria-selected', tabIndex === index ? 'true' : 'false');
            tab.classList.toggle('is-active', tabIndex === index);
        });
        const addButton = root.querySelector('[data-add-question]');
        if (addButton) addButton.disabled = visibleCount() >= 3;
        root.querySelectorAll('[data-delete-question]').forEach((button) => {
            button.disabled = visibleCount() <= 1;
        });
        const countBadge = root.querySelector('[data-question-count]');
        if (countBadge) countBadge.textContent = root.dataset.questionCountLabel.replace(':current', String(visibleCount()));
        updatePanel(index);
        updateCorrectChoice(activePanel);
    };

    const reindex = () => {
        panels.forEach((panel, index) => {
            panel.dataset.questionPanel = index;
            panel.querySelectorAll('[name]').forEach((field) => {
                field.name = field.name.replace(/questions\[\d+\]/, `questions[${index}]`);
            });
            const tab = tabs[index];
            tab.dataset.questionTab = index;
            tab.textContent = root.dataset.questionLabel.replace(':number', String(index + 1));
            tab.setAttribute('aria-controls', panel.id);
            panel.setAttribute('aria-labelledby', tab.id);
        });
    };

    tabs.forEach((tab) => tab.addEventListener('click', () => showPanel(Number(tab.dataset.questionTab))));
    panels.forEach((panel) => {
        panel.querySelectorAll('[data-select-type]').forEach((button) => button.addEventListener('click', () => {
            panel.querySelector('[data-question-type]').value = button.dataset.selectType;
            updatePanel(Number(panel.dataset.questionPanel));
        }));
        panel.addEventListener('change', (event) => {
            if (event.target.matches('[data-correct-choice]')) updateCorrectChoice(panel);
        });
    });

    root.querySelector('[data-add-question]')?.addEventListener('click', () => {
        const nextIndex = visibleCount();
        if (nextIndex >= 3) return;
        const panel = panels[nextIndex];
        questionCrops[nextIndex].clear();
        const tab = tabs[nextIndex];
        const questionId = nextQuestionId++;
        panel.id = `quiz-question-panel-${questionId}`;
        tab.id = `quiz-question-tab-${questionId}`;
        panel.dataset.questionActive = 'true';
        panel.hidden = false;
        panel.querySelectorAll('input, textarea, select').forEach((field) => {
            if (field.matches('[type="file"]')) field.value = '';
            else if (field.matches('[type="radio"]')) field.checked = false;
            else field.value = '';
        });
        panel.querySelectorAll('[data-question-type]').forEach((field) => { field.value = 'choice'; });
        reindex();
        showPanel(nextIndex);
    });

    root.querySelectorAll('[data-delete-question]').forEach((button) => button.addEventListener('click', () => {
        const count = visibleCount();
        if (count <= 1) return;
        const removedPanel = panels.splice(activeIndex, 1)[0];
        const removedTab = tabs.splice(activeIndex, 1)[0];
        const removedCrop = questionCrops.splice(activeIndex, 1)[0];
        removedCrop.clear();
        panels.push(removedPanel);
        tabs.push(removedTab);
        questionCrops.push(removedCrop);
        root.querySelector('[data-question-panels]').append(removedPanel);
        root.querySelector('[data-question-tabs]').append(removedTab);
        removedPanel.dataset.questionActive = 'false';
        removedPanel.hidden = true;
        removedPanel.querySelectorAll('input, textarea, select').forEach((field) => {
            field.disabled = true;
            if (field.matches('[type="file"]')) field.value = '';
            else if (field.matches('[type="radio"]')) field.checked = false;
            else field.value = '';
        });
        removedPanel.querySelector('[data-question-type]').value = '';
        reindex();
        showPanel(Math.min(activeIndex, count - 2));
    }));

    const isValid = (showAlert) => {
        const activePanels = panels.slice(0, visibleCount());
        let firstInvalid = idolIdx.value && ['boy', 'boy_group', 'girl', 'girl_group'].includes(idolCategory.value) ? null : idolOpen;
        activePanels.forEach((panel) => {
            const type = panel.querySelector('[data-question-type]').value;
            const prompt = panel.querySelector('[data-question-prompt]');
            if (!type || !prompt.value.trim()) firstInvalid ??= !type ? panel.querySelector('[data-select-type]') : prompt;
            if (type === 'image') {
                const image = panel.querySelector('[data-question-image]');
                const existingImageIdx = panel.querySelector('[data-existing-question-idx]')?.value;
                if (!image.files.length && !existingImageIdx) firstInvalid ??= image;
            }
            if (type === 'image' || type === 'choice') {
                const choices = [...panel.querySelectorAll('[data-question-choice]')];
                if (choices.length !== 4 || choices.some((choice) => !choice.value.trim())) firstInvalid ??= choices.find((choice) => !choice.value.trim()) || choices[0];
                if (!panel.querySelector('[data-correct-choice]:checked')) firstInvalid ??= panel.querySelector('[data-correct-choice]');
            }
            if (type === 'ox' && !panel.querySelector('[name$="[correct_answer]"]:checked')) firstInvalid ??= panel.querySelector('[name$="[correct_answer]"]');
        });
        if (firstInvalid && showAlert) {
            window.alert(root.dataset.validationMessage);
            const invalidPanel = firstInvalid.closest('[data-question-panel]');
            if (invalidPanel) showPanel(Number(invalidPanel.dataset.questionPanel));
            firstInvalid.focus?.();
        }
        return !firstInvalid;
    };

    form.addEventListener('submit', (event) => {
        if (!isValid(true)) event.preventDefault();
    });

    showPanel(0);
}

document.querySelector('[data-quiz-list-sort]')?.addEventListener('change', (event) => {
    event.currentTarget.form?.requestSubmit();
});

const quizListFilters = document.querySelector('[data-quiz-list-filters]');

if (quizListFilters) {
    const validCategories = ['boy', 'boy_group', 'girl', 'girl_group'];
    const categoryButtons = [...quizListFilters.querySelectorAll('[data-idol-category]')];
    const categoryInputs = [...document.querySelectorAll('[data-idol-category-state]')];
    const resultHeading = document.querySelector('[data-quiz-category-heading]');
    let category = validCategories.includes(quizListFilters.dataset.selectedCategory)
        ? quizListFilters.dataset.selectedCategory
        : '';

    const syncFilterState = () => {
        categoryInputs.forEach((input) => { input.value = category; });

        const url = new URL(window.location.href);
        if (category) url.searchParams.set('idol_category', category);
        else url.searchParams.delete('idol_category');
        url.searchParams.delete('idol_idx');
        window.history.replaceState({}, '', url);

        document.querySelectorAll('.quiz-list-pagination a').forEach((link) => {
            const linkUrl = new URL(link.href, window.location.href);
            if (category) linkUrl.searchParams.set('idol_category', category);
            else linkUrl.searchParams.delete('idol_category');
            linkUrl.searchParams.delete('idol_idx');
            link.href = linkUrl.toString();
        });

        if (resultHeading) {
            if (!category) {
                resultHeading.textContent = resultHeading.dataset.allHeading;
            } else {
                const selectedButton = categoryButtons.find((button) => button.dataset.idolCategory === category);
                resultHeading.textContent = resultHeading.dataset.categoryTemplate
                    .replace(':category', selectedButton?.dataset.categoryLabel || '')
                    .replace(':count', resultHeading.dataset.resultCount || '0');
            }
        }
    };

    const setActiveCategory = () => {
        categoryButtons.forEach((button) => {
            const active = button.dataset.idolCategory === category;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
    };

    categoryButtons.forEach((button) => button.addEventListener('click', () => {
        const nextCategory = button.dataset.idolCategory;
        if (nextCategory === category) return;
        category = validCategories.includes(nextCategory) ? nextCategory : '';
        setActiveCategory();
        const url = new URL(window.location.href);
        if (category) url.searchParams.set('idol_category', category);
        else url.searchParams.delete('idol_category');
        url.searchParams.delete('page');
        window.location.assign(url.toString());
    }));

    setActiveCategory();
    syncFilterState();
}

const quizDetail = document.querySelector('[data-quiz-detail]');

if (quizDetail) {
    const questionCards = [...quizDetail.querySelectorAll('[data-quiz-question]')];
    const questionForms = [...quizDetail.querySelectorAll('[data-quiz-answer-form]')];
    const translationButtons = [...quizDetail.querySelectorAll('[data-quiz-translate]')];
    const originals = questionCards.map((card) => ({
        prompt: card.querySelector('[data-quiz-prompt]').textContent,
        choices: [...card.querySelectorAll('[data-quiz-choice]')].map((choice) => ({
            order: Number(choice.dataset.quizChoice), text: choice.textContent,
        })),
    }));
    let translatedQuestions = null;
    let showingTranslation = false;
    let translationPending = false;
    const displayTranslation = (questions) => {
        questionCards.forEach((card, index) => {
            const content = questions[index];
            card.querySelector('[data-quiz-prompt]').textContent = content.prompt;
            card.querySelectorAll('[data-quiz-choice]').forEach((choice) => {
                choice.textContent = content.choices.find((item) => item.order === Number(choice.dataset.quizChoice)).text;
            });
        });
        showingTranslation = questions !== originals;
        translationButtons.forEach((button) => {
            button.querySelector('[data-quiz-translate-label]').textContent = window.idolRankingT(showingTranslation ? 'show_original' : 'translate');
            button.setAttribute('aria-label', window.idolRankingT(showingTranslation ? 'show_original' : 'translate'));
            button.setAttribute('aria-pressed', String(showingTranslation));
        });
    };
    quizDetail.addEventListener('click', async (event) => {
        const button = event.target instanceof Element ? event.target.closest('[data-quiz-translate]') : null;
        if (!button || translationPending) return;
        if (showingTranslation) { displayTranslation(originals); return; }
        if (translatedQuestions) { displayTranslation(translatedQuestions); return; }
        translationPending = true;
        translationButtons.forEach((item) => { item.disabled = true; });
        const status = button.closest('[data-quiz-question]').querySelector('[data-quiz-translation-status]');
        status.hidden = false;
        status.textContent = window.idolRankingT('translation_loading');
        try {
            const response = await fetch(button.dataset.endpoint, {
                method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                    'X-CSRF-TOKEN': button.dataset.csrf },
                body: JSON.stringify({ quiz_version: Number(button.dataset.version) }),
            });
            const result = await response.json();
            if (!response.ok || !result.success || !Array.isArray(result.questions)
                || result.questions.length !== questionCards.length
                || result.questions.some((question, index) => question.order !== Number(questionCards[index].dataset.quizQuestion)
                    || !Array.isArray(question.choices)
                    || question.choices.length !== originals[index].choices.length
                    || originals[index].choices.some((choice) => !question.choices.some((item) => item.order === choice.order && typeof item.text === 'string')))) {
                throw new Error('Invalid quiz translation');
            }
            translatedQuestions = result.questions;
            displayTranslation(translatedQuestions);
            status.hidden = true;
        } catch {
            status.textContent = window.idolRankingT('translation_error');
        } finally {
            translationPending = false;
            translationButtons.forEach((item) => { item.disabled = false; });
        }
    });
    let currentQuestionPosition = 1;
    let hasStarted = false;
    let isSubmitting = false;

    const beforeUnloadHandler = (event) => {
        if (!hasStarted || isSubmitting) return;
        event.preventDefault();
        event.returnValue = '';
    };

    const showQuestion = (order) => {
        currentQuestionPosition = order;
        questionCards.forEach((card) => {
            card.hidden = Number(card.dataset.quizQuestion) !== currentQuestionPosition;
        });
    };

    const selectedAnswer = (form) => form.querySelector('input[name="selected_choice_order"]:checked')?.value;
    const requireAnswer = (form) => {
        if (selectedAnswer(form) !== undefined) return true;
        quizDetail.querySelector('#quiz-answer-required-alert').showModal();
        return false;
    };

    quizDetail.addEventListener('change', (event) => {
        const input = event.target;
        if (!(input instanceof HTMLInputElement) || input.name !== 'selected_choice_order' || !input.checked) return;

        const form = input.closest('[data-quiz-answer-form]');
        if (!form) return;
        if (!hasStarted) {
            hasStarted = true;
            window.addEventListener('beforeunload', beforeUnloadHandler);
        }
    });

    quizDetail.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const previousButton = target?.closest('[data-quiz-previous]');
        const nextButton = target?.closest('[data-quiz-next]');

        if (previousButton) showQuestion(Number(previousButton.dataset.quizPrevious) - 1);
        if (nextButton && requireAnswer(nextButton.closest('[data-quiz-answer-form]'))) {
            showQuestion(Number(nextButton.dataset.quizNext) + 1);
        }
    });

    questionForms.forEach((form) => { form.noValidate = true; });
    questionForms.forEach((form) => form.addEventListener('submit', (event) => {
        if (!requireAnswer(form)) {
            event.preventDefault();
            return;
        }
        if (quizDetail.dataset.quizGuest === 'true') {
            event.preventDefault();
            quizDetail.querySelector('#quiz-login-alert').showModal();
            return;
        }
        if (quizDetail.dataset.quizAlreadyCompleted === 'true') {
            event.preventDefault();
            quizDetail.querySelector('#quiz-already-alert').showModal();
            return;
        }
        const selections = questionForms.map((questionForm) => ({
            order: Number(questionForm.dataset.questionOrder),
            selected: selectedAnswer(questionForm),
            form: questionForm,
        }));
        const unanswered = selections.find((answer) => !answer.selected);

        if (unanswered) {
            event.preventDefault();
            quizDetail.querySelector('#quiz-answer-required-alert').showModal();
            return;
        }

        form.querySelectorAll('[data-quiz-answers-field]').forEach((input) => input.remove());
        selections.forEach(({ order, selected }) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = `answers[${order}]`;
            input.value = selected;
            input.dataset.quizAnswersField = '';
            form.append(input);
        });
        isSubmitting = true;
        window.removeEventListener('beforeunload', beforeUnloadHandler);
    }));
}

const quizLikeButton = document.querySelector('[data-quiz-like]');
if (quizLikeButton) {
    const likeCount = quizLikeButton.querySelector('[data-quiz-like-count]');
    const countFormatter = new Intl.NumberFormat(document.documentElement.lang || undefined);
    let isLiked = quizLikeButton.dataset.liked === 'true';
    let isSavingLike = false;

    quizLikeButton.addEventListener('click', async () => {
        if (quizLikeButton.dataset.signedIn !== 'true') {
            document.dispatchEvent(new CustomEvent('idolranking:sign-in'));
            return;
        }
        if (isSavingLike) return;

        isSavingLike = true;
        quizLikeButton.disabled = true;
        try {
            const payload = { liked: !isLiked };
            if (quizLikeButton.dataset.requestKey) {
                payload.request_key = quizLikeButton.dataset.requestKey;
                payload.quiz_version = Number(quizLikeButton.dataset.quizVersion);
            }
            const response = await fetch(quizLikeButton.dataset.endpoint, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': quizLikeButton.dataset.csrf,
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(payload),
            });
            const result = await response.json();
            if (!response.ok || !result.success) return;

            isLiked = Boolean(result.data.liked);
            quizLikeButton.dataset.liked = String(isLiked);
            quizLikeButton.setAttribute('aria-pressed', String(isLiked));
            quizLikeButton.classList.toggle('is-liked', isLiked);
            likeCount.textContent = countFormatter.format(result.data.count);
        } catch (error) {
            console.error('Quiz Like request failed.', error);
        } finally {
            isSavingLike = false;
            quizLikeButton.disabled = false;
        }
    });
}
