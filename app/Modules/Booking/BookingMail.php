<?php

namespace App\Modules\Booking;

use App\Modules\Booking\Models\Booking;
use App\Modules\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/** Every message about a meeting. The job holds only an id. */
class BookingMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @param 'booked'|'moved'|'cancelled'|'reminder'|'missed'|'host' $kind */
    public function __construct(public int $booking, public string $kind) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [15, 60, 300];
    }

    public function envelope(): Envelope
    {
        $s = app(Settings::class);
        $b = $this->find();
        $brand = $s->text('brand.name');

        return new Envelope(replyTo: [new Address($s->text('brand.email'), $brand)], subject: match ($this->kind) {
            'moved' => "Your call with {$brand} has moved to {$b->whenText()}",
            'cancelled' => "Your call with {$brand} is cancelled",
            'reminder' => "Your call with {$brand}: {$b->whenText()}",
            'missed' => 'We missed you. Choose another time?',
            'host' => $b->status === 'cancelled' ? "Meeting cancelled: {$b->whenText()}" : "Client meeting: {$b->whenText()}",
            default => "Your call with {$brand} is booked",
        });
    }

    public function content(): Content
    {
        $b = $this->find();

        return new Content(view: 'mail.booking', with: [
            'kind' => $this->kind, 'b' => $b, 'when' => $b->whenText(), 'brand' => app(Settings::class)->text('brand.name'), 'person' => Str::before($b->enquiry->name, ' '),
            'url' => $this->kind === 'host' ? route('hq.meetings') : ($this->kind === 'missed' || $this->kind === 'cancelled' ? url('/book') : url("/bookings/{$b->token}")),
        ]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        if (in_array($this->kind, ['missed', 'reminder'], true)) {
            return [];
        }
        $b = $this->find();

        return [Attachment::fromData(fn (): string => app(Invite::class)->file($b, $this->kind === 'host'), 'meeting.ics')->withMime('text/calendar')];
    }

    private function find(): Booking
    {
        return Booking::query()->with(['host.user', 'enquiry'])->findOrFail($this->booking);
    }
}
