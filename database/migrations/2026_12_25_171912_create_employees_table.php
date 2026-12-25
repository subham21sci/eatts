<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->string('employee_code', 40)->unique();
            $table->string('job_title', 120)->nullable();
            $table->string('default_work_mode', 20)->default('office');
            $table->date('joined_on')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->dateTime('deactivated_at', 6)->nullable();
            $table->timestamps(6);

            $table->index(['manager_id', 'is_active']);
            $table->index(['department_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
