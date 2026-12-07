@php
    $isEdit = isset($poll) && $poll !== null;
    $structureLocked = $isEdit && ! $poll->isDraft();
    $categoryLocked = $isEdit && ! $poll->isDraft() && ($poll->responses_count ?? 0) > 0;

    $defaultQuestions = [
        [
            'type' => 'single',
            'text' => '',
            'is_required' => 1,
            'min_choices' => 1,
            'max_choices' => 2,
            'scale_max' => 5,
            'options' => [
                ['text' => ''],
                ['text' => ''],
            ],
        ],
    ];

    if ($isEdit) {
        $modelQuestions = $poll->questions->map(fn ($q) => [
            'id' => $q->id,
            'type' => $q->type,
            'text' => $q->text,
            'is_required' => $q->is_required ? 1 : 0,
            'min_choices' => $q->min_choices ?? 1,
            'max_choices' => $q->max_choices ?? 2,
            'scale_max' => $q->scale_max ?? 5,
            'options' => $q->options->map(fn ($o) => [
                'id' => $o->id,
                'text' => $o->text,
            ])->all(),
        ])->all();
        $questions = old('questions', $modelQuestions ?: $defaultQuestions);
    } else {
        $questions = old('questions', $defaultQuestions);
    }
@endphp

@if ($structureLocked)
    <div class="alert alert-info">
        @if ($categoryLocked)
            Опрос уже получил ответы: разрешено редактировать только заголовок, описание, период проведения, тексты вопросов и вариантов ответа.
        @else
            Опрос {{ $poll->status_label }}: структура вопросов и вариантов зафиксирована. Можно менять основные поля, категорию, период и тексты вопросов/вариантов.
        @endif
    </div>
@endif

<div class="card">
    <h2 class="card-title">Основные параметры</h2>

    <div class="form-group">
        <label for="title">Заголовок (3–255 символов)</label>
        <input id="title" type="text" name="title" maxlength="255"
               value="{{ old('title', $isEdit ? $poll->title : '') }}"
               class="form-control @error('title') is-invalid @enderror" required>
        @error('title')
            <div class="field-error">{{ $message }}</div>
        @enderror
    </div>

    <div class="form-group">
        <label for="description">Описание (до 2000 символов)</label>
        <textarea id="description" name="description" rows="3" maxlength="2000"
                  class="form-control @error('description') is-invalid @enderror">{{ old('description', $isEdit ? $poll->description : '') }}</textarea>
        @error('description')
            <div class="field-error">{{ $message }}</div>
        @enderror
    </div>

    <div class="form-grid">
        <div class="form-group">
            <label for="category_id">Категория</label>
            @if ($categoryLocked)
                <input type="hidden" name="category_id" value="{{ $poll->category_id }}">
            @endif
            <select id="category_id" name="category_id"
                    class="form-control @error('category_id') is-invalid @enderror"
                    @disabled($categoryLocked) required>
                <option value="">— Выберите категорию —</option>
                @foreach ($categories as $cat)
                    <option value="{{ $cat->id }}"
                        @selected((int) old('category_id', $isEdit ? $poll->category_id : 0) === (int) $cat->id)>
                        {{ $cat->title }}
                    </option>
                @endforeach
            </select>
            @error('category_id')
                <div class="field-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label for="starts_at">Дата начала ({{ config('polls.display_timezone') }})</label>
            <input id="starts_at" type="datetime-local" name="starts_at"
                   value="{{ old('starts_at', $isEdit ? \App\Support\TimezoneHelper::formatForInput($poll->starts_at) : '') }}"
                   class="form-control @error('starts_at') is-invalid @enderror">
            @error('starts_at')
                <div class="field-error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label for="ends_at">Дата окончания ({{ config('polls.display_timezone') }})</label>
            <input id="ends_at" type="datetime-local" name="ends_at"
                   value="{{ old('ends_at', $isEdit ? \App\Support\TimezoneHelper::formatForInput($poll->ends_at) : '') }}"
                   class="form-control @error('ends_at') is-invalid @enderror">
            @error('ends_at')
                <div class="field-error">{{ $message }}</div>
            @enderror
        </div>
    </div>
