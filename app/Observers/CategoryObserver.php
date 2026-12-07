<?php

namespace App\Observers;

use App\Models\Category;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;

class CategoryObserver
{
    public function created(Category $category): void
    {
        if (! Auth::check()) {
            return;
        }

        AuditLogger::log(
            action: 'created',
            entityType: 'category',
            entityId: $category->id,
            oldValues: null,
            newValues: ['title' => $category->title],
        );
    }

    public function updated(Category $category): void
    {
        if (! Auth::check()) {
            return;
        }

        [$old, $new] = AuditLogger::diffAttributes($category, ['normalized_title']);
        if ($new === []) {
            return;
        }

        AuditLogger::log(
            action: 'updated',
            entityType: 'category',
            entityId: $category->id,
            oldValues: $old,
            newValues: $new,
        );
    }

    public function deleted(Category $category): void
    {
        if (! Auth::check()) {
            return;
        }

        AuditLogger::log(
            action: 'deleted',
            entityType: 'category',
            entityId: $category->id,
            oldValues: ['title' => $category->title],
            newValues: null,
        );
    }
}
