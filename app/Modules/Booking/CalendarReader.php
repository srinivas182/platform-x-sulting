<?php

namespace App\Modules\Booking;

use App\Modules\Booking\Models\Host;
use DateTimeZone;
use Illuminate\Support\Facades\Http;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Property;
use Sabre\VObject\Property\ICalendar\DateTime;
use Sabre\VObject\Property\ICalendar\Duration;
use Sabre\VObject\Reader;
use Throwable;

/** Reads busy times from the private calendar link that Google and Outlook give every user. Titles and guests are never stored. */
final class CalendarReader
{
    /** Only these addresses are ever opened, so a link can never point at a private system. */
    public const array SITES = ['calendar.google.com', 'outlook.office365.com', 'outlook.office.com', 'outlook.live.com'];

    private const int MAX_BYTES = 8_000_000;

    public static function allowed(string $url): bool
    {
        $p = parse_url($url);

        return is_array($p) && ($p['scheme'] ?? '') === 'https' && in_array(strtolower($p['host'] ?? ''), self::SITES, true) && ! isset($p['port']) && ! isset($p['user']);
    }

    public function read(Host $host): bool
    {
        if ($host->calendar_url === null) {
            return true;
        }
        try {
            if (! self::allowed($host->calendar_url)) {
                throw new \RuntimeException('not allowed');
            }
            $r = Http::timeout(15)->withoutRedirecting()->get($host->calendar_url);
            if (! $r->ok() || strlen($r->body()) > self::MAX_BYTES) {
                throw new \RuntimeException('status '.$r->status());
            }
            $host->update(['calendar_busy' => $this->busy($r->body()), 'calendar_read_at' => now(), 'calendar_problem' => null]);

            return true;
        } catch (Throwable $e) {
            report($e);
            $host->update(['calendar_problem' => 'We could not read this calendar. Copy the private link again.']);

            return false;
        }
    }

    /** @return list<array{0: string, 1: string}> */
    public function busy(string $ics): array
    {
        $zone = new DateTimeZone(Slots::ZONE);
        $cal = Reader::read($ics, Reader::OPTION_FORGIVING);
        if (! $cal instanceof VCalendar) {
            throw new \RuntimeException('not a calendar');
        }
        $from = now()->subDay()->toDateTimeImmutable();
        $to = now()->addDays(Slots::DAYS + 2)->toDateTimeImmutable();
        $times = [];
        foreach ($cal->expand($from, $to, $zone)->select('VEVENT') as $e) {
            if (! $e instanceof VEvent || $this->text($e, 'TRANSP') === 'TRANSPARENT' || $this->text($e, 'STATUS') === 'CANCELLED' || str_ends_with($this->text($e, 'UID'), strtoupper(Invite::UID))) {
                continue;
            }
            $first = $e->select('DTSTART')[0] ?? null;
            if (! $first instanceof DateTime) {
                continue;
            }
            $start = $first->getDateTime($zone);
            $last = $e->select('DTEND')[0] ?? null;
            $length = $e->select('DURATION')[0] ?? null;
            $end = match (true) {
                $last instanceof DateTime => $last->getDateTime($zone),
                $length instanceof Duration => $start->add($length->getDateInterval()),
                default => $first->hasTime() ? $start : $start->modify('+1 day'),
            };
            if ($end > $start) {
                $times[] = [$start->getTimestamp(), $end->getTimestamp()];
            }
        }
        sort($times);
        $merged = [];
        foreach ($times as [$a, $b]) {
            $n = count($merged) - 1;
            if ($n >= 0 && $a <= $merged[$n][1]) {
                $merged[$n][1] = max($merged[$n][1], $b);
            } else {
                $merged[] = [$a, $b];
            }
        }

        return array_map(fn (array $m): array => [gmdate('Y-m-d\TH:i:s\Z', $m[0]), gmdate('Y-m-d\TH:i:s\Z', $m[1])], $merged);
    }

    /** @param VEvent<int, mixed> $e */
    private function text(VEvent $e, string $name): string
    {
        $p = $e->select($name)[0] ?? null;

        return $p instanceof Property ? strtoupper((string) $p) : '';
    }
}
