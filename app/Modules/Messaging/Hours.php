<?php

namespace App\Modules\Messaging;

use App\Modules\Booking\Holidays;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * When an automatic message may go out. It keeps to the contact times in South Africa's consumer rules:
 * not on Sundays or public holidays, Saturdays 09:00 to 13:00, other days 08:00 to 20:00.
 */
final class Hours
{
    public static function open(CarbonInterface $at): bool
    {
        [$from, $to] = self::day(CarbonImmutable::instance($at)->setTimezone('Africa/Johannesburg'));

        return $from !== null && $at->gte($from) && $at->lt($to);
    }

    /** This moment if it is allowed, or the next one that is. */
    public static function next(CarbonInterface $at): CarbonImmutable
    {
        $at = CarbonImmutable::instance($at)->setTimezone('Africa/Johannesburg');
        for ($d = $at; ; $d = $d->addDay()->startOfDay()) {
            [$from, $to] = self::day($d);
            if ($from !== null && $d->lt($to)) {
                return $d->gte($from) ? $d : $from;
            }
        }
    }

    /** The same time some working days later, without weekends and public holidays. Zero means today, or the next working day. */
    public static function workday(CarbonInterface $at, int $days): CarbonImmutable
    {
        $d = CarbonImmutable::instance($at)->setTimezone('Africa/Johannesburg');
        $free = fn (CarbonImmutable $x): bool => $x->isWeekend() || Holidays::on($x) !== null;
        while ($days < 1 && $free($d)) {
            $d = $d->addDay();
        }
        for ($n = 0; $n < $days; $n++) {
            do {
                $d = $d->addDay();
            } while ($free($d));
        }

        return $d;
    }

    /** @return array{CarbonImmutable|null, CarbonImmutable} */
    private static function day(CarbonImmutable $d): array
    {
        $sat = $d->isSaturday();

        return [$d->isSunday() || Holidays::on($d) !== null ? null : $d->setTime($sat ? 9 : 8, 0), $d->setTime($sat ? 13 : 20, 0)];
    }
}
