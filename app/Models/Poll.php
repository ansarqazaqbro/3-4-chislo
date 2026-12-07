<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Poll extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_CLOSED = 'closed';

    public const STATUS_LABELS = [
        self::STATUS_DRAFT => 'Черновик',
        self::STATUS_PUBLISHED => 'Опубликован',
        self::STATUS_CLOSED => 'Закрыт',
    ];

    protected $fillable = [
        'category_id',
        'created_by',
        'title',
        'description',
        'status',
        'starts_at',
        'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('position');
    }

    public function shortLinks(): HasMany
    {
        return $this->hasMany(ShortLink::class)->orderByDesc('created_at');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(Response::class);
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    public function hasResponses(): bool
    {
        if (array_key_exists('responses_count', $this->attributes)) {
            return (int) $this->attributes['responses_count'] > 0;
        }

        return $this->responses()->exists();
    }

    public function canRepublish(): bool
    {
        if (! $this->isClosed()) {
            return false;
        }

        return $this->ends_at === null || $this->ends_at->isFuture();
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
