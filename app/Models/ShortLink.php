<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShortLink extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_LIMIT_REACHED = 'limit_reached';

    public const STATUS_LABELS = [
        self::STATUS_ACTIVE => 'активна',
        self::STATUS_INACTIVE => 'неактивна',
        self::STATUS_EXPIRED => 'истёк срок',
        self::STATUS_LIMIT_REACHED => 'лимит исчерпан',
    ];

    protected $fillable = [
        'poll_id',
        'code',
        'name',
        'response_limit',
        'expires_at',
        'is_active',
        'visits_count',
        'responses_count',
    ];

    protected function casts(): array
    {
        return [
            'response_limit' => 'integer',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
            'visits_count' => 'integer',
            'responses_count' => 'integer',
        ];
    }

    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class);
    }

    public function codeRecord(): BelongsTo
    {
        return $this->belongsTo(ShortLinkCode::class, 'code', 'code');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(Response::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isLimitReached(): bool
    {
        return $this->response_limit !== null && $this->responses_count >= $this->response_limit;
    }

    public function getComputedStatusAttribute(): string
    {
        if (! $this->is_active) {
            return self::STATUS_INACTIVE;
        }

        if ($this->isExpired()) {
            return self::STATUS_EXPIRED;
        }

        if ($this->isLimitReached()) {
            return self::STATUS_LIMIT_REACHED;
        }

        return self::STATUS_ACTIVE;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->computed_status] ?? $this->computed_status;
    }

    public function getConversionAttribute(): string
    {
        if ($this->visits_count === 0) {
            return '-';
        }

        $rate = ($this->responses_count / $this->visits_count) * 100;

        return number_format($rate, 1, '.', '').'%';
    }

    public function getRemainingLimitAttribute(): ?int
    {
        if ($this->response_limit === null) {
            return null;
        }

        return max(0, $this->response_limit - $this->responses_count);
    }

    public function getPublicUrlAttribute(): string
    {
        return url('/'.$this->code);
    }
}
