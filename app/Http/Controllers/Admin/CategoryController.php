<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCategoryRequest;
use App\Http\Requests\Admin\UpdateCategoryRequest;
use App\Models\Category;
use App\Models\Poll;
use App\Support\RussianPlural;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', Category::class);

        $categories = Category::query()
            ->withCount([
                'polls as active_polls_count' => fn ($q) => $q->where('status', Poll::STATUS_PUBLISHED),
                'pollsWithTrashed as total_polls_count',
            ])
            ->orderBy('title')
            ->get();

        return view('admin.categories.index', [
            'categories' => $categories,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Category::class);

        return view('admin.categories.create');
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        $category = Category::create([
            'title' => $request->validated('title'),
        ]);

        return redirect()
            ->route('admin.categories.index')
            ->with('success', "Категория «{$category->title}» создана.");
    }

    public function edit(Category $category): View
    {
        $this->authorize('update', $category);

        return view('admin.categories.edit', [
            'category' => $category,
        ]);
    }

    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse
    {
        $category->update([
            'title' => $request->validated('title'),
        ]);

        return redirect()
            ->route('admin.categories.index')
            ->with('success', "Категория «{$category->title}» обновлена.");
    }

    public function destroy(Category $category): RedirectResponse
    {
        $this->authorize('delete', $category);

        $pollsCount = $category->pollsWithTrashed()->count();
        if ($pollsCount > 0) {
            return redirect()
                ->route('admin.categories.index')
                ->with('error', 'Нельзя удалить категорию: с ней связано '.RussianPlural::polls($pollsCount).' (включая удалённые).');
        }

        try {
            $title = $category->title;
            $category->delete();
        } catch (QueryException) {
            return redirect()
                ->route('admin.categories.index')
                ->with('error', 'Нельзя удалить категорию: в базе данных есть связанные опросы.');
        }

        return redirect()
            ->route('admin.categories.index')
            ->with('success', "Категория «{$title}» удалена.");
    }
}
