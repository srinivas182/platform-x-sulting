<?php

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Billing\Events\MoneyCleared;
use App\Modules\Billing\Events\MoneyReturned;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Crm\Models\Activity;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The only place where money is recorded. Every entry locks its invoice first, so two people or two notices can never count the same money twice. */
final class Ledger
{
    /** Marks money as received. Returns false if it was already counted. */
    public function clear(Payment $p, CarbonInterface $on, string $by, ?int $cents = null): bool
    {
        return DB::transaction(function () use ($p, $on, $by, $cents): bool {
            $invoice = Invoice::query()->whereKey($p->invoice_id)->lockForUpdate()->firstOrFail();
            $now = Payment::query()->whereKey($p->id)->lockForUpdate()->firstOrFail();
            if ($now->cleared_at !== null) {
                return false;
            }
            if ($invoice->number === null) {
                throw ValidationException::withMessages(['amount' => 'Send the invoice before you record a payment.']);
            }
            $now->update(['status' => 'cleared', 'cleared_at' => now(), 'received_on' => $on->format('Y-m-d'), 'by_name' => $by, 'amount_cents' => $cents ?? $now->amount_cents]);
            $this->settle($invoice);
            $this->entry('payment', $now->id, $on, $now->reference, $invoice, 0, $now->amount_cents);
            $money = Sums::rand($now->amount_cents);
            Activity::log($invoice->lead, 'payment', "{$money} received for {$invoice->number}", ['by_name' => $by, 'file' => ['href' => "/hq/invoices/{$invoice->id}", 'label' => 'Open the invoice']]);
            Audit::record('Money', 'received', "{$money} received for {$invoice->number}, by ".mb_strtolower(Payment::METHODS[$now->method]), $now, money: true);
            DB::afterCommit(function () use ($now, $invoice): void {
                event(new MoneyCleared($now->id));
                // Someone we know only by phone gets no email.
                if ($to = $invoice->bill_to['email'] ?? null) {
                    rescue(fn () => Mail::to($to)->queue(new BillingMail('receipt', $invoice->id, $now->id)));
                }
            });

            return true;
        });
    }

    public function record(Invoice $invoice, string $method, int $cents, CarbonInterface $on, ?string $note): Payment
    {
        $p = Payment::create(['invoice_id' => $invoice->id, 'method' => $method, 'amount_cents' => $cents, 'reference' => ($invoice->number ?? 'INV').'-'.Str::upper(Str::random(8)), 'status' => 'proof', 'note' => $note]);
        $this->clear($p, $on, $this->who());

        return $p;
    }

    /** Records money that has already been sent back. It never sends money itself. */
    public function refund(Invoice $invoice, int $cents, CarbonInterface $on, string $method, string $reason): void
    {
        DB::transaction(function () use ($invoice, $cents, $on, $method, $reason): void {
            $i = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($cents > $this->received($i)) {
                throw ValidationException::withMessages(['amount' => 'You cannot return more than the client has paid. That is '.Sums::rand($this->received($i)).'.']);
            }
            $p = Payment::create(['invoice_id' => $i->id, 'kind' => 'refund', 'method' => $method, 'amount_cents' => $cents, 'reference' => "{$i->number}-R-".Str::upper(Str::random(8)), 'status' => 'cleared', 'note' => $reason, 'received_on' => $on->format('Y-m-d'), 'by_name' => $this->who(), 'cleared_at' => now()]);
            $this->settle($i);
            $this->entry('refund', $p->id, $on, $p->reference, $i, 0, -$cents);
            Activity::log($i->lead, 'payment', Sums::rand($cents)." returned for {$i->number}. {$reason}", ['file' => ['href' => "/hq/invoices/{$i->id}", 'label' => 'Open the invoice']]);
            Audit::record('Money', 'refunded', 'Recorded '.Sums::rand($cents)." returned for {$i->number}", $p, ['Reason' => ['from' => null, 'to' => $reason]], true);
            DB::afterCommit(fn () => event(new MoneyReturned($p->id)));
        });
    }

