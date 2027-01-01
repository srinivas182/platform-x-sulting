<?php

namespace App\Modules\Health;

use App\Modules\Settings\Settings;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Not queued, because the queue may be the thing that stopped. */
class HealthMail extends Mailable
{
    /** @param list<string> $problems */
    public function __construct(public array $problems) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: count($this->problems) === 1 ? 'The platform needs attention' : count($this->problems).' things need attention');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.billing', with: ['brand' => app(Settings::class)->text('brand.name'), 'person' => 'there', 'lines' => [...$this->problems, 'We tell you once, and again after 12 hours if it is still wrong.'], 'button' => 'Open health', 'url' => url('/hq/health')]);
    }
}
