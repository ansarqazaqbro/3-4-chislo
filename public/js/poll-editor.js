document.addEventListener('DOMContentLoaded', () => {
    const container = document.getElementById('questions-container');
    if (!container) return;

    const isLocked = container.getAttribute('data-structure-locked') === '1';
    const addQuestionBtn = document.getElementById('add-question-btn');

    function syncQuestionCard(card) {
        const typeSelect = card.querySelector('.question-type-select');
        const type = typeSelect ? typeSelect.value : 'single';
        const optionsSection = card.querySelector('.options-section');
        const multipleSection = card.querySelector('.multiple-section');
        const scaleSection = card.querySelector('.scale-section');

        const needsOptions = type === 'single' || type === 'multiple';
        if (optionsSection) optionsSection.style.display = needsOptions ? 'block' : 'none';
        if (multipleSection) multipleSection.style.display = type === 'multiple' ? 'flex' : 'none';
        if (scaleSection) scaleSection.style.display = type === 'scale' ? 'block' : 'none';
    }

    function reindexAll() {
        const cards = container.querySelectorAll('.question-card');
        cards.forEach((card, qIdx) => {
            const numberSpan = card.querySelector('.question-number');
            if (numberSpan) numberSpan.textContent = String(qIdx + 1);

            card.querySelectorAll('[data-name-template]').forEach((el) => {
                const tpl = el.getAttribute('data-name-template');
                el.setAttribute('name', tpl.replace('__Q__', String(qIdx)));
            });

            const optionRows = card.querySelectorAll('.option-row');
            optionRows.forEach((row, oIdx) => {
                row.querySelectorAll('[data-opt-name-template]').forEach((el) => {
                    const tpl = el.getAttribute('data-opt-name-template');
                    el.setAttribute(
                        'name',
                        tpl.replace('__Q__', String(qIdx)).replace('__O__', String(oIdx))
                    );
                });
            });
        });
    }

    function createOptionRow(textValue = '') {
        const row = document.createElement('div');
        row.className = 'option-row';
        row.innerHTML = `
            <div class="option-input-wrap">
                <input type="text" class="form-control" maxlength="128" placeholder="Текст варианта ответа"
                    data-opt-name-template="questions[__Q__][options][__O__][text]">
            </div>
            <button type="button" class="btn btn-sm btn-secondary remove-option-btn">Удалить</button>
        `;
        row.querySelector('input').value = textValue;
        return row;
    }

    function createQuestionCard() {
        const card = document.createElement('div');
        card.className = 'question-card';
        card.innerHTML = `
            <div class="question-header">
                <strong>Вопрос №<span class="question-number"></span></strong>
                <button type="button" class="btn btn-sm btn-danger remove-question-btn">Удалить вопрос</button>
            </div>
            <div class="form-grid">
                <div class="form-group">
                    <label>Тип вопроса</label>
                    <select class="form-control question-type-select" data-name-template="questions[__Q__][type]">
                        <option value="single">Один вариант (single)</option>
                        <option value="multiple">Несколько вариантов (multiple)</option>
                        <option value="scale">Шкала 1..N (scale)</option>
                        <option value="text">Свободный текст (text)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Обязательность</label>
                    <select class="form-control" data-name-template="questions[__Q__][is_required]">
                        <option value="1" selected>Обязательный</option>
                        <option value="0">Необязательный</option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label>Текст вопроса</label>
                <input type="text" class="form-control" maxlength="500" placeholder="Введите текст вопроса"
                    data-name-template="questions[__Q__][text]">
            </div>
            <div class="multiple-section form-grid" style="display: none;">
                <div class="form-group">
                    <label>Минимум вариантов (min)</label>
                    <input type="number" class="form-control" min="1" max="6" value="1"
                        data-name-template="questions[__Q__][min_choices]">
                </div>
                <div class="form-group">
                    <label>Максимум вариантов (max)</label>
                    <input type="number" class="form-control" min="1" max="6" value="2"
                        data-name-template="questions[__Q__][max_choices]">
                </div>
            </div>
            <div class="scale-section form-group" style="display: none;">
                <label>Размер шкалы (N)</label>
                <select class="form-control" data-name-template="questions[__Q__][scale_max]">
                    <option value="5">1..5</option>
                    <option value="10">1..10</option>
                </select>
            </div>
            <div class="options-section">
                <label style="display:block;font-weight:600;margin-bottom:6px;">Варианты ответа (2–6)</label>
                <div class="options-list"></div>
                <button type="button" class="btn btn-sm btn-secondary add-option-btn">+ Добавить вариант</button>
            </div>
        `;

        const optionsList = card.querySelector('.options-list');
        optionsList.appendChild(createOptionRow());
        optionsList.appendChild(createOptionRow());

        syncQuestionCard(card);
        return card;
    }

    container.querySelectorAll('.question-card').forEach(syncQuestionCard);

    if (!isLocked && addQuestionBtn) {
        addQuestionBtn.addEventListener('click', () => {
            const card = createQuestionCard();
            container.appendChild(card);
            reindexAll();
        });
    }

    container.addEventListener('change', (event) => {
        if (event.target.classList.contains('question-type-select')) {
            const card = event.target.closest('.question-card');
            if (card) syncQuestionCard(card);
        }
    });

    container.addEventListener('click', (event) => {
        if (isLocked) return;

        if (event.target.classList.contains('remove-question-btn')) {
            const cards = container.querySelectorAll('.question-card');
            if (cards.length <= 1) {
                alert('Опрос должен содержать минимум 1 вопрос.');
                return;
            }
            event.target.closest('.question-card')?.remove();
            reindexAll();
            return;
        }

        if (event.target.classList.contains('add-option-btn')) {
            const card = event.target.closest('.question-card');
            const list = card?.querySelector('.options-list');
            if (!list) return;
            if (list.querySelectorAll('.option-row').length >= 6) {
                alert('Максимум 6 вариантов ответа в вопросе.');
                return;
            }
            list.appendChild(createOptionRow());
            reindexAll();
            return;
        }

        if (event.target.classList.contains('remove-option-btn')) {
            const card = event.target.closest('.question-card');
            const list = card?.querySelector('.options-list');
            if (!list) return;
            if (list.querySelectorAll('.option-row').length <= 2) {
                alert('Минимум 2 варианта ответа.');
                return;
            }
            event.target.closest('.option-row')?.remove();
            reindexAll();
        }
    });
});
