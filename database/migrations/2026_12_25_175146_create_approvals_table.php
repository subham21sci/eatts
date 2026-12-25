<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approvals', function (Blueprint $table): void {
            $table->id();
            $table->string('approvable_type', 150);
            $table->unsignedBigInteger('approvable_id');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('pending');
            $table->text('decision_note')->nullable();
            $table->dateTime('decided_at', 6)->nullable();
            $table->timestamps(6);

            $table->index(['approvable_type', 'approvable_id']);
            $table->index(['status', 'created_at']);
            $table->index(['decided_by', 'decided_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approvals');
    }
};
