<?php

namespace App\Modules\Privacy;

use App\Modules\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

class PrivacyMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /** @param 'confirm'|'ready'|'done'|'refused' $what */
    public function __construct(public string $person, public string $reference, public string $token, public string $what) {}

    public function envelope(): Envelope
    {
        $s = app(Settings::class);

        return new Envelope(replyTo: [new Address($s->text('brand.email'), $s->text('brand.name'))], subject: match ($this->what) {
            'confirm' => 'Please confirm your privacy request', 'ready' => 'Your information is ready', 'done' => 'Your privacy request is done', 'refused' => 'About your privacy request',
        });
    }

    public function content(): Content
    {
        $lines = match ($this->what) {
            'confirm' => ["Someone asked us about the information we hold for this address. The reference is {$this->reference}.", 'If it was you, open the page below and confirm. If it was not, do nothing.'],
            'ready' => ["We put together what we hold about you. The reference is {$this->reference}.", 'You can download it for seven days. Do not forward this email, because the link is private.'],
            'done' => ["We finished your request. The reference is {$this->reference}.", 'The page below says what we did.'],
            'refused' => ["We could not do everything you asked. The reference is {$this->reference}.", 'The page below gives the reason. You may also complain to the Information Regulator.'],
        };

        return new Content(view: 'mail.billing', with: ['brand' => app(Settings::class)->text('brand.name'), 'person' => Str::before($this->person, ' '), 'lines' => $lines, 'button' => $this->what === 'confirm' ? 'Confirm my request' : 'Open my request', 'url' => url("/privacy-request/{$this->token}")]);
    }
}
