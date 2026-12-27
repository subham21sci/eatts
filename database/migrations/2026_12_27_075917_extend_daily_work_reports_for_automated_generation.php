<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Strictly additive extension of daily_work_reports. Existing manual reports,
     * timestamps, and UNIQUE(employee_id, work_date) remain intact.
     */
    public function up(): void
    {
        Schema::table('daily_work_reports', static function (Blueprint $table): void {
            $table->string('source_mode', 20)->default('manual')->after('work_date');
            $table->json('generated_snapshot')->nullable()->after('notes');
            $table->string('snapshot_hash', 64)->nullable()->after('generated_snapshot');
            $table->dateTime('generated_at', 6)->nullable()->after('snapshot_hash');
            $table->unsignedInteger('generation_version')->default(0)->after('generated_at');
            $table->boolean('has_incomplete_timer')->default(false)->after('generation_version');
            $table->boolean('has_pending_correction')->default(false)->after('has_incomplete_timer');
            $table->text('employee_explanation')->nullable()->after('has_pending_correction');
            $table->text('correction_request_note')->nullable()->after('employee_explanation');
            $table->text('manager_remarks')->nullable()->after('correction_request_note');
            $table->dateTime('review_started_at', 6)->nullable()->after('submitted_at');
            $table->dateTime('manager_review_started_at', 6)->nullable()->after('review_started_at');

            $table->index(['source_mode', 'work_date'], 'daily_work_reports_source_mode_work_date_index');
            $table->index(['has_incomplete_timer', 'work_date'], 'daily_work_reports_incomplete_timer_work_date_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * Note: Dropping these columns removes automated snapshots and employee
     * explanation fields if populated in production. Prefer a forward-fix migration.
     */
    public function down(): void
    {
        Schema::table('daily_work_reports', static function (Blueprint $table): void {
            $table->dropIndex('daily_work_reports_source_mode_work_date_index');
            $table->dropIndex('daily_work_reports_incomplete_timer_work_date_index');
            $table->dropColumn([
                'source_mode',
                'generated_snapshot',
                'snapshot_hash',
                'generated_at',
                'generation_version',
                'has_incomplete_timer',
                'has_pending_correction',
                'employee_explanation',
                'correction_request_note',
                'manager_remarks',
                'review_started_at',
                'manager_review_started_at',
            ]);
        });
    }
};
