<?php

declare(strict_types=1);

namespace App\Http\Controllers\AccessControl;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccessHistoryController extends Controller
{
    /**
     * @var list<string>
     */
    private const array RBAC_EVENT_OPTIONS = [
        'role.created',
        'role.updated',
        'role.permissions_updated',
        'role.deactivated',
        'role.reactivated',
        'permission.created',
        'permission.updated',
        'permission.deactivated',
        'permission.reactivated',
        'user_access.roles_updated',
        'user_access.direct_permissions_updated',
        'user_access.super_admin_bootstrapped',
        'employee.role_changed',
    ];

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(PermissionName::AccessHistoryView->value), 403);

        $event = trim((string) $request->string('event'));
        $actorFilter = trim((string) $request->string('actor_id'));
        $entity = trim((string) $request->string('entity'));
        $from = (string) $request->string('from');
        $to = (string) $request->string('to');
        $displayTz = (string) config('app.display_timezone', 'Asia/Kolkata');

        $logs = AuditLog::query()
            ->with('actor:id,name,email')
            ->where(function ($query): void {
                $query->where('event', 'like', 'role.%')
                    ->orWhere('event', 'like', 'permission.%')
                    ->orWhere('event', 'like', 'user_access.%')
                    ->orWhere('event', 'employee.role_changed');
            })
            ->when($event !== '', fn ($query) => $query->where('event', $event))
            ->when($actorFilter === 'system', fn ($query) => $query->whereNull('actor_user_id'))
            ->when($actorFilter !== '' && $actorFilter !== 'system' && ctype_digit($actorFilter), fn ($query) => $query->where('actor_user_id', (int) $actorFilter))
            ->when($entity !== '', fn ($query) => $query->where('auditable_type', 'like', "%{$entity}"))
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
            ->map(static fn (User $u): array => [
                'value' => (string) $u->id,
                'label' => "{$u->name} ({$u->email})",
            ])
            ->values()
            ->all();

        $actors = array_merge(
            [['value' => 'system', 'label' => 'System CLI']],
            $actors,
        );

        return Inertia::render('AccessControl/History/Index', [
            'logs' => $logs,
            'actors' => $actors,
            'eventOptions' => self::RBAC_EVENT_OPTIONS,
            'entityOptions' => ['Role', 'Permission', 'User', 'Employee'],
            'filters' => [
                'event' => $event,
                'actor_id' => $actorFilter,
                'entity' => $entity,
                'from' => $from,
                'to' => $to,
            ],
        ]);
    }
}
