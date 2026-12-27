<?php

declare(strict_types=1);

namespace App\Http\Controllers\AuditLogs;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AuditLog::class);

        $event = trim((string) $request->string('event'));
        $actorId = $request->integer('actor_id') ?: null;
        $module = trim((string) $request->string('module'));
        $from = (string) $request->string('from');
        $to = (string) $request->string('to');
        $displayTz = (string) config('app.display_timezone', 'Asia/Kolkata');

        $logs = AuditLog::query()
            ->with('actor:id,name,email')
            ->when($event !== '', fn ($query) => $query->where('event', 'like', "%{$event}%"))
            ->when($actorId !== null, fn ($query) => $query->where('actor_user_id', $actorId))
            ->when($module !== '', fn ($query) => $query->where('auditable_type', 'like', "%{$module}%"))
            ->when($from !== '', function ($query) use ($from, $displayTz): void {
                $fromUtc = CarbonImmutable::parse($from, $displayTz)->startOfDay()->utc();
                $query->where('created_at', '>=', $fromUtc);
            })
            ->when($to !== '', function ($query) use ($to, $displayTz): void {
                $toUtc = CarbonImmutable::parse($to, $displayTz)->endOfDay()->utc();
                $query->where('created_at', '<=', $toUtc);
            })
            ->latest('created_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (AuditLog $log): array => [
                'id' => $log->id,
                'event' => $log->event,
                'actor' => $log->actor !== null ? [
                    'id' => $log->actor->id,
                    'name' => $log->actor->name,
                    'email' => $log->actor->email,
                ] : null,
                'auditable_type' => $log->auditable_type !== null ? class_basename($log->auditable_type) : null,
                'auditable_id' => $log->auditable_id,
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        $actors = User::query()
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn (User $u): array => ['id' => $u->id, 'label' => "{$u->name} ({$u->email})"])
            ->values()
            ->all();

        $modules = AuditLog::query()
            ->whereNotNull('auditable_type')
            ->distinct()
            ->pluck('auditable_type')
            ->map(fn (string $type): string => class_basename($type))
            ->unique()
            ->sort()
            ->values()
            ->all();

        return Inertia::render('AuditLogs/Index', [
            'logs' => $logs,
            'actors' => $actors,
            'modules' => $modules,
            'filters' => [
                'event' => $event,
                'actor_id' => $actorId ? (string) $actorId : '',
                'module' => $module,
                'from' => $from,
                'to' => $to,
            ],
        ]);
    }
}
