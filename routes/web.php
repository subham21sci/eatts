<?php

use App\Http\Controllers\Attendance\AttendanceController;
use App\Http\Controllers\Attendance\AttendanceCorrectionController;
use App\Http\Controllers\Attendance\BreakController;
use App\Http\Controllers\Attendance\ClockInController;
use App\Http\Controllers\Attendance\ClockOutController;
use App\Http\Controllers\Attendance\CorrectionDecisionController;
use App\Http\Controllers\Attendance\TeamAttendanceController;
use App\Http\Controllers\AuditLogs\AuditLogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Employees\EmployeeController;
use App\Http\Controllers\Employees\EmployeeDeactivationController;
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

    Route::resource('employees', EmployeeController::class)->except(['destroy']);
    Route::post('/employees/{employee}/deactivate', [EmployeeDeactivationController::class, 'store'])
        ->name('employees.deactivate');

    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
});
