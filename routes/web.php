<?php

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

    Route::resource('employees', EmployeeController::class)->except(['destroy']);
    Route::post('/employees/{employee}/deactivate', [EmployeeDeactivationController::class, 'store'])
        ->name('employees.deactivate');

    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
});
