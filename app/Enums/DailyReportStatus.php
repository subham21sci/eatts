<?php

declare(strict_types=1);

namespace App\Enums;

enum DailyReportStatus: string
{
    case Draft = 'draft';
    case Generated = 'generated';
    case UnderEmployeeReview = 'under_employee_review';
    case Submitted = 'submitted';
    case UnderManagerReview = 'under_manager_review';
    case Approved = 'approved';
    case ClarificationRequested = 'clarification_requested';
    case ChangesRequested = 'changes_requested';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft (Legacy)',
            self::Generated => 'Generated',
            self::UnderEmployeeReview => 'Under Employee Review',
            self::Submitted => 'Submitted',
            self::UnderManagerReview => 'Under Manager Review',
            self::Approved => 'Approved',
            self::ClarificationRequested => 'Clarification Requested',
            self::ChangesRequested => 'Changes Requested',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
