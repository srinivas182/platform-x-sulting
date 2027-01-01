<?php

namespace App\Modules\Billing;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Messages to clients about proposals and invoices. The job holds only ids. */
class BillingMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @param 'proposal'|'reply'|'signed'|'invoice'|'receipt'|'reminder' $kind */
    public function __construct(public string $kind, public int $id, public ?int $payment = null) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [15, 60, 300];
    }

    public function envelope(): Envelope
    {
        $s = app(Settings::class);
        $brand = $s->text('brand.name');
        $i = $this->invoice();

        return new Envelope(replyTo: [new Address($s->text('brand.email'), $brand)], subject: match ($this->kind) {
            'proposal' => "Your proposal from {$brand}", 'reply' => 'We replied about your proposal', 'signed' => 'Your signed agreement',
            'receipt' => "Thank you. We received your payment for {$i?->number}", 'reminder' => "A reminder about {$i?->number}", default => "Invoice {$i?->number} from {$brand}",
        });
    }

    public function content(): Content
    {
        $p = $this->proposal();
        $i = $this->invoice();
        $person = $p ? $p->lead->person->name : ($i->bill_to['name'] ?? 'there');
        [$lines, $button, $url] = match ($this->kind) {
            'proposal' => [["Here is the proposal we spoke about: {$p?->title}.", 'You can read it, ask a question or accept it online. It is valid until '.$p?->valid_until?->format('j F Y').'.'], 'Read the proposal', url("/proposals/{$p?->token}")],
            'reply' => [['We have answered your question about the proposal.'], 'Read the answer', url("/proposals/{$p?->token}")],
            'signed' => [['Thank you. Your signed copy is attached.', 'We will be in touch about the first step.'], 'See the agreement', url("/proposals/{$p?->token}")],
            'receipt' => [['We received '.Sums::exact((int) Payment::query()->whereKey($this->payment)->value('amount_cents'))." for {$i?->number}.", $i && $i->balance_cents > 0 ? 'Still to pay: '.Sums::exact($i->balance_cents).'.' : 'This invoice is fully paid.'], 'See the invoice', url("/invoices/{$i?->token}")],
            'reminder' => [["Invoice {$i?->number} was due on {$i?->due_on?->format('j F Y')}. ".Sums::exact((int) $i?->balance_cents).' is still to pay.', 'If you have paid already, thank you. You can send us the proof on the invoice page. If something is wrong, reply to this email.'], 'Open the invoice', url("/invoices/{$i?->token}")],
            default => [["Invoice {$i?->number} is attached: ".Sums::exact((int) $i?->total_cents).", due on {$i?->due_on?->format('j F Y')}."], 'See and pay the invoice', url("/invoices/{$i?->token}")],
        };

        return new Content(view: 'mail.billing', with: ['brand' => app(Settings::class)->text('brand.name'), 'person' => Str::before($person, ' '), 'lines' => $lines, 'button' => $button, 'url' => $url]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $p = $this->proposal();
        if ($this->kind === 'signed' && $p?->signed_path) {
            return [Attachment::fromData(fn (): string => (string) Storage::disk('local')->get($p->signed_path), "{$p->reference}-signed.pdf")->withMime('application/pdf')];
        }
        $i = $this->invoice();

        return $i && in_array($this->kind, ['invoice', 'reminder'], true) ? [Attachment::fromData(fn (): string => app(Papers::class)->invoice($i), "{$i->number}.pdf")->withMime('application/pdf')] : [];
    }

    private function proposal(): ?Proposal
    {
        return in_array($this->kind, ['proposal', 'reply', 'signed'], true) ? Proposal::query()->with('lead.person')->findOrFail($this->id) : null;
    }

    private function invoice(): ?Invoice
    {
        return in_array($this->kind, ['proposal', 'reply', 'signed'], true) ? null : Invoice::query()->findOrFail($this->id);
    }
}
