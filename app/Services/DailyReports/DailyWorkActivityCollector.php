<?php

declare(strict_types=1);

namespace App\Services\DailyReports;

use App\Enums\CorrectionStatus;
use App\Enums\TaskCommentType;
use App\Enums\TaskStatus;
use App\Enums\TaskTimeEventType;
use App\Enums\TaskTimerStatus;
use App\Models\AttendanceSession;
use App\Models\BreakSession;
use App\Models\Employee;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskComment;
use App\Models\TaskStatusHistory;
use App\Models\TaskTimeEvent;
use App\Models\TaskTimeSession;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class DailyWorkActivityCollector
{
    public const int SCHEMA_VERSION = 1;

    public function displayTimezone(): string
    {
        return (string) config('app.display_timezone', 'Asia/Kolkata');
    }

    /**
     * Collect all authoritative system activity for an employee on a local Asia/Kolkata work date.
     * Never infers actual work from task assignments alone and never extends incomplete timers to end-of-day.
     *
     * @return array<string, mixed>
     */
    public function collect(Employee $employee, string $workDate, ?CarbonInterface $generatedAtUtc = null): array
    {
        $displayTz = $this->displayTimezone();
        $dayStartUtc = CarbonImmutable::parse($workDate, $displayTz)->startOfDay()->utc();
        $dayEndUtc = $dayStartUtc->addDay();
        $generatedAt = $generatedAtUtc !== null
            ? CarbonImmutable::instance($generatedAtUtc)->utc()
            : now('UTC')->toImmutable();

        $timeline = [];
        $warnings = [];

        // 1. Attendance & breaks + correction requests
        $attendanceSessions = AttendanceSession::query()
            ->with([
                'breaks' => fn ($q) => $q->orderBy('started_at'),
                'correctionRequests' => fn ($q) => $q->orderByDesc('created_at'),
            ])
            ->where('employee_id', $employee->id)
            ->where(function ($query) use ($workDate, $dayStartUtc, $dayEndUtc): void {
                $query->whereDate('work_date', $workDate)
                    ->orWhere(function ($overlap) use ($dayStartUtc, $dayEndUtc): void {
                        $overlap->where('clocked_in_at', '<', $dayEndUtc)
                            ->where(function ($end) use ($dayStartUtc): void {
                                $end->whereNull('clocked_out_at')
                                    ->orWhere('clocked_out_at', '>', $dayStartUtc);
                            });
                    });
            })
            ->orderBy('clocked_in_at')
            ->get();

        $attendancePayload = [];
        $breaksPayload = [];
        $grossAttendanceSeconds = 0;
        $totalBreakSeconds = 0;
        $hasPendingCorrection = false;
        $hasOpenAttendance = false;

        foreach ($attendanceSessions as $session) {
            $sessionStart = CarbonImmutable::instance($session->clocked_in_at)->utc();
            $sessionEnd = $session->clocked_out_at !== null
                ? CarbonImmutable::instance($session->clocked_out_at)->utc()
                : null;

            $isOpenSession = $sessionEnd === null;
            if ($isOpenSession && $session->work_date->toDateString() === $workDate) {
                $hasOpenAttendance = true;
                $warnings[] = [
                    'type' => 'open_attendance',
                    'message' => 'Attendance session has not been clocked out yet.',
                    'attendance_session_id' => $session->id,
                ];
            }

            $sessionOverlapSeconds = 0;
            if ($sessionEnd !== null) {
                $sessionOverlapSeconds = $this->overlapSeconds($sessionStart, $sessionEnd, $dayStartUtc, $dayEndUtc);
                $grossAttendanceSeconds += $sessionOverlapSeconds;
            }

            $sessionBreakSeconds = 0;
            foreach ($session->breaks as $break) {
                /** @var BreakSession $break */
                $breakStart = CarbonImmutable::instance($break->started_at)->utc();
                $breakEnd = $break->ended_at !== null ? CarbonImmutable::instance($break->ended_at)->utc() : null;

                $breakOverlap = 0;
                if ($breakEnd !== null) {
                    $breakOverlap = $this->overlapSeconds($breakStart, $breakEnd, $dayStartUtc, $dayEndUtc);
                }

                $sessionBreakSeconds += $breakOverlap;
                $totalBreakSeconds += $breakOverlap;

                $breaksPayload[] = [
                    'id' => $break->id,
                    'attendance_session_id' => $session->id,
                    'break_type' => $break->break_type->value,
                    'started_at' => $breakStart->toIso8601String(),
                    'ended_at' => $breakEnd?->toIso8601String(),
                    'duration_seconds' => $breakOverlap,
                    'is_incomplete' => $breakEnd === null,
                ];

                if ($breakStart->greaterThanOrEqualTo($dayStartUtc) && $breakStart->lessThan($dayEndUtc)) {
                    $timeline[] = [
                        'occurred_at' => $breakStart->toIso8601String(),
                        'category' => 'break',
                        'event' => 'break_started',
                        'title' => 'Started '.ucfirst($break->break_type->value).' Break',
                        'detail' => $breakEnd === null ? 'Break is still active.' : null,
                    ];
                }

                if ($breakEnd !== null && $breakEnd->greaterThanOrEqualTo($dayStartUtc) && $breakEnd->lessThan($dayEndUtc)) {
                    $timeline[] = [
                        'occurred_at' => $breakEnd->toIso8601String(),
                        'category' => 'break',
                        'event' => 'break_ended',
                        'title' => 'Ended '.ucfirst($break->break_type->value).' Break',
                        'detail' => "Duration: {$breakOverlap}s",
                    ];
                }
            }

            $corrections = [];
            foreach ($session->correctionRequests as $correction) {
                if ($correction->status === CorrectionStatus::Pending) {
                    $hasPendingCorrection = true;
                }

                $corrections[] = [
                    'id' => $correction->id,
                    'correction_type' => $correction->correction_type->value,
                    'status' => $correction->status->value,
                    'reason' => $correction->reason,
                ];
            }

            $attendancePayload[] = [
                'id' => $session->id,
                'work_date' => $session->work_date->toDateString(),
                'work_mode' => $session->work_mode->value,
                'status' => $session->status->value,
                'clocked_in_at' => $sessionStart->toIso8601String(),
                'clocked_out_at' => $sessionEnd?->toIso8601String(),
                'gross_seconds' => $sessionOverlapSeconds,
                'break_seconds' => $sessionBreakSeconds,
                'net_seconds' => max(0, $sessionOverlapSeconds - $sessionBreakSeconds),
                'is_incomplete' => $isOpenSession,
                'corrections' => $corrections,
            ];

            if ($sessionStart->greaterThanOrEqualTo($dayStartUtc) && $sessionStart->lessThan($dayEndUtc)) {
                $timeline[] = [
                    'occurred_at' => $sessionStart->toIso8601String(),
                    'category' => 'attendance',
                    'event' => 'clock_in',
                    'title' => 'Clocked In ('.strtoupper($session->work_mode->value).')',
                    'detail' => null,
                ];
            }

            if ($sessionEnd !== null && $sessionEnd->greaterThanOrEqualTo($dayStartUtc) && $sessionEnd->lessThan($dayEndUtc)) {
                $timeline[] = [
                    'occurred_at' => $sessionEnd->toIso8601String(),
                    'category' => 'attendance',
                    'event' => 'clock_out',
                    'title' => 'Clocked Out',
                    'detail' => null,
                ];
            }
        }

        if ($hasPendingCorrection) {
            $warnings[] = [
                'type' => 'pending_correction',
                'message' => 'One or more attendance correction requests are pending manager review.',
            ];
        }

        $netAttendanceSeconds = max(0, $grossAttendanceSeconds - $totalBreakSeconds);

        // 2. Task assignments (separated strictly from worked_tasks!)
        $assignments = TaskAssignment::query()
            ->with(['task:id,project_id,title,status,priority', 'task.project:id,code,name'])
            ->where('employee_id', $employee->id)
            ->where(function ($query) use ($dayStartUtc, $dayEndUtc): void {
                $query->whereNotNull('active_flag')
                    ->orWhere(function ($range) use ($dayStartUtc, $dayEndUtc): void {
                        $range->where('assigned_at', '<', $dayEndUtc)
                            ->where(function ($unassigned) use ($dayStartUtc): void {
                                $unassigned->whereNull('unassigned_at')
                                    ->orWhere('unassigned_at', '>=', $dayStartUtc);
                            });
                    });
            })
            ->orderByDesc('assigned_at')
            ->get();

        $assignedTasksPayload = [];
        foreach ($assignments as $assignment) {
            $assignedAt = CarbonImmutable::instance($assignment->assigned_at)->utc();
            $assignedOnDate = $assignedAt->greaterThanOrEqualTo($dayStartUtc) && $assignedAt->lessThan($dayEndUtc);

            $assignedTasksPayload[] = [
                'task_id' => $assignment->task_id,
                'title' => $assignment->task->title,
                'project_code' => $assignment->task->project->code,
                'project_name' => $assignment->task->project->name,
                'status' => $assignment->task->status->value,
                'priority' => $assignment->task->priority->value,
                'assigned_at' => $assignedAt->toIso8601String(),
                'assigned_on_date' => $assignedOnDate,
                'is_active' => $assignment->active_flag !== null,
            ];

            if ($assignedOnDate) {
                $timeline[] = [
                    'occurred_at' => $assignedAt->toIso8601String(),
                    'category' => 'assignment',
                    'event' => 'task_assigned',
                    'title' => "Assigned [{$assignment->task->project->code}] {$assignment->task->title}",
                    'detail' => null,
                ];
            }
        }

        // 3. Task time tracking sessions & append-only events (split across midnight in Asia/Kolkata!)
        $timeSessions = TaskTimeSession::query()
            ->with([
                'task:id,project_id,title,status,priority',
                'task.project:id,code,name',
                'events' => fn ($q) => $q->orderBy('occurred_at')->orderBy('id'),
            ])
            ->where('employee_id', $employee->id)
            ->where(function ($query) use ($workDate, $dayStartUtc, $dayEndUtc): void {
                $query->whereDate('work_date', $workDate)
                    ->orWhere(function ($overlap) use ($dayStartUtc, $dayEndUtc): void {
                        $overlap->where('started_at', '<', $dayEndUtc)
                            ->where(function ($end) use ($dayStartUtc): void {
                                $end->whereNull('ended_at')
                                    ->orWhere('ended_at', '>', $dayStartUtc);
                            });
                    });
            })
            ->orderBy('started_at')
            ->get();

        /** @var array<int, array{task_id: int, title: string, project_code: string, project_name: string, status: string, tracked_seconds: int, session_count: int, has_incomplete: bool}> $taskTimeMap */
        $taskTimeMap = [];
        $allClosedIntervalsForDay = [];
        $incompleteTimers = [];
        $workedTaskIds = [];
        $workedTasksMeta = [];

        foreach ($timeSessions as $session) {
            $closedIntervals = $this->extractClosedRunningIntervals($session);
            $sessionSecondsInDay = 0;

            foreach ($closedIntervals as [$segStart, $segEnd]) {
                $clampedStart = $segStart->greaterThan($dayStartUtc) ? $segStart : $dayStartUtc;
                $clampedEnd = $segEnd->lessThan($dayEndUtc) ? $segEnd : $dayEndUtc;

                if ($clampedEnd->greaterThan($clampedStart)) {
                    $seconds = $clampedEnd->getTimestamp() - $clampedStart->getTimestamp();
                    $sessionSecondsInDay += $seconds;
                    $allClosedIntervalsForDay[] = [$clampedStart->getTimestamp(), $clampedEnd->getTimestamp()];
                }
            }

            // Fallback ONLY for stopped sessions created without event rows (e.g., seeded/factory records).
            if ($session->events->isEmpty() && $session->status === TaskTimerStatus::Stopped && $session->ended_at !== null) {
                $fbStart = CarbonImmutable::instance($session->started_at)->utc();
                $fbEnd = CarbonImmutable::instance($session->ended_at)->utc();
                $clampedStart = $fbStart->greaterThan($dayStartUtc) ? $fbStart : $dayStartUtc;
                $clampedEnd = $fbEnd->lessThan($dayEndUtc) ? $fbEnd : $dayEndUtc;

                if ($clampedEnd->greaterThan($clampedStart)) {
                    $rawSpan = max(1, $fbEnd->getTimestamp() - $fbStart->getTimestamp());
                    $overlapSpan = $clampedEnd->getTimestamp() - $clampedStart->getTimestamp();
                    $scaled = $session->total_duration_seconds > 0
                        ? (int) round($session->total_duration_seconds * ($overlapSpan / $rawSpan))
                        : $overlapSpan;
                    $sessionSecondsInDay = $scaled;
                    $allClosedIntervalsForDay[] = [$clampedStart->getTimestamp(), $clampedEnd->getTimestamp()];
                }
            }

            $isIncomplete = $session->status !== TaskTimerStatus::Stopped;
            $sessionStartedInDay = CarbonImmutable::instance($session->started_at)->utc()->greaterThanOrEqualTo($dayStartUtc)
                && CarbonImmutable::instance($session->started_at)->utc()->lessThan($dayEndUtc);

            if ($isIncomplete && ($sessionStartedInDay || $session->work_date->toDateString() === $workDate || $sessionSecondsInDay > 0)) {
                $incompleteTimers[] = [
                    'session_id' => $session->id,
                    'task_id' => $session->task_id,
                    'task_title' => $session->task->title,
                    'project_code' => $session->task->project->code,
                    'status' => $session->status->value,
                    'started_at' => CarbonImmutable::instance($session->started_at)->utc()->toIso8601String(),
                    'recorded_closed_seconds' => $sessionSecondsInDay,
                ];
                $warnings[] = [
                    'type' => 'incomplete_timer',
                    'message' => "Timer for [{$session->task->project->code}] {$session->task->title} is still {$session->status->value}. Open segment duration was not extended to end-of-day.",
                    'task_time_session_id' => $session->id,
                    'task_id' => $session->task_id,
                ];
            }

            // Record events falling on this local date into the timeline.
            foreach ($session->events as $event) {
                $occurred = CarbonImmutable::instance($event->occurred_at)->utc();
                if ($occurred->greaterThanOrEqualTo($dayStartUtc) && $occurred->lessThan($dayEndUtc)) {
                    $timeline[] = [
                        'occurred_at' => $occurred->toIso8601String(),
                        'category' => 'timer',
                        'event' => "timer_{$event->event_type->value}",
                        'title' => ucfirst($event->event_type->value)." Timer: [{$session->task->project->code}] {$session->task->title}",
                        'detail' => null,
                    ];
                }
            }

            if ($sessionSecondsInDay > 0 || $isIncomplete || $sessionStartedInDay) {
                $taskId = $session->task_id;
                $workedTaskIds[$taskId] = true;
                $workedTasksMeta[$taskId] = $session->task;

                if (! isset($taskTimeMap[$taskId])) {
                    $taskTimeMap[$taskId] = [
                        'task_id' => $taskId,
                        'title' => $session->task->title,
                        'project_code' => $session->task->project->code,
                        'project_name' => $session->task->project->name,
                        'status' => $session->task->status->value,
                        'tracked_seconds' => 0,
                        'session_count' => 0,
                        'has_incomplete' => false,
                    ];
                }

                $taskTimeMap[$taskId]['tracked_seconds'] += $sessionSecondsInDay;
                $taskTimeMap[$taskId]['session_count']++;
                if ($isIncomplete) {
                    $taskTimeMap[$taskId]['has_incomplete'] = true;
                }
            }
        }

        [$dailyTrackedSeconds, $hasOverlap] = $this->mergeIntervalsDuration($allClosedIntervalsForDay);
        if ($hasOverlap) {
            $warnings[] = [
                'type' => 'overlapping_timers',
                'message' => 'Overlapping timer intervals were detected and deduplicated in the daily tracked total.',
            ];
        }

        // 4. Task status histories changed by this employee on this date
        $statusHistories = TaskStatusHistory::query()
            ->with(['task:id,project_id,title,status', 'task.project:id,code,name'])
            ->where('changed_by', $employee->user_id)
            ->where('changed_at', '>=', $dayStartUtc)
            ->where('changed_at', '<', $dayEndUtc)
            ->orderBy('changed_at')
            ->get();

        $statusChangesPayload = [];
        foreach ($statusHistories as $history) {
            $changedAt = CarbonImmutable::instance($history->changed_at)->utc();
            $workedTaskIds[$history->task_id] = true;
            $workedTasksMeta[$history->task_id] = $history->task;

            $statusChangesPayload[] = [
                'id' => $history->id,
                'task_id' => $history->task_id,
                'task_title' => $history->task->title,
                'project_code' => $history->task->project->code,
                'from_status' => $history->from_status?->value,
                'to_status' => $history->to_status->value,
                'note' => $history->note,
                'changed_at' => $changedAt->toIso8601String(),
            ];

            $timeline[] = [
                'occurred_at' => $changedAt->toIso8601String(),
                'category' => 'status',
                'event' => 'task_status_changed',
                'title' => "Status [{$history->task->project->code}] {$history->task->title}: ".($history->from_status?->value ?? 'new')." → {$history->to_status->value}",
                'detail' => $history->note,
            ];
        }

        // 5. Task comments & blockers authored by this employee on this date
        $comments = TaskComment::query()
            ->with(['task:id,project_id,title,status', 'task.project:id,code,name'])
            ->where('author_user_id', $employee->user_id)
            ->where('created_at', '>=', $dayStartUtc)
            ->where('created_at', '<', $dayEndUtc)
            ->orderBy('created_at')
            ->get();

        $commentsPayload = [];
        $blockersPayload = [];

        foreach ($comments as $comment) {
            $createdAt = CarbonImmutable::instance($comment->created_at)->utc();
            $workedTaskIds[$comment->task_id] = true;
            $workedTasksMeta[$comment->task_id] = $comment->task;

            $entry = [
                'id' => $comment->id,
                'task_id' => $comment->task_id,
                'task_title' => $comment->task->title,
                'project_code' => $comment->task->project->code,
                'comment_type' => $comment->comment_type->value,
                'body' => $comment->body,
                'created_at' => $createdAt->toIso8601String(),
            ];

            $commentsPayload[] = $entry;
            if ($comment->comment_type === TaskCommentType::Blocker) {
                $blockersPayload[] = $entry;
            }

            $timeline[] = [
                'occurred_at' => $createdAt->toIso8601String(),
                'category' => 'comment',
                'event' => $comment->comment_type === TaskCommentType::Blocker ? 'blocker_reported' : 'task_comment',
                'title' => ($comment->comment_type === TaskCommentType::Blocker ? 'Blocker' : 'Comment')." on [{$comment->task->project->code}] {$comment->task->title}",
                'detail' => $comment->body,
            ];
        }

        // 6. Categorize worked tasks (ONLY tasks with actual timer/status/comment activity!)
        $workedTasksPayload = [];
        $completedTasksPayload = [];
        $inProgressTasksPayload = [];
        $blockedTasksPayload = [];

        foreach (array_keys($workedTaskIds) as $taskId) {
            /** @var Task $task */
            $task = $workedTasksMeta[$taskId];
            $item = [
                'task_id' => $task->id,
                'title' => $task->title,
                'project_code' => $task->project->code,
                'project_name' => $task->project->name,
                'status' => $task->status->value,
                'tracked_seconds' => $taskTimeMap[$task->id]['tracked_seconds'] ?? 0,
                'has_incomplete_timer' => $taskTimeMap[$task->id]['has_incomplete'] ?? false,
            ];

            $workedTasksPayload[] = $item;

            if ($task->status === TaskStatus::Completed) {
                $completedTasksPayload[] = $item;
            } elseif ($task->status === TaskStatus::Blocked) {
                $blockedTasksPayload[] = $item;
            } elseif ($task->status === TaskStatus::InProgress) {
                $inProgressTasksPayload[] = $item;
            }
        }

        usort($timeline, static fn (array $a, array $b): int => strcmp($a['occurred_at'], $b['occurred_at']));

        $untrackedSeconds = $netAttendanceSeconds - $dailyTrackedSeconds;
        $exceedsAttendance = $dailyTrackedSeconds > $netAttendanceSeconds && $netAttendanceSeconds >= 0;

        $hasActivity = $attendancePayload !== []
            || $workedTasksPayload !== []
            || $statusChangesPayload !== []
            || $commentsPayload !== []
            || $incompleteTimers !== [];

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'work_date' => $workDate,
            'display_timezone' => $displayTz,
            'generated_at' => $generatedAt->toIso8601String(),
            'has_activity' => $hasActivity,
            'attendance' => $attendancePayload,
            'breaks' => $breaksPayload,
            'assigned_tasks' => $assignedTasksPayload,
            'worked_tasks' => $workedTasksPayload,
            'completed_tasks' => $completedTasksPayload,
            'in_progress_tasks' => $inProgressTasksPayload,
            'blocked_tasks' => $blockedTasksPayload,
            'task_time_summary' => array_values($taskTimeMap),
            'incomplete_timers' => $incompleteTimers,
            'status_changes' => $statusChangesPayload,
            'comments' => $commentsPayload,
            'blockers' => $blockersPayload,
            'totals' => [
                'gross_attendance_seconds' => $grossAttendanceSeconds,
                'total_break_seconds' => $totalBreakSeconds,
                'net_attendance_seconds' => $netAttendanceSeconds,
                'daily_tracked_seconds' => $dailyTrackedSeconds,
                'untracked_seconds' => $untrackedSeconds,
                'exceeds_attendance' => $exceedsAttendance,
                'has_overlap' => $hasOverlap,
                'has_open_attendance' => $hasOpenAttendance,
                'has_incomplete_timer' => $incompleteTimers !== [],
                'has_pending_correction' => $hasPendingCorrection,
            ],
            'warnings' => $warnings,
            'timeline' => $timeline,
        ];
    }

    /**
     * Walk append-only task_time_events to extract strictly closed [start, end] running segments.
     * Open/incomplete running segments are NEVER extended to now() or end-of-day.
     *
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function extractClosedRunningIntervals(TaskTimeSession $session): array
    {
        $intervals = [];
        $openStart = null;

        foreach ($session->events as $event) {
            /** @var TaskTimeEvent $event */
            $at = CarbonImmutable::instance($event->occurred_at)->utc();

            if (in_array($event->event_type, [TaskTimeEventType::Started, TaskTimeEventType::Resumed], true)) {
                $openStart = $at;
            } elseif (in_array($event->event_type, [TaskTimeEventType::Paused, TaskTimeEventType::Stopped, TaskTimeEventType::Switched], true)) {
                if ($openStart !== null && $at->greaterThan($openStart)) {
                    $intervals[] = [$openStart, $at];
                }
                $openStart = null;
            }
        }

        return $intervals;
    }

    private function overlapSeconds(
        CarbonImmutable $start,
        CarbonImmutable $end,
        CarbonImmutable $windowStart,
        CarbonImmutable $windowEnd,
    ): int {
        $s = max($start->getTimestamp(), $windowStart->getTimestamp());
        $e = min($end->getTimestamp(), $windowEnd->getTimestamp());

        return max(0, $e - $s);
    }

    /**
     * Merge overlapping [startTs, endTs] integer intervals so daily tracked time never double-counts.
     *
     * @param  list<array{0: int, 1: int}>  $intervals
     * @return array{0: int, 1: bool}
     */
    private function mergeIntervalsDuration(array $intervals): array
    {
        if ($intervals === []) {
            return [0, false];
        }

        usort($intervals, static fn (array $a, array $b): int => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);

        $hasOverlap = false;
        $merged = [$intervals[0]];

        for ($i = 1, $count = count($intervals); $i < $count; $i++) {
            [$currStart, $currEnd] = $intervals[$i];
            $lastIndex = count($merged) - 1;

            if ($currStart < $merged[$lastIndex][1]) {
                $hasOverlap = true;
                if ($currEnd > $merged[$lastIndex][1]) {
                    $merged[$lastIndex][1] = $currEnd;
                }
            } else {
                $merged[] = [$currStart, $currEnd];
            }
        }

        $total = 0;
        foreach ($merged as [$start, $end]) {
            $total += max(0, $end - $start);
        }

        return [$total, $hasOverlap];
    }
}
