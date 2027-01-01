<?php

namespace App\Modules\Booking;

use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Models\Host;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Works out open times from working hours, other meetings, linked calendars, time away and public holidays. */
final class Slots
{
    public const string ZONE = 'Africa/Johannesburg';

    public const int DAYS = 21;

    /** @return Collection<int, Host> */
    public function hosts(?int $service = null, ?int $sector = null, ?string $language = null, ?string $mode = null): Collection
    {
        $fits = fn (array $list, ?int $id): bool => $id === null || $list === [] || in_array($id, $list, true);

        return Host::query()->open()->with('user')->get()->filter(fn (Host $h): bool => $fits($h->service_ids, $service)
            && ($language === null || in_array($language, $h->languages, true)) && ($mode !== 'video' || $h->meet_url !== null))
            // A sector is a preference. If nobody covers it, anyone suitable may help.
            ->pipe(fn (Collection $all): Collection => ($match = $all->filter(fn (Host $h): bool => $fits($h->sector_ids, $sector)))->isNotEmpty() ? $match : $all)->values();
    }

    /**
     * Every open start time, with who could take it.
     *
     * @param  Collection<int, Host>  $hosts
     * @return array<string, list<int>> UTC start => host ids
     */
    public function open(Collection $hosts, ?int $except = null): array
    {
        $now = CarbonImmutable::now(self::ZONE);
        $end = $now->addDays(self::DAYS)->endOfDay();
        $meetings = Booking::query()->whereIn('host_id', $hosts->pluck('id'))->where('status', 'booked')->whereBetween('starts_at', [$now->subDay()->utc(), $end->utc()])->when($except, fn ($q) => $q->whereKeyNot($except))->get()->groupBy('host_id');
        $out = [];
        foreach ($hosts as $h) {
            $busy = [];
            $perDay = [];
            foreach ($meetings[$h->id] ?? [] as $m) {
                $busy[] = [$m->starts_at->getTimestamp() - $h->gap_minutes * 60, $m->ends_at->getTimestamp() + $h->gap_minutes * 60];
                $d = $m->starts_at->copy()->timezone(self::ZONE)->format('Y-m-d');
                $perDay[$d] = ($perDay[$d] ?? 0) + 1;
            }
            foreach ($h->calendar_busy as [$from, $to]) {
                $busy[] = [(int) strtotime($from), (int) strtotime($to)];
            }
            $earliest = $now->addHours($h->notice_hours);
            for ($day = $now->startOfDay(); $day <= $end; $day = $day->addDay()) {
                $date = $day->format('Y-m-d');
                if (($perDay[$date] ?? 0) >= $h->most_a_day || Holidays::on($day) !== null || collect($h->away)->contains(fn (array $a): bool => $date >= $a['from'] && $date <= $a['to'])) {
                    continue;
                }
                foreach ($h->hours[$day->dayOfWeekIso] ?? [] as $w) {
                    $last = $day->setTimeFromTimeString($w['to'])->subMinutes(Booking::MINUTES);
                    for ($t = $day->setTimeFromTimeString($w['from']); $t <= $last; $t = $t->addMinutes(Booking::MINUTES)) {
                        $s = $t->getTimestamp();
                        $e = $s + Booking::MINUTES * 60;
                        if ($t >= $earliest && ! array_any($busy, fn (array $b): bool => $s < $b[1] && $e > $b[0])) {
                            $out[$t->utc()->format('Y-m-d\TH:i:s\Z')][] = $h->id;
                        }
                    }
                }
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * Shares meetings fairly: whoever has the fewest coming up is first.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function turn(array $ids): array
    {
        $load = Booking::query()->whereIn('host_id', $ids)->where('status', 'booked')->where('starts_at', '>', now())->groupBy('host_id')->selectRaw('host_id, count(*) as n')->pluck('n', 'host_id');
        $last = Booking::query()->whereIn('host_id', $ids)->groupBy('host_id')->selectRaw('host_id, max(id) as n')->pluck('n', 'host_id');
        usort($ids, fn (int $a, int $b): int => [$load[$a] ?? 0, $last[$a] ?? 0] <=> [$load[$b] ?? 0, $last[$b] ?? 0]);

        return $ids;
    }
}
