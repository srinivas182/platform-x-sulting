<?php

namespace App\Modules\Billing\Http;

use App\Modules\Billing\ConfirmPayment;
use App\Modules\Billing\Ledger;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Billing\Models\ProposalComment;
use App\Modules\Billing\Papers;
use App\Modules\Billing\Paystack;
use App\Modules\Billing\Signing;
use App\Modules\Billing\StaffNotice;
use App\Modules\Crm\Models\Activity;
use App\Modules\Files\Clean;
use App\Modules\Settings\Settings;
use App\Modules\Website\SiteData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as Answer;
use Throwable;

/** What a client sees by private link: their proposal and their invoice. */
class ClientBillingController
{
    public function __construct(private SiteData $site) {}

    public function proposal(string $token): Response
    {
        $p = $this->find($token);
        $live = in_array($p->status, ['sent', 'accepted', 'declined', 'expired'], true);
        $status = $p->status === 'sent' && $p->isExpired() ? 'expired' : ($live ? $p->status : 'changing');
        if ($live && ! auth()->check()) {
            if ($p->opened_at === null) {
                Activity::log($p->lead, 'proposal', "The client opened {$p->reference}", ['by_name' => $p->lead->person->name, 'file' => ['href' => "/hq/proposals/{$p->id}", 'label' => 'Open the proposal']]);
            }
            Proposal::query()->whereKey($p->id)->toBase()->update(['opens' => $p->opens + 1, 'opened_at' => $p->opened_at ?? now()]);
        }

        return Inertia::render('site/proposal', [
            'proposal' => ['token' => $p->token, 'reference' => $p->reference, 'status' => $status, 'title' => $p->title, 'for' => $p->lead->company->name ?? $p->lead->person->name] + ($live ? [
                'content' => [...$p->content, 'lines' => array_map(fn (array $l): array => ['text' => $l['text'], 'qty' => $l['qty'], 'each' => $l['each'] / 100], $p->content['lines'])], 'terms' => $p->terms, 'discount' => $p->discount, 'vatRate' => $p->vat_rate, 'hash' => $p->fingerprint(),
                'sums' => ['subtotal' => $p->subtotal_cents / 100, 'discount' => $p->discount_cents / 100, 'vat' => $p->vat_cents / 100, 'total' => $p->total_cents / 100], 'until' => $p->valid_until?->format('Y-m-d'), 'from' => ['name' => $p->author->name, 'job' => $p->author->job_title],
                'signature' => $p->signature ? ['name' => $p->signature['name'], 'role' => $p->signature['role'], 'at' => $p->signature['at']] : null,
            ] : []),
            'comments' => $p->comments->map(fn (ProposalComment $c): array => ['id' => $c->id, 'mine' => $c->from_client, 'name' => $c->name, 'body' => $c->body, 'when' => $c->created_at->toIso8601String()]),
            'invoice' => $p->status === 'accepted' ? $p->invoices()->whereIn('state', ['issued', 'part'])->value('token') : null,
            'meta' => $this->site->meta($p->title, 'A private proposal.', "/proposals/{$token}", false),
        ]);
    }

    public function accept(Request $request, Signing $signing, string $token): RedirectResponse
    {
        $d = $request->validate(['name' => 'required|string|min:3|max:120', 'role' => 'required|string|max:120', 'agree' => 'accepted', 'hash' => 'required|string|size:64'], ['name.required' => 'Type your full name.', 'name.min' => 'Type your full name.', 'role.required' => 'Add your job title.', 'agree.accepted' => 'Tick this to accept.']);
        $signing->accept($this->find($token), $d['hash'], $d['name'], $d['role'], (string) $request->ip(), (string) $request->userAgent());

        return back()->with('success', 'Thank you. Your agreement is signed.');
    }

    public function decline(Request $request, string $token): RedirectResponse
    {
        $d = $request->validate(['reason' => 'nullable|string|max:500']);
        $p = $this->find($token);
        if ($p->status === 'sent') {
            $p->update(['status' => 'declined', 'declined_reason' => $d['reason'] ?? null]);
            Activity::log($p->lead, 'proposal', "The client declined {$p->reference}".(isset($d['reason']) ? ". {$d['reason']}" : ''), ['by_name' => $p->lead->person->name, 'file' => ['href' => "/hq/proposals/{$p->id}", 'label' => 'Open the proposal']]);
            $this->tell($p, "{$p->reference} was declined");
        }

        return back()->with('success', 'Thank you for telling us.');
    }

    public function comment(Request $request, string $token): RedirectResponse
    {
        $d = $request->validate(['body' => 'required|string|max:3000'], ['body.required' => 'Write your question first.']);
        $p = $this->find($token);
        $p->comments()->create(['from_client' => true, 'name' => $p->lead->person->name, 'body' => $d['body'], 'created_at' => now()]);
        Activity::log($p->lead, 'proposal', "Asked about {$p->reference}: ".Str::limit($d['body'], 200), ['by_name' => $p->lead->person->name, 'file' => ['href' => "/hq/proposals/{$p->id}", 'label' => 'Answer it']]);
        $this->tell($p, "A client asked about {$p->reference}");

        return back()->with('success', 'Your question is with us. We will answer here and by email.');
    }

    public function proposalPdf(Papers $papers, string $token): HttpResponse
    {
        $p = $this->find($token);
        abort_unless(in_array($p->status, ['sent', 'accepted', 'declined', 'expired'], true), 404);

        return ProposalController::file($p, $papers);
    }

