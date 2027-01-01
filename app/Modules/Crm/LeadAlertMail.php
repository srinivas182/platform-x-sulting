<?php

namespace App\Modules\Crm;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Says that someone is waiting. Names and details stay in HQ. */
class LeadAlertMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $lead, public string $reference, public bool $late) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->late ? "Still waiting for a reply: hot lead {$this->reference}" : "A hot lead is waiting: {$this->reference}");
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>'.($this->late ? 'Nobody has replied to this lead after four working hours.' : 'This lead has waited for one working hour.').'</p><p><a href="'.e(route('hq.leads.show', $this->lead)).'">Open the lead in HQ</a></p>');
    }
}
