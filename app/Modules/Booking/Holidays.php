<?php

namespace App\Modules\Booking;

use Carbon\CarbonImmutable;

/** South African public holidays, worked out from the Public Holidays Act. A holiday on a Sunday moves to Monday. */
final class Holidays
{
    /** @var array<int, array<string, string>> */
    private static array $years = [];

    public static function on(CarbonImmutable $day): ?string
    {
        return self::year($day->year)[$day->format('Y-m-d')] ?? null;
    }

    /** @return array<string, string> */
    public static function year(int $y): array
    {
        if (isset(self::$years[$y])) {
            return self::$years[$y];
        }
        $easter = self::easter($y);
        $days = [$easter->subDays(2)->format('Y-m-d') => 'Good Friday', $easter->addDay()->format('Y-m-d') => 'Family Day'];
        foreach (['01-01' => 'New Year’s Day', '03-21' => 'Human Rights Day', '04-27' => 'Freedom Day', '05-01' => 'Workers’ Day', '06-16' => 'Youth Day', '08-09' => 'National Women’s Day', '09-24' => 'Heritage Day', '12-16' => 'Day of Reconciliation', '12-25' => 'Christmas Day', '12-26' => 'Day of Goodwill'] as $date => $name) {
            $d = CarbonImmutable::parse("{$y}-{$date}");
            $days[$d->format('Y-m-d')] = $name;
            if ($d->isSunday()) {
                $days[$d->addDay()->format('Y-m-d')] ??= $name;
            }
        }

        return self::$years[$y] = $days;
    }

    /** The anonymous Gregorian method. */
    private static function easter(int $y): CarbonImmutable
    {
        $a = $y % 19;
        $b = intdiv($y, 100);
        $c = $y % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $n = $h + $l - 7 * $m + 114;

        return CarbonImmutable::create($y, intdiv($n, 31), $n % 31 + 1);
    }
}
