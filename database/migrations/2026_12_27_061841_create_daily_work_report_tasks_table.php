<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_work_report_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('daily_work_report_id')->constrained('daily_work_reports')->restrictOnDelete();
            $table->foreignId('task_id')->constrained('tasks')->restrictOnDelete();
            $table->text('summary')->nullable();
            $table->timestamps(6);

            $table->unique(['daily_work_report_id', 'task_id'], 'daily_report_tasks_unique');
            $table->index('task_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_work_report_tasks');
    }
};
