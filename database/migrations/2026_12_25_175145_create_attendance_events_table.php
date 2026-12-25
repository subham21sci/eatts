<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attendance_session_id')->constrained('attendance_sessions')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('event_type', 40);
            $table->string('source', 20);
            $table->dateTime('occurred_at', 6);
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('correction_request_id')->nullable()->constrained('attendance_correction_requests')->restrictOnDelete();
            $table->json('metadata')->nullable();
            $table->dateTime('created_at', 6);

            $table->index(['attendance_session_id', 'occurred_at']);
            $table->index(['employee_id', 'occurred_at']);
            $table->index(['actor_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_events');
    }
};
