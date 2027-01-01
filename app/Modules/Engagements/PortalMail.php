<?php

namespace App\Modules\Engagements;

use App\Modules\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/** Tells a client or partner that something is waiting behind their sign-in. */
class PortalMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $person, public string $line, public string $path) {}

    public function envelope(): Envelope
    {
        $s = app(Settings::class);

        return new Envelope(replyTo: [new Address($s->text('brand.email'), $s->text('brand.name'))], subject: $this->line);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.billing', with: ['brand' => app(Settings::class)->text('brand.name'), 'person' => Str::before($this->person, ' '), 'lines' => ["{$this->line}.", 'Sign in to see it. We keep the details out of this email to protect you.'], 'button' => 'Open my work', 'url' => url($this->path)]);
    }
}
