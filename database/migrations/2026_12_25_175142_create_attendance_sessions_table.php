<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('work_date');
            $table->string('work_mode', 20);
            $table->string('status', 20);
            $table->dateTime('clocked_in_at', 6);
            $table->dateTime('clocked_out_at', 6)->nullable();
            $table->unsignedInteger('total_break_seconds')->default(0);
            $table->unsignedInteger('net_work_seconds')->default(0);
            $table->unsignedTinyInteger('active_flag')->nullable();
            $table->timestamps(6);

            $table->unique(['employee_id', 'active_flag'], 'attendance_sessions_employee_active_unique');
            $table->index(['employee_id', 'work_date']);
            $table->index(['work_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_sessions');
    }
};
