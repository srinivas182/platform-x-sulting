<?php

namespace App\Modules\Identity;

use App\Modules\Identity\Services\InvitePerson;
use App\Modules\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The link is a secret, so the queued job is encrypted. */
class InvitationMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public string $person, public string $from_name, public string $url, public Role $role = Role::Sales) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->from_name} invited you to ".app(Settings::class)->text('brand.name'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.invitation', with: ['brand' => app(Settings::class)->text('brand.name'), 'days' => InvitePerson::DAYS]);
    }
}
