<?php

namespace App\Modules\Billing;

use App\Modules\Audit\Audit;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Lead;
use App\Modules\Settings\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Turns an accepted proposal into invoices, and sends them. */
final class Invoicing
{
    public function __construct(private Settings $settings, private Ledger $ledger) {}

    /** One invoice for each payment stage. Those due on acceptance go out straight away. */
    public function fromProposal(Proposal $p): void
    {
        $parts = [];
        foreach ($p->content['stages'] as $s) {
            if ($s['when'] === 'monthly') {
                foreach (range(1, max(1, $s['months'])) as $m) {
                    $parts[] = ['label' => "{$s['label']}, month {$m} of {$s['months']}", 'percent' => $s['percent'] / $s['months'], 'kind' => 'monthly', 'on' => now('Africa/Johannesburg')->addMonthsNoOverflow($m - 1)->format('Y-m-d')];
                }
            } else {
                $parts[] = ['label' => $s['label'], 'percent' => (float) $s['percent'], 'kind' => $s['when'] === 'accept' ? 'deposit' : 'stage', 'on' => match ($s['when']) {
                    'accept' => now('Africa/Johannesburg')->format('Y-m-d'), 'date' => $s['on'], default => null
                }];
            }
        }
        $percents = array_column($parts, 'percent');
        $nets = Sums::split($p->subtotal_cents - $p->discount_cents, $percents);
        $vats = Sums::split($p->vat_cents, $percents);
        $costs = Sums::split(Sums::passed($p->content['lines'], $p->discount), $percents);
        $last = count($parts) - 1;
        foreach ($parts as $n => $part) {
            $kind = $last === 0 ? 'full' : ($n === $last && $part['kind'] === 'stage' ? 'final' : $part['kind']);
            $i = $this->draft($p->lead, $kind, $part['label'], [['text' => "{$p->title}: {$part['label']}", 'qty' => 1, 'each' => $nets[$n]]], $p->vat_rate, $nets[$n], $vats[$n], $part['on'], $p->id, $costs[$n]);
            if ($this->missing() === null && $part['on'] !== null && $part['on'] <= now('Africa/Johannesburg')->format('Y-m-d')) {
                $this->issue($i);
            }
        }
    }

    /** @param list<array{text: string, qty: int, each: int}> $lines */
    public function draft(Lead $lead, string $kind, string $label, array $lines, float $rate, int $net, int $vat, ?string $on, ?int $proposal = null, int $passed = 0): Invoice
    {
        return Invoice::create(['token' => Str::random(40), 'lead_id' => $lead->id, 'proposal_id' => $proposal, 'kind' => $kind, 'label' => $label, 'lines' => $lines, 'vat_rate' => $rate, 'net_cents' => $net, 'vat_cents' => $vat, 'total_cents' => $net + $vat, 'passed_cents' => min($passed, $net), 'balance_cents' => $net + $vat, 'send_on' => $on]);
    }

    public function vatRate(): float
    {
        return trim($this->settings->text('billing.vat_number')) !== '' ? (float) $this->settings->get('billing.vat_rate') : 0.0;
    }

    /** What still has to be filled in before an invoice may go out. */
    public function missing(): ?string
    {
        foreach (['billing.legal_name' => 'registered company name', 'billing.address' => 'company address', 'billing.bank' => 'bank details'] as $key => $label) {
            if (trim($this->settings->text($key)) === '') {
                return "Add your {$label} in Settings first. It must be on every invoice.";
            }
        }

        return null;
    }

    public function issue(Invoice $invoice): void
    {
        if ($m = $this->missing()) {
            throw ValidationException::withMessages(['invoice' => $m]);
        }
        DB::transaction(function () use ($invoice): void {
            $i = Invoice::query()->with(['lead.person', 'lead.company'])->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($i->number !== null) {
                return;
            }
            $s = $this->settings;
            $today = Carbon::now('Africa/Johannesburg');
            $i->update([
                'number' => $this->ledger->number('invoice', 'INV'), 'state' => 'issued', 'issued_on' => $today->format('Y-m-d'), 'due_on' => $today->copy()->addDays((int) $s->get('billing.due_days'))->format('Y-m-d'),
                // Both sides are copied in, so an old invoice never changes when a setting or a client does.
                'seller' => ['name' => $s->text('brand.name'), 'legal' => $s->text('billing.legal_name'), 'registration' => $s->text('billing.registration'), 'vat' => $i->vat_rate > 0 ? $s->text('billing.vat_number') : '', 'address' => $s->text('billing.address'), 'bank' => $s->text('billing.bank'), 'email' => $s->text('brand.email')],
                'bill_to' => ['name' => $i->lead->person->name, 'company' => $i->lead->company?->name, 'email' => $i->lead->person->email, 'address' => $i->lead->company?->billing_address, 'vat' => $i->lead->company?->vat_number],
            ]);
            $this->ledger->settle($i);
            $this->ledger->entry('invoice', $i->id, $today, (string) $i->number, $i, $i->vat_cents, $i->total_cents);
            Activity::log($i->lead, 'invoice', "{$i->number} sent: ".Sums::rand($i->total_cents).", due {$i->due_on?->format('j F Y')}", ['file' => ['href' => "/hq/invoices/{$i->id}", 'label' => 'Open the invoice']]);
            Audit::record('Money', 'invoiced', "Sent {$i->number} for ".Sums::rand($i->total_cents), $i, money: true);
            DB::afterCommit(fn () => $i->lead->person->email ? rescue(fn () => Mail::to($i->lead->person->email)->queue(new BillingMail('invoice', $i->id))) : null);
        });
    }
}
