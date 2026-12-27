<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_time_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_time_session_id')->constrained('task_time_sessions')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('task_id')->constrained('tasks')->restrictOnDelete();
            $table->string('event_type', 30);
            $table->dateTime('occurred_at', 6);
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->json('metadata')->nullable();
            $table->dateTime('created_at', 6);

            $table->index(['task_time_session_id', 'occurred_at']);
            $table->index(['employee_id', 'occurred_at']);
            $table->index(['task_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_time_events');
    }
};
