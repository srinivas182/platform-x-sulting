<?php

namespace App\Modules\Booking;

use App\Modules\Booking\Models\Booking;
use App\Modules\Settings\Settings;
use Sabre\VObject\Component\VCalendar;

/** A calendar file that Google, Outlook and Apple all open. */
final class Invite
{
    public const string UID = '@booking.platform';

    public function __construct(private Settings $settings) {}

    public function file(Booking $b, bool $forHost = false): string
    {
        $brand = $this->settings->text('brand.name');
        $cancelled = $b->status === 'cancelled';
        $link = $forHost ? route('hq.meetings') : url("/bookings/{$b->token}");
        $cal = new VCalendar(['PRODID' => "-//{$brand}//Booking//EN", 'METHOD' => $cancelled ? 'CANCEL' : 'PUBLISH']);
        $cal->add('VEVENT', [
            'UID' => $b->reference.self::UID, 'SEQUENCE' => $b->moves + ($cancelled ? 1 : 0), 'DTSTAMP' => now()->toDateTimeImmutable(), 'DTSTART' => $b->starts_at->copy()->utc()->toDateTimeImmutable(), 'DTEND' => $b->ends_at->copy()->utc()->toDateTimeImmutable(),
            'SUMMARY' => $forHost ? "Client meeting {$b->reference}" : "Call with {$brand}", 'STATUS' => $cancelled ? 'CANCELLED' : 'CONFIRMED',
            'LOCATION' => $b->mode === 'video' ? (string) $b->host->meet_url : 'Phone call', 'DESCRIPTION' => ($forHost ? 'Open it in HQ: ' : 'Change or cancel: ').$link, 'URL' => $link,
        ]);

        return $cal->serialize();
    }
}
