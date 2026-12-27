<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_time_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('task_id')->constrained('tasks')->restrictOnDelete();
            $table->date('work_date');
            $table->string('status', 20);
            $table->dateTime('started_at', 6);
            $table->dateTime('ended_at', 6)->nullable();
            $table->unsignedInteger('accumulated_seconds')->default(0);
            $table->dateTime('current_segment_started_at', 6)->nullable();
            $table->unsignedInteger('total_duration_seconds')->default(0);
            $table->unsignedTinyInteger('active_flag')->nullable();
            $table->timestamps(6);

            $table->unique(['employee_id', 'active_flag'], 'task_time_sessions_employee_active_unique');
            $table->index(['employee_id', 'work_date']);
            $table->index(['employee_id', 'started_at']);
            $table->index(['task_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_time_sessions');
    }
};
