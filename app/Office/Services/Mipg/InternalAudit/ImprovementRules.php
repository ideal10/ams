<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\ActionStatus;
use App\Office\Exceptions\Mipg\InternalAudit\InternalAuditException;
use App\Office\Services\Mipg\DocumentManagement\ColombianHolidays;
use Carbon\CarbonImmutable;

/**
 * The terms and the effectiveness of the improvement actions, as the
 * technical annex of the guide of Función Pública sets them.
 */
final class ImprovementRules
{
    private const int WEEKS = 52;

    /** Months a changed action may last, from the day its plan was formulated. */
    private const int CHANGED_MONTHS = 18;

    /** Business days before its end when an action no longer changes. */
    private const int CLOSED_TO_CHANGES = 30;

    /**
     * @throws InternalAuditException
     */
    public static function assertTerm(string $startsOn, string $endsOn, string $longTermReason): void
    {
        if ($endsOn < $startsOn) {
            throw new InternalAuditException('audit.dates');
        }

        if ($longTermReason === '' && $endsOn > CarbonImmutable::parse($startsOn)->addWeeks(self::WEEKS)->toDateString()) {
            throw new InternalAuditException('improvement.long_term');
        }
    }

    /**
     * @throws InternalAuditException
     */
    public static function assertChange(string $today, string $formulatedOn, string $endsOn, string $newEnd): void
    {
        if (ColombianHolidays::addBusinessDays($today, self::CLOSED_TO_CHANGES) >= $endsOn) {
            throw new InternalAuditException('improvement.too_late_to_change');
        }

        $limit = CarbonImmutable::parse($formulatedOn)->addMonthsNoOverflow(self::CHANGED_MONTHS)->toDateString();

        if ($newEnd <= $today || ($newEnd > $endsOn && $newEnd > $limit)) {
            throw new InternalAuditException('improvement.change_term', ['day' => CarbonImmutable::parse($limit)->format('d/m/Y')]);
        }
    }

    /**
     * Half is that the goal was met, and on time; the other half, that the
     * finding did not come back.
     */
    public static function effectiveness(int $goalPercent, bool $isOnTime, bool $isRecurrent): int
    {
        return (int) round(($goalPercent * 0.5 + ($isOnTime ? 50 : 0)) * 0.5 + ($isRecurrent ? 0 : 50));
    }

    public static function status(int $goalPercent, bool $isOnTime, bool $isRecurrent): ActionStatus
    {
        return match (true) {
            $isRecurrent || $goalPercent < 100 => ActionStatus::Ineffective,
            $isOnTime => ActionStatus::Effective,
            default => ActionStatus::EffectiveLate,
        };
    }
}
