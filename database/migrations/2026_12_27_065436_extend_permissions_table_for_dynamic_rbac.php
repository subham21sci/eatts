<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $tableName = (string) config('permission.table_names.permissions', 'permissions');

        Schema::table($tableName, static function (Blueprint $table): void {
            $table->string('display_name', 120)->nullable()->after('name');
            $table->text('description')->nullable()->after('display_name');
            $table->string('module', 60)->nullable()->after('description');
            $table->boolean('is_active')->default(true)->after('guard_name');
            $table->boolean('is_system')->default(false)->after('is_active');

            $table->index('module', 'permissions_module_index');
            $table->index('is_active', 'permissions_is_active_index');
            $table->index('is_system', 'permissions_is_system_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * Note: Dropping these columns discards permission metadata, module grouping,
     * and active/system flags if populated in production. Prefer a forward-fix
     * migration in production.
     */
    public function down(): void
    {
        $tableName = (string) config('permission.table_names.permissions', 'permissions');

        Schema::table($tableName, static function (Blueprint $table): void {
            $table->dropIndex('permissions_module_index');
            $table->dropIndex('permissions_is_active_index');
            $table->dropIndex('permissions_is_system_index');
            $table->dropColumn(['display_name', 'description', 'module', 'is_active', 'is_system']);
        });
    }
};
