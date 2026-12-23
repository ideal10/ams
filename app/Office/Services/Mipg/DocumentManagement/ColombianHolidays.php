<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use Carbon\CarbonImmutable;

/**
 * The public holidays of Colombia (Ley 51 de 1983, "Ley Emiliani") and the
 * business days they leave: Monday to Friday, without them. A holiday
 * created or moved by a later law is added here.
 */
final class ColombianHolidays
{
    /** Kept on their day. */
    private const array FIXED = ['01-01', '05-01', '07-20', '08-07', '12-08', '12-25'];

    /** Moved to the following Monday. */
    private const array MOVED = ['01-06', '03-19', '06-29', '08-15', '10-12', '11-01', '11-11'];

    /** Days from Easter: Holy Thursday, Good Friday, Ascension, Corpus Christi and Sacred Heart, the last three on their Monday. */
    private const array FROM_EASTER = [-3, -2, 43, 64, 71];

    /** @var array<int, array<string, true>> */
    private static array $years = [];

    /**
     * @return list<string> Y-m-d, in order
     */
    public static function of(int $year): array
    {
        if (! isset(self::$years[$year])) {
            $days = array_map(fn (string $day): string => "{$year}-{$day}", self::FIXED);

            foreach (self::MOVED as $day) {
                $date = CarbonImmutable::parse("{$year}-{$day}");
                $days[] = $date->addDays((8 - $date->dayOfWeekIso) % 7)->toDateString();
            }

            $easter = self::easter($year);

            foreach (self::FROM_EASTER as $offset) {
                $days[] = $easter->addDays($offset)->toDateString();
            }

            sort($days);
            self::$years[$year] = array_fill_keys($days, true);
        }

        return array_keys(self::$years[$year]);
    }

    public static function isBusinessDay(CarbonImmutable $day): bool
    {
        return $day->isWeekday() && ! in_array($day->toDateString(), self::of($day->year), true);
    }

    /**
     * The day that completes some business days after another, which is not
     * counted.
     *
     * @param  string  $day  Y-m-d
     * @return string Y-m-d
     */
    public static function addBusinessDays(string $day, int $days): string
    {
        $date = CarbonImmutable::parse($day);

        while ($days > 0) {
            $date = $date->addDay();
            $days -= self::isBusinessDay($date) ? 1 : 0;
        }

        return $date->toDateString();
    }

    /** Gregorian Easter Sunday (Meeus, Jones and Butcher). */
    private static function easter(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $sum = $h + $l - 7 * intdiv($a + 11 * $h + 22 * $l, 451) + 114;

        return CarbonImmutable::createStrict($year, intdiv($sum, 31), $sum % 31 + 1, 0);
    }
}
