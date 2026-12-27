<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_work_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('work_date');
            $table->text('completed_work')->nullable();
            $table->text('work_in_progress')->nullable();
            $table->text('pending_work')->nullable();
            $table->text('blockers')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 25)->default('draft');
            $table->dateTime('submitted_at', 6)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('reviewed_at', 6)->nullable();
            $table->timestamps(6);

            $table->unique(['employee_id', 'work_date'], 'daily_work_reports_employee_date_unique');
            $table->index(['status', 'work_date']);
            $table->index(['reviewed_by', 'reviewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_work_reports');
    }
};