    public function invoice(Paystack $paystack, Ledger $ledger, string $token): Response
    {
        $i = $this->bill($token);

        return Inertia::render('site/invoice', [
            'invoice' => ['token' => $i->token, 'number' => $i->number, 'state' => $i->shown(), 'label' => $i->label, 'lines' => array_map(fn (array $l): array => ['text' => $l['text'], 'qty' => $l['qty'], 'each' => $l['each'] / 100], $i->lines), 'net' => $i->net_cents / 100, 'vat' => $i->vat_cents / 100, 'vatRate' => $i->vat_rate, 'total' => $i->total_cents / 100, 'received' => $ledger->received($i) / 100, 'credited' => (int) $i->credits()->sum('amount_cents') / 100, 'balance' => $i->balance_cents / 100, 'issued' => $i->issued_on?->format('Y-m-d'), 'due' => $i->due_on?->format('Y-m-d'), 'seller' => $i->seller, 'billTo' => $i->bill_to],
            'checking' => $i->payments()->whereIn('status', ['proof', 'check'])->exists(), 'online' => $paystack->on() && ! empty($i->bill_to['email']), 'refused' => $i->payments()->where('status', 'refused')->latest('id')->value('note'),
            'meta' => $this->site->meta("Invoice {$i->number}", 'A private invoice.', "/invoices/{$token}", false),
        ]);
    }

    public function pay(Paystack $paystack, string $token): Answer
    {
        $i = $this->bill($token);
        if ($i->balance_cents <= 0 || ! in_array($i->state, ['issued', 'part'], true)) {
            throw ValidationException::withMessages(['pay' => 'There is nothing left to pay on this invoice.']);
        }

        return Inertia::location($paystack->start($i));
    }

    /** Paystack sends the client back here. The address proves nothing, so we ask Paystack. */
    public function back(Request $request, Paystack $paystack, Ledger $ledger, string $token): RedirectResponse
    {
        $i = $this->bill($token);
        $reference = $request->string('reference')->value();
        $to = redirect("/invoices/{$token}");
        if (! $i->payments()->where('reference', $reference)->exists()) {
            return $to;
        }
        try {
            $result = $paystack->confirm($reference, $ledger);
        } catch (Throwable $e) {
            report($e);
            ConfirmPayment::dispatch($reference)->delay(30);
            $result = 'waiting';
        }

        return match ($result) {
            'cleared' => $to->with('success', 'Thank you. Your payment is in.'),
            'failed' => $to->with('error', 'The payment did not go through. No money was counted. You can try again.'),
            default => $to->with('success', 'We are checking your payment. This page updates when it is in.'),
        };
    }

    public function proof(Request $request, string $token): RedirectResponse
    {
        $i = $this->bill($token);
        $request->validate(['file' => ['required', 'file', 'max:8192', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', new Clean], 'amount' => 'required|numeric|min:1|max:100000000|decimal:0,2'], ['file.required' => 'Choose a file.', 'file.max' => 'Keep files under 8 MB.', 'file.mimes' => 'Use a PDF or a picture.', 'file.extensions' => 'Use a PDF or a picture.', 'file.old' => 'Use a PDF or a photo under 8 MB.', 'amount.required' => 'How much did you pay?']);
        if ($i->payments()->whereIn('status', ['proof', 'check'])->count() >= 5) {
            throw ValidationException::withMessages(['file' => 'We already have several proofs for this invoice. Please give us time to check them.']);
        }
        $file = $request->file('file');
        abort_if(! $file instanceof UploadedFile, 422);
        $name = Str::limit((string) preg_replace('/[^\pL\pN ._()-]/u', '', $file->getClientOriginalName()), 100, '');
        Payment::create(['invoice_id' => $i->id, 'method' => 'bank', 'amount_cents' => (int) round($request->float('amount') * 100), 'reference' => "{$i->number}-".Str::upper(Str::random(8)), 'status' => 'proof', 'proof' => ['path' => $file->store("proofs/{$i->id}", 'local'), 'name' => $name]]);
        $i->load('proposal.author');
        rescue(fn () => Mail::to($i->proposal->author->email ?? $i->seller['email'] ?? app(Settings::class)->text('brand.email'))->queue(new StaffNotice("Proof of payment for {$i->number}", "/hq/invoices/{$i->id}")));

        return back()->with('success', 'Thank you. We will check it against our bank account.');
    }

    public function invoicePdf(Papers $papers, string $token): HttpResponse
    {
        return InvoiceController::file($this->bill($token), $papers);
    }

    /** Paystack's notice. It only tells us to go and look. */
    public function notice(Request $request, Paystack $paystack): HttpResponse
    {
        if (! $paystack->genuine($request->getContent(), $request->header('Paystack-Signature'), $request->header('X-Paystack-Signature'))) {
            return response('', 401);
        }
        $reference = $request->input('data.reference');
        if ($request->input('event') === 'charge.success' && is_string($reference)) {
            ConfirmPayment::dispatch($reference);
        }

        return response('', 200);
    }

    private function tell(Proposal $p, string $line): void
    {
        rescue(fn () => Mail::to($p->author->email)->queue(new StaffNotice($line, "/hq/proposals/{$p->id}")));
    }

    private function find(string $token): Proposal
    {
        return Proposal::query()->with(['lead.person', 'lead.company', 'author', 'comments'])->where('token', $token)->firstOrFail();
    }

    private function bill(string $token): Invoice
    {
        return Invoice::query()->whereNotNull('number')->where('token', $token)->firstOrFail();
    }
}
