<?php

namespace App\Modules\Booking;

use App\Modules\Booking\Models\Booking;
use App\Modules\Enquiries\Models\Enquiry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Books, moves and cancels. The database has the last word on clashes. */
final class BookMeeting
{
    public function __construct(private Slots $slots) {}

    public function book(Enquiry $enquiry, string $start, string $mode, string $language): Booking
    {
        $open = $this->slots->open($this->slots->hosts($enquiry->service_id, $enquiry->sector_id, $language, $mode));
        $made = $this->first($open[$start] ?? [], fn (int $host): Booking => Booking::create(['reference' => 'B-'.Str::upper(Str::random(6)), 'token' => Str::random(40), 'host_id' => $host, 'enquiry_id' => $enquiry->id, 'mode' => $mode, 'language' => $language, ...$this->times($start)]));
        $this->tell($made, 'booked');

        return $made;
    }

    public function move(Booking $b, string $start): void
    {
        $hosts = $this->slots->hosts($b->enquiry->service_id, $b->enquiry->sector_id, $b->language, $b->mode);
        $ids = $this->slots->open($hosts, $b->id)[$start] ?? [];
        $was = $b->host_id;
        // The same person if they are free, because they already know the case.
        $ids = in_array($was, $ids, true) ? [$was] : $ids;
        $this->first($ids, function (int $host) use ($b, $start): Booking {
            $b->update(['host_id' => $host, ...$this->times($start), 'moves' => $b->moves + 1, 'reminded_day_at' => null, 'reminded_hour_at' => null]);

            return $b;
        });
        $b->unsetRelation('host');
        $this->tell($b, 'moved');
    }

    public function cancel(Booking $b, ?string $reason): void
    {
        $b->update(['status' => 'cancelled', 'cancel_reason' => $reason]);
        $this->tell($b, 'cancelled');
    }

    /** @param 'booked'|'moved'|'cancelled' $kind */
    private function tell(Booking $b, string $kind): void
    {
        $b->loadMissing(['host.user', 'enquiry']);
        // Only once the booking is safely stored. A mail problem can never lose it.
        DB::afterCommit(function () use ($b, $kind): void {
            try {
                Mail::to($b->enquiry->email)->queue(new BookingMail($b->id, $kind));
                Mail::to($b->host->user->email)->queue(new BookingMail($b->id, 'host'));
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /** @return array{starts_at: Carbon, ends_at: Carbon} */
    private function times(string $start): array
    {
        $at = now()->parse($start)->utc();

        return ['starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(Booking::MINUTES)];
    }

    /**
     * @param  list<int>  $ids
     * @param  \Closure(int): Booking  $try
     */
    private function first(array $ids, \Closure $try): Booking
    {
        foreach ($ids ? $this->slots->turn($ids) : [] as $id) {
            try {
                return DB::transaction(fn (): Booking => $try($id));
            } catch (QueryException $e) {
                if ($e->getCode() !== '23P01') {
                    throw $e;
                }
            }
        }

        throw ValidationException::withMessages(['start' => 'Someone just took that time. Please choose another.']);
    }
}
