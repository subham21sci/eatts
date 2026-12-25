<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('code', 32)->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps(6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('departments');
    }
};
