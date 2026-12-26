<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('project_role', 40)->default('member');
            $table->foreignId('added_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('joined_at', 6);
            $table->dateTime('removed_at', 6)->nullable();
            $table->unsignedTinyInteger('active_flag')->nullable();
            $table->timestamps(6);

            $table->unique(['project_id', 'employee_id', 'active_flag'], 'project_members_active_unique');
            $table->index(['employee_id', 'active_flag']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_members');
    }
};