</div>

<div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
        <h2 class="card-title" style="margin:0;">Вопросы опроса</h2>
        @if (! $structureLocked)
            <button type="button" id="add-question-btn" class="btn btn-sm btn-secondary">+ Добавить вопрос</button>
        @endif
    </div>

    @error('questions')
        <div class="alert alert-error">{{ $message }}</div>
    @enderror

    <div id="questions-container" data-structure-locked="{{ $structureLocked ? '1' : '0' }}">
        @foreach (array_values($questions) as $qIndex => $q)
            @php
                $qType = $q['type'] ?? 'single';
                $qReq = (string) ($q['is_required'] ?? '1');
                $qOptions = array_values($q['options'] ?? [['text' => ''], ['text' => '']]);
                if (count($qOptions) < 2) {
                    $qOptions = [['text' => ''], ['text' => '']];
                }
            @endphp
            <div class="question-card">
                @if (! empty($q['id']))
                    <input type="hidden" data-name-template="questions[__Q__][id]" name="questions[{{ $qIndex }}][id]" value="{{ $q['id'] }}">
                @endif

                <div class="question-header">
                    <strong>Вопрос №<span class="question-number">{{ $qIndex + 1 }}</span></strong>
                    @if (! $structureLocked)
                        <button type="button" class="btn btn-sm btn-danger remove-question-btn">Удалить вопрос</button>
                    @endif
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Тип вопроса</label>
                        @if ($structureLocked)
                            <input type="hidden" name="questions[{{ $qIndex }}][type]" value="{{ $qType }}">
                        @endif
                        <select class="form-control question-type-select @error("questions.{$qIndex}.type") is-invalid @enderror"
                                data-name-template="questions[__Q__][type]"
                                name="questions[{{ $qIndex }}][type]"
                                @disabled($structureLocked)>
                            @foreach (\App\Models\Question::TYPE_LABELS as $typeKey => $typeLabel)
                                <option value="{{ $typeKey }}" @selected($qType === $typeKey)>{{ $typeLabel }} ({{ $typeKey }})</option>
                            @endforeach
                        </select>
                        @error("questions.{$qIndex}.type")
                            <div class="field-error">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="form-group">
                        <label>Обязательность</label>
                        @if ($structureLocked)
                            <input type="hidden" name="questions[{{ $qIndex }}][is_required]" value="{{ $qReq }}">
                        @endif
                        <select class="form-control @error("questions.{$qIndex}.is_required") is-invalid @enderror"
                                data-name-template="questions[__Q__][is_required]"
                                name="questions[{{ $qIndex }}][is_required]"
                                @disabled($structureLocked)>
                            <option value="1" @selected($qReq === '1')>Обязательный</option>
                            <option value="0" @selected($qReq === '0')>Необязательный</option>
                        </select>
                        @error("questions.{$qIndex}.is_required")
                            <div class="field-error">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="form-group">
                    <label>Текст вопроса</label>
                    <input type="text"
                           class="form-control @error("questions.{$qIndex}.text") is-invalid @enderror"
                           maxlength="500"
                           data-name-template="questions[__Q__][text]"
                           name="questions[{{ $qIndex }}][text]"
                           value="{{ $q['text'] ?? '' }}"
                           placeholder="Введите текст вопроса">
                    @error("questions.{$qIndex}.text")
                        <div class="field-error">{{ $message }}</div>
                    @enderror
                </div>

                <div class="multiple-section form-grid" style="{{ $qType === 'multiple' ? 'display:flex;' : 'display:none;' }}">
                    <div class="form-group">
                        <label>Минимум вариантов (min)</label>
                        @if ($structureLocked && $qType === 'multiple')
                            <input type="hidden" name="questions[{{ $qIndex }}][min_choices]" value="{{ $q['min_choices'] ?? 1 }}">
                        @endif
                        <input type="number" min="1" max="6"
                               class="form-control @error("questions.{$qIndex}.min_choices") is-invalid @enderror"
                               data-name-template="questions[__Q__][min_choices]"
                               name="questions[{{ $qIndex }}][min_choices]"
                               value="{{ $q['min_choices'] ?? 1 }}"
                               @disabled($structureLocked)>
                        @error("questions.{$qIndex}.min_choices")
                            <div class="field-error">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group">
                        <label>Максимум вариантов (max)</label>
                        @if ($structureLocked && $qType === 'multiple')
                            <input type="hidden" name="questions[{{ $qIndex }}][max_choices]" value="{{ $q['max_choices'] ?? 2 }}">
                        @endif
                        <input type="number" min="1" max="6"
                               class="form-control @error("questions.{$qIndex}.max_choices") is-invalid @enderror"
                               data-name-template="questions[__Q__][max_choices]"
                               name="questions[{{ $qIndex }}][max_choices]"
                               value="{{ $q['max_choices'] ?? 2 }}"
                               @disabled($structureLocked)>
                        @error("questions.{$qIndex}.max_choices")
                            <div class="field-error">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="scale-section form-group" style="{{ $qType === 'scale' ? 'display:block;' : 'display:none;' }}">
                    <label>Размер шкалы (N)</label>
                    @if ($structureLocked && $qType === 'scale')
                        <input type="hidden" name="questions[{{ $qIndex }}][scale_max]" value="{{ $q['scale_max'] ?? 5 }}">
                    @endif
                    <select class="form-control @error("questions.{$qIndex}.scale_max") is-invalid @enderror"
                            data-name-template="questions[__Q__][scale_max]"
                            name="questions[{{ $qIndex }}][scale_max]"
                            @disabled($structureLocked)>
                        <option value="5" @selected((int) ($q['scale_max'] ?? 5) === 5)>1..5</option>
                        <option value="10" @selected((int) ($q['scale_max'] ?? 5) === 10)>1..10</option>
                    </select>
                    @error("questions.{$qIndex}.scale_max")
                        <div class="field-error">{{ $message }}</div>
                    @enderror
                </div>

                <div class="options-section" style="{{ in_array($qType, ['single', 'multiple'], true) ? 'display:block;' : 'display:none;' }}">
                    <label style="display:block;font-weight:600;margin-bottom:6px;">Варианты ответа (2–6)</label>
                    @error("questions.{$qIndex}.options")
                        <div class="field-error" style="margin-bottom:8px;">{{ $message }}</div>
                    @enderror
                    <div class="options-list">
                        @foreach ($qOptions as $oIndex => $opt)
                            <div class="option-row">
                                @if (! empty($opt['id']))
                                    <input type="hidden"
                                           data-opt-name-template="questions[__Q__][options][__O__][id]"
                                           name="questions[{{ $qIndex }}][options][{{ $oIndex }}][id]"
                                           value="{{ $opt['id'] }}">
                                @endif
                                <div class="option-input-wrap">
                                    <input type="text"
                                           maxlength="128"
                                           class="form-control @error("questions.{$qIndex}.options.{$oIndex}.text") is-invalid @enderror"
                                           data-opt-name-template="questions[__Q__][options][__O__][text]"
                                           name="questions[{{ $qIndex }}][options][{{ $oIndex }}][text]"
                                           value="{{ $opt['text'] ?? '' }}"
                                           placeholder="Текст варианта ответа">
                                    @error("questions.{$qIndex}.options.{$oIndex}.text")
                                        <div class="field-error">{{ $message }}</div>
                                    @enderror
                                </div>
                                @if (! $structureLocked)
                                    <button type="button" class="btn btn-sm btn-secondary remove-option-btn">Удалить</button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    @if (! $structureLocked)
                        <button type="button" class="btn btn-sm btn-secondary add-option-btn">+ Добавить вариант</button>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>

@push('scripts')
<script src="{{ asset('js/poll-editor.js') }}"></script>
@endpush
