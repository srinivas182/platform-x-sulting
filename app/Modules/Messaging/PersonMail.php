<?php

namespace App\Modules\Messaging;

use App\Modules\Messaging\Models\Outbox;
use App\Modules\Settings\Settings;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/** A campaign or workflow email to one person, in the house style, with a way to stop. */
class PersonMail extends Mailable
{
    /** @param array{subject: string, paragraphs: list<string>, button: string|null, url: string|null, why: string|null, stop: string|null} $m */
    public function __construct(public array $m) {}

    public static function of(Outbox $o): self
    {
        $p = $o->person;
        $words = app(Words::class);
        $c = $o->content;
        $marketing = $o->kind === 'marketing';

        return new self([
            'subject' => $words->fill((string) ($c['subject'] ?? ''), $p), 'paragraphs' => $words->paragraphs((string) ($c['body'] ?? ''), $p),
            'button' => $c['button'] ?? null, 'url' => empty($c['link']) ? null : url("/go/{$o->token}"),
            'why' => $marketing ? 'You get this because you agreed to tips and news by email.' : 'You get this because you asked us for help.',
            'stop' => $marketing ? url("/stop/{$o->token}") : null,
        ]);
    }

    public function envelope(): Envelope
    {
        $s = app(Settings::class);

        return new Envelope(replyTo: [new Address($s->text('brand.email'), $s->text('brand.name'))], subject: $this->m['subject']);
    }

    public function headers(): Headers
    {
        // Gmail and others show their own stop button when these two are present.
        return new Headers(text: $this->m['stop'] ? ['List-Unsubscribe' => "<{$this->m['stop']}>", 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'] : []);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.person', text: 'mail.person-text', with: $this->data());
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        $s = app(Settings::class);

        return ['m' => $this->m, 'brand' => $s->text('brand.name'), 'legal' => $s->text('billing.legal_name') ?: $s->text('brand.name'), 'address' => str_replace("\n", ', ', $s->text('billing.address'))];
    }
}
