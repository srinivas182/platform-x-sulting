<?php

namespace App\Modules\Billing\Http;

use App\Modules\Audit\Audit;
use App\Modules\Billing\BillingMail;
use App\Modules\Billing\Invoicing;
use App\Modules\Billing\Ledger;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Papers;
use App\Modules\Billing\Sums;
use App\Modules\Crm\Models\Lead;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceController
{
    public function __construct(private Ledger $ledger) {}

    public function index(Request $request): Response
    {
        $show = $request->string('show')->value();
        $today = now('Africa/Johannesburg')->format('Y-m-d');
        $month = now('Africa/Johannesburg')->startOfMonth()->format('Y-m-d');
        $cleared = fn (string $kind): int => (int) Payment::query()->where('status', 'cleared')->where('kind', $kind)->where('received_on', '>=', $month)->sum('amount_cents');
        $owed = Invoice::query()->whereIn('state', ['issued', 'part']);

        return Inertia::render('hq/invoices', [
            'invoices' => Invoice::query()->with(['lead.person', 'lead.company'])
                ->when($show === 'overdue', fn ($q) => $q->whereIn('state', ['issued', 'part'])->where('due_on', '<', $today))->when($show === 'open', fn ($q) => $q->whereIn('state', ['issued', 'part']))
                ->when(in_array($show, ['draft', 'paid'], true), fn ($q) => $q->where('state', $show))->orderByRaw("case when state = 'draft' then 1 else 0 end")->latest('issued_on')->latest('id')->paginate(40)->withQueryString()->through($this->row(...)),
            'sums' => ['owed' => (int) (clone $owed)->sum('balance_cents') / 100, 'overdue' => (int) (clone $owed)->where('due_on', '<', $today)->sum('balance_cents') / 100, 'month' => ($cleared('payment') - $cleared('refund')) / 100],
            'proofs' => Payment::query()->with(['invoice.lead.person', 'invoice.lead.company'])->whereIn('status', ['proof', 'check'])->oldest()->get()->map(fn (Payment $p): array => ['id' => $p->id, 'invoiceId' => $p->invoice_id, 'number' => $p->invoice->number, 'client' => $p->invoice->lead->company->name ?? $p->invoice->lead->person->name, 'amount' => $p->amount_cents / 100, 'status' => $p->status, 'note' => $p->note]),
            'waiting' => DB::table('accounting_entries')->where('status', '!=', 'sent')->count(), 'states' => Invoice::STATES, 'show' => $show,
        ]);
    }

    public function show(Invoice $invoice, Invoicing $invoicing): Response
    {
        $i = $invoice->load(['lead.person', 'lead.company', 'payments', 'credits', 'proposal']);

        return Inertia::render('hq/invoice', [
            'invoice' => [...$this->row($i), 'token' => $i->token, 'lines' => array_map(fn (array $l): array => [...$l, 'each' => $l['each'] / 100], $i->lines), 'net' => $i->net_cents / 100, 'vat' => $i->vat_cents / 100, 'vatRate' => $i->vat_rate, 'billTo' => $i->bill_to, 'proposal' => $i->proposal ? ['id' => $i->proposal->id, 'reference' => $i->proposal->reference] : null, 'received' => $this->ledger->received($i) / 100, 'credited' => (int) $i->credits->sum('amount_cents') / 100, 'reminded' => $i->reminded_at?->toIso8601String(), 'email' => $i->lead->person->email],
            'payments' => $i->payments->filter(fn (Payment $p): bool => $p->status !== 'started')->values()->map(fn (Payment $p): array => ['id' => $p->id, 'kind' => $p->kind, 'method' => Payment::METHODS[$p->method], 'amount' => $p->amount_cents / 100, 'status' => $p->status, 'reference' => $p->reference, 'note' => $p->note, 'on' => $p->received_on?->format('Y-m-d'), 'by' => $p->by_name, 'proof' => $p->proof['name'] ?? null]),
            'credits' => $i->credits->map(fn (CreditNote $c): array => ['id' => $c->id, 'number' => $c->number, 'kind' => $c->kind, 'amount' => $c->amount_cents / 100, 'reason' => $c->reason, 'by' => $c->by_name, 'when' => $c->created_at->toIso8601String()]),
            'states' => Invoice::STATES, 'missing' => $invoicing->missing(),
        ]);
    }

    /** An invoice without a proposal, for example for travel or extra work. */
    public function store(Request $request, Invoicing $invoicing, Lead $lead): RedirectResponse
    {
        $d = $request->validate(['text' => 'required|string|max:200', 'amount' => 'required|numeric|min:1|max:100000000|decimal:0,2', 'cost' => 'boolean'], ['text.required' => 'Say what it is for.']);
        $net = (int) round($d['amount'] * 100);
        $rate = $invoicing->vatRate();
        $i = $invoicing->draft($lead, 'other', $d['text'], [['text' => $d['text'], 'qty' => 1, 'each' => $net]], $rate, $net, (int) round($net * $rate / 100), null, null, empty($d['cost']) ? 0 : $net);

        return to_route('hq.invoices.show', $i);
    }

    public function issue(Invoicing $invoicing, Invoice $invoice): RedirectResponse
    {
        $invoicing->issue($invoice);

        return back()->with('success', 'The invoice is on its way to the client.');
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        if ($invoice->number !== null) {
            throw ValidationException::withMessages(['invoice' => 'This invoice was sent, so it stays on record. Use a credit note.']);
        }
        Audit::record('Money', 'deleted', 'Deleted an unsent invoice for '.Sums::rand($invoice->total_cents), $invoice, money: true);
        $invoice->delete();

        return to_route('hq.invoices')->with('success', 'The unsent invoice is deleted.');
    }

    public function pay(Request $request, Invoice $invoice): RedirectResponse
    {
        $d = $request->validate(['amount' => 'required|numeric|min:0.01|max:100000000|decimal:0,2', 'on' => 'required|date_format:Y-m-d|before_or_equal:today', 'method' => ['required', Rule::in(['bank', 'other'])], 'note' => 'nullable|string|max:300'], ['on.before_or_equal' => 'Use the day the money arrived.']);
        $this->ledger->record($invoice, $d['method'], (int) round($d['amount'] * 100), Carbon::parse($d['on']), $d['note'] ?? null);

        return back()->with('success', 'Payment recorded.');
    }

    public function proof(Request $request, Payment $payment): RedirectResponse
    {
        $d = $request->validate(['yes' => 'required|boolean', 'amount' => 'required_if:yes,true|nullable|numeric|min:0.01|max:100000000|decimal:0,2', 'on' => 'required_if:yes,true|nullable|date_format:Y-m-d|before_or_equal:today', 'note' => 'nullable|required_if:yes,false|string|max:300'], ['on.before_or_equal' => 'Use the day the money arrived.', 'note.required_if' => 'Say why, so the client understands.', 'on.required_if' => 'Use the day the money arrived.']);
        if (! in_array($payment->status, ['proof', 'check'], true)) {
            throw ValidationException::withMessages(['amount' => 'Someone has already dealt with this payment.']);
        }
        if (! $d['yes']) {
            $payment->update(['status' => 'refused', 'note' => $d['note'], 'by_name' => $request->user()?->name]);
            Audit::record('Money', 'refused', 'Did not accept a proof of '.Sums::rand($payment->amount_cents), $payment, ['Reason' => ['from' => null, 'to' => $d['note']]], true);

            return back()->with('success', 'Marked as not received.');
        }
        $new = $this->ledger->clear($payment, Carbon::parse($d['on']), $request->user()->name ?? 'System', (int) round($d['amount'] * 100));

        return back()->with('success', $new ? 'Confirmed. The client is getting a receipt.' : 'This payment was already counted.');
    }

    public function refund(Request $request, Invoice $invoice): RedirectResponse
    {
        $d = $request->validate(['amount' => 'required|numeric|min:0.01|max:100000000|decimal:0,2', 'on' => 'required|date_format:Y-m-d|before_or_equal:today', 'method' => ['required', Rule::in(array_keys(Payment::METHODS))], 'reason' => 'required|string|max:300'], ['on.before_or_equal' => 'Use the day you sent it back.']);
        $this->ledger->refund($invoice, (int) round($d['amount'] * 100), Carbon::parse($d['on']), $d['method'], $d['reason']);

        return back()->with('success', 'The refund is recorded.');
    }

    public function credit(Request $request, Invoice $invoice): RedirectResponse
    {
        $d = $request->validate(['kind' => 'required|in:credit,writeoff', 'amount' => 'required|numeric|min:0.01|max:100000000|decimal:0,2', 'reason' => 'required|string|max:300']);
        $this->ledger->credit($invoice, $d['kind'] === 'writeoff' ? 'writeoff' : 'credit', (int) round($d['amount'] * 100), $d['reason']);

        return back()->with('success', $d['kind'] === 'credit' ? 'The credit note is made.' : 'The amount is written off.');
    }

    public function remind(Invoice $invoice): RedirectResponse
    {
        if ($invoice->shown() !== 'overdue' || empty($invoice->bill_to['email'])) {
            throw ValidationException::withMessages(['invoice' => 'Send a reminder only for an overdue invoice with an email address.']);
        }
        if ($invoice->reminded_at?->gt(now()->subDays(2))) {
            throw ValidationException::withMessages(['invoice' => 'A reminder went out less than two days ago.']);
        }
        $invoice->update(['reminded_at' => now()]);
        Mail::to($invoice->bill_to['email'])->queue(new BillingMail('reminder', $invoice->id));
        Audit::record('Money', 'reminded', "Sent a reminder for {$invoice->number}", $invoice, money: true);

        return back()->with('success', 'A friendly reminder is on its way.');
    }

    public function pdf(Papers $papers, Invoice $invoice): HttpResponse
    {
        return self::file($invoice, $papers);
    }

    public function proofFile(Payment $payment): StreamedResponse
    {
        abort_unless(isset($payment->proof['path']) && Storage::disk('local')->exists($payment->proof['path']), 404);

        return Storage::disk('local')->download($payment->proof['path'], $payment->proof['name'], ['Cache-Control' => 'private, no-store']);
    }

    public function accounting(): Response
    {
        return Inertia::render('hq/accounting', ['entries' => DB::table('accounting_entries')->orderByRaw("case when status = 'sent' then 1 else 0 end")->orderByDesc('id')->limit(200)->get()->map(fn ($e): array => ['id' => $e->id, 'type' => $e->type, 'on' => $e->on, 'reference' => $e->reference, 'client' => $e->client, 'vat' => $e->vat_cents / 100, 'total' => $e->total_cents / 100, 'status' => $e->status, 'problem' => $e->problem]), 'waiting' => DB::table('accounting_entries')->where('status', '!=', 'sent')->count()]);
    }

    /** Downloads what the accountant has not had yet, and marks it as handed over. */
    public function accountingFile(Request $request): StreamedResponse
    {
        $rows = DB::transaction(function () {
            $rows = DB::table('accounting_entries')->where('status', '!=', 'sent')->orderBy('on')->orderBy('id')->lockForUpdate()->get();
            DB::table('accounting_entries')->whereIn('id', $rows->pluck('id'))->update(['status' => 'sent', 'sent_at' => now(), 'updated_at' => now()]);

            return $rows;
        });
        Audit::record('Money', 'exported', "Gave {$rows->count()} entries to accounting", money: true);
        $safe = fn (mixed $v): string => preg_match('/^[=+@\t\r]/', (string) $v) ? "'{$v}" : (string) $v;

        return response()->streamDownload(function () use ($rows, $safe): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Date', 'Type', 'Reference', 'Client', 'Excluding VAT', 'VAT', 'Total'], escape: '');
            foreach ($rows as $r) {
                fputcsv($out, array_map($safe, [$r->on, ['invoice' => 'Invoice', 'payment' => 'Payment received', 'refund' => 'Refund', 'credit' => 'Credit note', 'writeoff' => 'Written off'][$r->type], $r->reference, $r->client, number_format($r->net_cents / 100, 2, '.', ''), number_format($r->vat_cents / 100, 2, '.', ''), number_format($r->total_cents / 100, 2, '.', '')]), escape: '');
            }
            fclose($out);
        }, 'accounting-'.now()->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv; charset=utf-8', 'Cache-Control' => 'private, no-store']);
    }

    public static function file(Invoice $i, Papers $papers): HttpResponse
    {
        abort_if($i->number === null, 404);

        return response($papers->invoice($i), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"{$i->number}.pdf\"", 'Cache-Control' => 'private, no-store']);
    }

    /** @return array<string, mixed> */
    private function row(Invoice $i): array
    {
        return ['id' => $i->id, 'number' => $i->number, 'label' => $i->label, 'state' => $i->shown(), 'name' => $i->lead->person->name, 'company' => $i->lead->company?->name, 'leadId' => $i->lead_id, 'total' => $i->total_cents / 100, 'balance' => $i->balance_cents / 100, 'issued' => $i->issued_on?->format('Y-m-d'), 'due' => $i->due_on?->format('Y-m-d'), 'on' => $i->send_on?->format('Y-m-d')];
    }
}
