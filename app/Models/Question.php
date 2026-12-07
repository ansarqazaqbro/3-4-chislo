<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Question extends Model
{
    public const TYPE_SINGLE = 'single';
    public const TYPE_MULTIPLE = 'multiple';
    public const TYPE_SCALE = 'scale';
    public const TYPE_TEXT = 'text';

    public const TYPES = [
        self::TYPE_SINGLE,
        self::TYPE_MULTIPLE,
        self::TYPE_SCALE,
        self::TYPE_TEXT,
    ];

    public const TYPE_LABELS = [
        self::TYPE_SINGLE => 'Один вариант',
        self::TYPE_MULTIPLE => 'Несколько вариантов',
        self::TYPE_SCALE => 'Шкала (1–N)',
        self::TYPE_TEXT => 'Свободный текст',
    ];

    protected $fillable = [
        'poll_id',
        'position',
        'type',
        'text',
        'is_required',
        'min_choices',
        'max_choices',
        'scale_max',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_required' => 'boolean',
            'min_choices' => 'integer',
            'max_choices' => 'integer',
            'scale_max' => 'integer',
        ];
    }

    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class)->orderBy('position');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(ResponseAnswer::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPE_LABELS[$this->type] ?? $this->type;
    }
}
