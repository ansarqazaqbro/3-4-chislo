<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\TimezoneHelper;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditController extends Controller
{
    public const ENTITY_TYPES = [
        'category' => 'Категория',
        'poll' => 'Опрос',
        'short_link' => 'Короткая ссылка',
        'response' => 'Ответ',
        'api_token' => 'API-токен',
        'user' => 'Пользователь',
    ];

    public function index(Request $request): View
    {
        $this->authorize('viewAny', AuditLog::class);

        $userId = $request->query('user_id');
        $entityType = $request->query('entity_type');
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');

        $dateFromUtc = TimezoneHelper::parseDateBoundaryToUtc($dateFrom, false);
        $dateToUtc = TimezoneHelper::parseDateBoundaryToUtc($dateTo, true);

        $logs = AuditLog::query()
            ->with('user:id,login,name,role')
            ->when($userId !== null && $userId !== '', fn ($q) => $q->where('user_id', (int) $userId))
            ->when(is_string($entityType) && array_key_exists($entityType, self::ENTITY_TYPES), fn ($q) => $q->where('entity_type', $entityType))
            ->when($dateFromUtc !== null, fn ($q) => $q->where('created_at', '>=', $dateFromUtc))
            ->when($dateToUtc !== null, fn ($q) => $q->where('created_at', '<=', $dateToUtc))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) config('polls.audit_per_page', 20))
            ->withQueryString();

        $users = User::orderBy('login')->get(['id', 'login', 'name']);

        return view('admin.audit.index', [
            'logs' => $logs,
            'users' => $users,
            'entityTypes' => self::ENTITY_TYPES,
            'filters' => [
                'user_id' => $userId,
                'entity_type' => $entityType,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
        ]);
    }
}
