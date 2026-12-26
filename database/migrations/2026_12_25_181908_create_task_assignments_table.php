<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('assigned_at', 6);
            $table->dateTime('unassigned_at', 6)->nullable();
            $table->unsignedTinyInteger('active_flag')->nullable();
            $table->timestamps(6);

            $table->unique(['task_id', 'employee_id', 'active_flag'], 'task_assignments_active_unique');
            $table->index(['employee_id', 'active_flag']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_assignments');
    }
};
