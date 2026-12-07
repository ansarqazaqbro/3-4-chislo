<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $fillable = [
        'title',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $category): void {
            $trimmed = trim((string) $category->title);
            $category->title = $trimmed;
            $category->normalized_title = self::normalizeTitle($trimmed);
        });
    }

    public static function normalizeTitle(string $title): string
    {
        return mb_strtolower(trim($title), 'UTF-8');
    }

    public function polls(): HasMany
    {
        return $this->hasMany(Poll::class);
    }

    public function pollsWithTrashed(): HasMany
    {
        return $this->hasMany(Poll::class)->withTrashed();
    }
}
