<?php

use App\Http\Controllers\Attendance\AttendanceController;
use App\Http\Controllers\Attendance\AttendanceCorrectionController;
use App\Http\Controllers\Attendance\BreakController;
use App\Http\Controllers\Attendance\ClockInController;
use App\Http\Controllers\Attendance\ClockOutController;
use App\Http\Controllers\Attendance\CorrectionDecisionController;
use App\Http\Controllers\Attendance\TeamAttendanceController;
use App\Http\Controllers\AuditLogs\AuditLogController;
use App\Http\Controllers\DailyReports\DailyReportController;
use App\Http\Controllers\DailyReports\DailyReportReviewController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Employees\EmployeeController;
use App\Http\Controllers\Employees\EmployeeDeactivationController;
use App\Http\Controllers\Projects\ProjectArchiveController;
use App\Http\Controllers\Projects\ProjectController;
use App\Http\Controllers\Projects\ProjectMemberController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Tasks\TaskAssignmentController;
use App\Http\Controllers\Tasks\TaskCommentController;
use App\Http\Controllers\Tasks\TaskController;
use App\Http\Controllers\Tasks\TaskStatusController;
use App\Http\Controllers\TimeTracking\TaskTimerActionController;
use App\Http\Controllers\TimeTracking\TimeTrackingController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('/attendance/clock-in', [ClockInController::class, 'store'])->name('attendance.clock-in');
    Route::post('/attendance/clock-out', [ClockOutController::class, 'store'])->name('attendance.clock-out');
    Route::post('/attendance/breaks/start', [BreakController::class, 'store'])->name('attendance.breaks.start');
    Route::post('/attendance/breaks/end', [BreakController::class, 'end'])->name('attendance.breaks.end');
    Route::get('/attendance/team', [TeamAttendanceController::class, 'index'])->name('attendance.team');
    Route::get('/attendance/corrections', [AttendanceCorrectionController::class, 'index'])->name('attendance.corrections.index');
    Route::post('/attendance/corrections/{correction}/decide', [CorrectionDecisionController::class, 'store'])
        ->name('attendance.corrections.decide');
    Route::post('/attendance/{attendanceSession}/corrections', [AttendanceCorrectionController::class, 'store'])
        ->name('attendance.corrections.store');
    Route::get('/attendance/{attendanceSession}', [AttendanceController::class, 'show'])->name('attendance.show');

    Route::resource('projects', ProjectController::class)->except(['destroy']);
    Route::post('/projects/{project}/archive', [ProjectArchiveController::class, 'store'])->name('projects.archive');
    Route::post('/projects/{project}/members', [ProjectMemberController::class, 'store'])->name('projects.members.store');
    Route::delete('/projects/{project}/members/{member}', [ProjectMemberController::class, 'destroy'])
        ->scopeBindings()
        ->name('projects.members.destroy');
    Route::get('/projects/{project}/tasks/create', [TaskController::class, 'create'])->name('projects.tasks.create');
    Route::post('/projects/{project}/tasks', [TaskController::class, 'store'])->name('projects.tasks.store');

    Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::get('/tasks/{task}', [TaskController::class, 'show'])->name('tasks.show');
    Route::get('/tasks/{task}/edit', [TaskController::class, 'edit'])->name('tasks.edit');
    Route::put('/tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::post('/tasks/{task}/assignments', [TaskAssignmentController::class, 'store'])->name('tasks.assignments.store');
    Route::post('/tasks/{task}/status', [TaskStatusController::class, 'store'])->name('tasks.status.store');
    Route::post('/tasks/{task}/comments', [TaskCommentController::class, 'store'])->name('tasks.comments.store');

    Route::get('/time-tracking', [TimeTrackingController::class, 'index'])->name('time-tracking.index');
    Route::get('/time-tracking/history', [TimeTrackingController::class, 'history'])->name('time-tracking.history');
    Route::post('/time-tracking/start', [TaskTimerActionController::class, 'start'])->name('time-tracking.start');
    Route::post('/time-tracking/pause', [TaskTimerActionController::class, 'pause'])->name('time-tracking.pause');
    Route::post('/time-tracking/resume', [TaskTimerActionController::class, 'resume'])->name('time-tracking.resume');
    Route::post('/time-tracking/stop', [TaskTimerActionController::class, 'stop'])->name('time-tracking.stop');
    Route::post('/time-tracking/switch', [TaskTimerActionController::class, 'switchTask'])->name('time-tracking.switch');

    Route::get('/daily-reports', [DailyReportController::class, 'index'])->name('daily-reports.index');
    Route::get('/daily-reports/create', [DailyReportController::class, 'create'])->name('daily-reports.create');
    Route::post('/daily-reports', [DailyReportController::class, 'store'])->name('daily-reports.store');
    Route::get('/daily-reports/reviews', [DailyReportReviewController::class, 'index'])->name('daily-reports.reviews.index');
    Route::get('/daily-reports/{dailyReport}', [DailyReportController::class, 'show'])->name('daily-reports.show');
    Route::get('/daily-reports/{dailyReport}/edit', [DailyReportController::class, 'edit'])->name('daily-reports.edit');
    Route::put('/daily-reports/{dailyReport}', [DailyReportController::class, 'update'])->name('daily-reports.update');
    Route::post('/daily-reports/{dailyReport}/submit', [DailyReportController::class, 'submit'])->name('daily-reports.submit');
    Route::post('/daily-reports/{dailyReport}/review', [DailyReportReviewController::class, 'decide'])->name('daily-reports.review');

    Route::prefix('reports')->name('reports.')->group(function (): void {
        Route::get('/attendance', [ReportController::class, 'attendance'])->name('attendance');
        Route::get('/attendance/export', [ReportController::class, 'attendanceExport'])->name('attendance.export');
        Route::get('/time-tracking', [ReportController::class, 'timeTracking'])->name('time-tracking');
        Route::get('/time-tracking/export', [ReportController::class, 'timeTrackingExport'])->name('time-tracking.export');
        Route::get('/projects', [ReportController::class, 'projects'])->name('projects');
        Route::get('/projects/export', [ReportController::class, 'projectsExport'])->name('projects.export');
        Route::get('/reconciliation', [ReportController::class, 'reconciliation'])->name('reconciliation');
        Route::get('/reconciliation/export', [ReportController::class, 'reconciliationExport'])->name('reconciliation.export');
    });

    Route::resource('employees', EmployeeController::class)->except(['destroy']);
    Route::post('/employees/{employee}/deactivate', [EmployeeDeactivationController::class, 'store'])
        ->name('employees.deactivate');

    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
});
