<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_correction_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attendance_session_id')->constrained('attendance_sessions')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('correction_type', 30);
            $table->dateTime('original_clock_in_at', 6);
            $table->dateTime('original_clock_out_at', 6)->nullable();
            $table->string('original_work_mode', 20);
            $table->dateTime('requested_clock_in_at', 6)->nullable();
            $table->dateTime('requested_clock_out_at', 6)->nullable();
            $table->string('requested_work_mode', 20)->nullable();
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->timestamps(6);

            $table->index(['status', 'created_at']);
            $table->index(['employee_id', 'status']);
            $table->index(['attendance_session_id', 'status'], 'attendance_corrections_session_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_correction_requests');
    }
};
