<?php

namespace App\Modules\Crm;

use App\Modules\Booking\Holidays;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Counts working minutes: Monday to Friday, 08:00 to 17:00 in South Africa, without public holidays. */
final class WorkingTime
{
    public static function minutes(CarbonInterface $from, CarbonInterface $to): int
    {
        $a = CarbonImmutable::instance($from)->setTimezone('Africa/Johannesburg');
        $b = CarbonImmutable::instance($to)->setTimezone('Africa/Johannesburg');
        $sum = 0;
        for ($d = $a->startOfDay(); $d <= $b; $d = $d->addDay()) {
            if ($d->isWeekend() || Holidays::on($d) !== null) {
                continue;
            }
            $start = max($a->getTimestamp(), $d->setTime(8, 0)->getTimestamp());
            $end = min($b->getTimestamp(), $d->setTime(17, 0)->getTimestamp());
            $sum += max(0, $end - $start);
        }

        return intdiv($sum, 60);
    }
}