    /** @param 'credit'|'writeoff' $kind */
    public function credit(Invoice $invoice, string $kind, int $cents, string $reason): void
    {
        DB::transaction(function () use ($invoice, $kind, $cents, $reason): void {
            $i = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $credited = (int) $i->credits()->sum('amount_cents');
            $most = $kind === 'writeoff' ? max(0, $i->balance_cents) : $i->total_cents - $credited;
            if ($i->number === null || $cents > $most) {
                throw ValidationException::withMessages(['amount' => $i->number === null ? 'This invoice has not been sent yet. Change or delete it instead.' : 'The most you can enter is '.Sums::rand($most).'.']);
            }
            $vat = $i->total_cents > 0 ? (int) round($cents * $i->vat_cents / $i->total_cents) : 0;
            $c = CreditNote::create(['number' => $this->number('credit', 'CN'), 'invoice_id' => $i->id, 'kind' => $kind, 'amount_cents' => $cents, 'vat_cents' => $vat, 'reason' => $reason, 'by_name' => $this->who(), 'created_at' => now()]);
            $this->settle($i);
            $this->entry($kind, $c->id, now(), $c->number, $i, -$vat, -$cents);
            $word = $kind === 'writeoff' ? 'Wrote off' : 'Credited';
            Activity::log($i->lead, 'payment', "{$word} ".Sums::rand($cents)." on {$i->number}. {$reason}", ['file' => ['href' => "/hq/invoices/{$i->id}", 'label' => 'Open the invoice']]);
            Audit::record('Money', $kind, "{$word} ".Sums::rand($cents)." on {$i->number}", $c, ['Reason' => ['from' => null, 'to' => $reason]], true);
        });
    }

    /** What the client has paid, less what went back. */
    public function received(Invoice $i): int
    {
        return (int) $i->payments()->where('status', 'cleared')->where('kind', 'payment')->sum('amount_cents') - (int) $i->payments()->where('status', 'cleared')->where('kind', 'refund')->sum('amount_cents');
    }

    public function settle(Invoice $i): void
    {
        $in = $this->received($i);
        $credit = (int) $i->credits()->sum('amount_cents');
        $refunded = $i->payments()->where('status', 'cleared')->where('kind', 'refund')->exists();
        $balance = $i->total_cents - $credit - $in;
        $i->update(['balance_cents' => $balance, 'state' => match (true) {
            $i->number === null => 'draft',
            $in === 0 && $refunded => 'refunded',
            $in === 0 && $credit >= $i->total_cents => 'cancelled',
            $balance <= 0 => 'paid',
            $in > 0 => 'part',
            default => 'issued',
        }]);
    }

    /** Numbers run without gaps, because the counter is locked until the document is stored. */
    public function number(string $kind, string $prefix): string
    {
        DB::table('billing_numbers')->insertOrIgnore(['kind' => $kind, 'last' => 0]);
        $last = (int) DB::table('billing_numbers')->where('kind', $kind)->lockForUpdate()->value('last') + 1;
        DB::table('billing_numbers')->where('kind', $kind)->update(['last' => $last]);

        return $prefix.'-'.str_pad((string) $last, 5, '0', STR_PAD_LEFT);
    }

    public function entry(string $type, int $id, CarbonInterface $on, string $reference, Invoice $i, int $vat, int $total): void
    {
        DB::table('accounting_entries')->insertOrIgnore(['type' => $type, 'record_id' => $id, 'on' => $on->format('Y-m-d'), 'reference' => $reference, 'client' => $i->bill_to['company'] ?? $i->bill_to['name'] ?? '', 'net_cents' => $total - $vat, 'vat_cents' => $vat, 'total_cents' => $total, 'status' => 'waiting', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function who(): string
    {
        $u = auth()->user();

        return $u instanceof User ? $u->name : 'System';
    }
}
