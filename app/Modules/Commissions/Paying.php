<?php

namespace App\Modules\Commissions;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Billing\Ledger;
use App\Modules\Billing\Sums;
use App\Modules\Commissions\Models\Commission;
use App\Modules\Commissions\Models\Payee;
use App\Modules\Commissions\Models\Payout;
use App\Modules\Commissions\Models\PayoutItem;
use App\Modules\Settings\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Groups approved commission into one payout. It makes a file for the bank and never moves money itself. */
final class Paying
{
    public function __construct(private Settings $settings, private Ledger $ledger) {}

    public function minimum(): int
    {
        return (int) $this->settings->get('payout.minimum');
    }

    /** Approved and not yet in a payout. It can be below zero after a refund. */
    public function balance(int $person): int
    {
        return (int) Commission::query()->where('person_id', $person)->where('status', 'approved')->whereNull('payout_item_id')->sum('amount_cents');
    }

    /** True once there is enough to pay. Only then do we ask for bank details. */
    public function qualifies(int $person): bool
    {
        $b = $this->balance($person);

        return $b > 0 && $b >= $this->minimum();
    }

    /**
     * Everyone with approved commission, and why some must wait.
     *
     * @return list<array{person: int, name: string, cents: int, payee: Payee|null, stop: string|null}>
     */
    public function people(): array
    {
        $out = [];
        $rows = Commission::query()->with('person')->where('status', 'approved')->whereNull('payout_item_id')->get()->groupBy('person_id');
        $payees = Payee::query()->whereIn('person_id', $rows->keys())->get()->keyBy('person_id');
        foreach ($rows as $id => $lines) {
            $cents = (int) $lines->sum('amount_cents');
            $p = $payees->get($id);
            $out[] = ['person' => (int) $id, 'name' => $lines->firstOrFail()->person->name, 'cents' => $cents, 'payee' => $p, 'stop' => match (true) {
                $cents <= 0 => 'A refund is being taken off first.', $cents < $this->minimum() => 'Below the smallest payout. It carries over.', $p === null => 'They have not given bank details yet.', $p->status === 'refused' => 'Their bank details were not accepted.', $p->status !== 'ok' => 'Their bank details must be checked.', $p->waits() !== null => "New bank details. We can pay from {$p->waits()}.", default => null
            }];
        }
        usort($out, fn (array $a, array $b): int => $b['cents'] <=> $a['cents']);

        return $out;
    }

    public function prepare(User $by): Payout
    {
        return DB::transaction(function () use ($by): Payout {
            DB::select("select pg_advisory_xact_lock(hashtext('payouts'))");
            $due = array_filter($this->people(), fn (array $p): bool => $p['stop'] === null);
            if ($due === []) {
                throw ValidationException::withMessages(['prepare' => 'Nobody can be paid yet. The list shows why.']);
            }
            $payout = Payout::create(['number' => $this->ledger->number('payout', 'PO'), 'prepared_by' => $by->id]);
            foreach ($due as $d) {
                $p = $d['payee'];
                $tax = (int) round($d['cents'] * (float) $p?->withhold / 100);
                $item = PayoutItem::create(['payout_id' => $payout->id, 'person_id' => $d['person'], 'statement' => $this->ledger->number('statement', 'ST'), 'gross_cents' => $d['cents'], 'withhold' => (float) $p?->withhold, 'tax_cents' => $tax, 'net_cents' => $d['cents'] - $tax, 'last4' => (string) $p?->last4, 'bank' => ['name' => (string) $p?->legal_name, 'bank' => (string) $p?->bank, 'branch' => (string) $p?->branch, 'account' => (string) $p?->account, 'type' => (string) $p?->account_type, 'tax' => $p?->tax_number, 'vat' => $p?->vat_number]]);
                Commission::query()->where('person_id', $d['person'])->where('status', 'approved')->whereNull('payout_item_id')->update(['payout_item_id' => $item->id, 'updated_at' => now()]);
            }
            Audit::record('Commission', 'prepared', "Prepared {$payout->number} for ".count($due).' '.(count($due) === 1 ? 'person' : 'people'), $payout, money: true);

            return $payout;
        });
    }

    public function approve(Payout $p, User $by): void
    {
        DB::transaction(function () use ($p, $by): void {
            $now = Payout::query()->whereKey($p->id)->lockForUpdate()->firstOrFail();
            if ($now->status !== 'ready') {
                throw ValidationException::withMessages(['payout' => 'Someone has already dealt with this payout.']);
            }
            if ($now->prepared_by === $by->id) {
                throw ValidationException::withMessages(['payout' => 'You prepared this payout, so someone else must approve it.']);
            }
            // Bank details may have changed since it was prepared. Never pay an old account.
            foreach ($now->items()->get() as $i) {
                $payee = Payee::query()->where('person_id', $i->person_id)->first();
                if ($payee?->status !== 'ok' || $payee->waits() !== null || $payee->account !== $i->bank['account'] || $payee->branch !== $i->bank['branch']) {
                    throw ValidationException::withMessages(['payout' => 'Someone’s bank details changed after this was prepared. Cancel it and prepare it again.']);
                }
            }
            $now->update(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()]);
            Audit::record('Commission', 'approved', "Approved {$now->number}, ".Sums::rand((int) $now->items()->sum('net_cents')), $now, money: true);
        });
    }

    public function cancel(Payout $p, string $reason): void
    {
        DB::transaction(function () use ($p, $reason): void {
            $now = Payout::query()->whereKey($p->id)->lockForUpdate()->firstOrFail();
            if (! in_array($now->status, ['ready', 'approved'], true) || $now->file_at !== null || $now->items()->where('status', 'paid')->exists()) {
                throw ValidationException::withMessages(['payout' => 'The bank file was already made, so mark each person as paid or failed instead.']);
            }
            Commission::query()->whereIn('payout_item_id', $now->items()->select('id'))->update(['payout_item_id' => null, 'updated_at' => now()]);
            $now->update(['status' => 'cancelled', 'reason' => $reason]);
            Audit::record('Commission', 'cancelled', "Cancelled {$now->number}", $now, ['Reason' => ['from' => null, 'to' => $reason]], true);
        });
    }

    /** What the bank did for one person. */
    public function result(PayoutItem $item, bool $paid, ?Carbon $on, ?string $problem): void
    {
        DB::transaction(function () use ($item, $paid, $on, $problem): void {
            $i = PayoutItem::query()->with('payout')->whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ($i->payout->status !== 'approved' || $i->status !== 'waiting') {
                throw ValidationException::withMessages(['payout' => 'This person was already dealt with.']);
            }
            $i->update(['status' => $paid ? 'paid' : 'failed', 'paid_on' => $paid ? $on?->format('Y-m-d') : null, 'problem' => $paid ? null : $problem]);
            // A failed payment goes back to the balance, so it is paid next time.
            Commission::query()->where('payout_item_id', $i->id)->update($paid ? ['status' => 'paid', 'updated_at' => now()] : ['payout_item_id' => null, 'updated_at' => now()]);
            Audit::record('Commission', $paid ? 'paid' : 'failed', ($paid ? 'Paid ' : 'Could not pay ').Sums::rand($i->net_cents)." for statement {$i->statement}", $i, $problem ? ['Problem' => ['from' => null, 'to' => $problem]] : [], true);
            Notice::send($i->person_id, $paid ? 'You have been paid' : 'We could not pay you. Please check your bank details');
            if (! $i->payout->items()->where('status', 'waiting')->exists()) {
                $i->payout->update(['status' => 'done']);
            }
        });
    }
}
