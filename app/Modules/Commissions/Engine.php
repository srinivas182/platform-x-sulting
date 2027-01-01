<?php

namespace App\Modules\Commissions;

use App\Modules\Audit\Audit;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Sums;
use App\Modules\Commissions\Models\Commission;
use App\Modules\Crm\Models\Lead;
use App\Modules\Settings\Settings;
use App\Modules\Sharing\Models\Referral;
use App\Modules\Sharing\Programme;
use App\Modules\Sharing\Referrals;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Turns money that arrived into commission, and money that went back into less commission.
 * It starts only from a cleared payment, and each payment is worked through once.
 */
final class Engine
{
    public function __construct(private Settings $settings, private Programme $programme, private Referrals $referrals) {}

    public function work(int $payment): void
    {
        DB::transaction(function () use ($payment): void {
            // The first one in does the work. A second notice for the same payment finds it done.
            if (DB::table('commission_runs')->insertOrIgnore(['payment_id' => $payment, 'done_at' => now()]) === 0) {
                return;
            }
            $p = Payment::query()->whereKey($payment)->where('status', 'cleared')->firstOrFail();
            $i = Invoice::query()->with(['lead.company', 'lead.service', 'lead.person', 'lead.agent.person'])->whereKey($p->invoice_id)->lockForUpdate()->firstOrFail();
            // One engagement at a time, so two payments cannot both use the last of a limit.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['commission:'.self::deal($i)]);
            $p->kind === 'refund' ? $this->back($p, $i) : $this->earn($p, $i);
        });
    }

    public static function deal(Invoice $i): string
    {
        return $i->proposal_id !== null ? "p{$i->proposal_id}" : "l{$i->lead_id}";
    }

    private function earn(Payment $p, Invoice $i): void
    {
        $on = $this->day($p);
        $lead = $i->lead;
        $base = $this->base($p, $i);
        if ($base <= 0 || ! $this->programme->open() || $this->excluded($lead)) {
            return;
        }
        $r = $this->referral($i, $p);
        $agent = $lead->agent?->status === 'active' ? $lead->agent : null;
        // Someone who sells for us is paid as an agent and not twice for the same client.
        // A referral that cannot earn never lowers what the agent gets.
        if ($r && (($agent && $r->link->person_id === $agent->person_id) || ! $this->programme->earns($r->link) || $r->review === 'refused' || $this->referrals->never($r) !== [])) {
            $r = null;
        }
        if ($r) {
            $this->line($p, $i, 'affiliate', (int) $r->link->person_id, $base, (float) $this->settings->get('affiliate.rate', $on), (int) $this->settings->get('affiliate.cap', $on), $on, ['referral_id' => $r->id]);
        }
        if ($agent) {
            $found = $lead->agent_how === 'found' && $r === null;
            $this->line($p, $i, 'agent', $agent->person_id, $base, (float) $this->settings->get($found ? 'agent.full_rate' : 'agent.close_rate', $on), null, $on, ['agent_id' => $agent->id]);
        }
    }

    /** @param array<string, int> $more */
    private function line(Payment $p, Invoice $i, string $role, int $person, int $base, float $rate, ?int $cap, CarbonInterface $on, array $more): void
    {
        $raw = (int) round($base * $rate / 100);
        if ($raw <= 0) {
            return;
        }
        $deal = self::deal($i);
        $so = Commission::query()->where('deal', $deal)->where('person_id', $person)->where('role', $role)->where('status', '!=', 'cancelled')->selectRaw('coalesce(sum(raw_cents), 0) as raw, coalesce(sum(amount_cents), 0) as amount')->toBase()->first();
        // The limit applies to the whole engagement, so what came before counts too.
        $amount = $cap === null ? $raw : max(0, min($cap, (int) ($so->raw ?? 0) + $raw) - (int) ($so->amount ?? 0));
        $c = Commission::create([...$more, 'person_id' => $person, 'role' => $role, 'lead_id' => $i->lead_id, 'invoice_id' => $i->id, 'payment_id' => $p->id, 'deal' => $deal, 'paid_cents' => $p->amount_cents, 'base_cents' => $base, 'rate' => $rate, 'raw_cents' => $raw, 'cap_cents' => $cap, 'amount_cents' => min($amount, $raw), 'available_on' => $on->copy()->addDays((int) $this->settings->get('commission.hold_days', $on))->toDateString()]);
        Audit::record('Commission', 'earned', Sums::rand($c->amount_cents)." commission from {$i->number}", $c, ['Sum' => ['from' => null, 'to' => $c->formula()]], true);
        Notice::send($person, 'You have new earnings');
    }

    /** Works out what each person would have earned on the money that stayed, and takes back the difference. */
    private function back(Payment $p, Invoice $i): void
    {
        $total = max(1, $i->total_cents);
        $in = (int) $i->payments()->where('status', 'cleared')->where('kind', 'payment')->whereKeyNot($p->id)->whereIn('id', $this->seen())->sum('amount_cents');
        $out = (int) $i->payments()->where('status', 'cleared')->where('kind', 'refund')->whereKeyNot($p->id)->whereIn('id', $this->seen())->sum('amount_cents');
        // Money paid above the invoice never earned anything, so it goes back first.
        $before = min($in - $out, $total);
        $after = min($in - $out - $p->amount_cents, $total);
        if ($before <= 0 || $after >= $before) {
            return;
        }
        $gone = ($before - max(0, $after)) / $before;
        $groups = Commission::query()->where('invoice_id', $i->id)->where('status', '!=', 'cancelled')->orderBy('id')->get()->groupBy(fn (Commission $c): string => "{$c->person_id}:{$c->role}");
        foreach ($groups as $lines) {
            $first = $lines->firstOrFail();
            $raw = (int) round($lines->sum('raw_cents') * $gone);
            $base = (int) round($lines->sum('base_cents') * $gone);
            if ($raw <= 0) {
                continue;
            }
            $all = Commission::query()->where('deal', $first->deal)->where('person_id', $first->person_id)->where('role', $first->role)->where('status', '!=', 'cancelled')->get();
            $cap = $all->whereNotNull('cap_cents')->max('cap_cents');
            $keep = (int) $all->sum('raw_cents') - $raw;
            $amount = min(0, ($cap === null ? $keep : min((int) $cap, $keep)) - (int) $all->sum('amount_cents'));
            // Not paid out yet: it travels with the lines it corrects. Already paid: it comes off the next payout.
            $open = $lines->where('kind', 'earn')->whereIn('status', ['waiting', 'ready'])->sortByDesc('id')->first();
            $c = Commission::create(['person_id' => $first->person_id, 'role' => $first->role, 'kind' => 'reverse', 'referral_id' => $first->referral_id, 'agent_id' => $first->agent_id, 'lead_id' => $i->lead_id, 'invoice_id' => $i->id, 'payment_id' => $p->id, 'deal' => $first->deal, 'paid_cents' => -$p->amount_cents, 'base_cents' => -$base, 'rate' => $base > 0 ? round($raw * 100 / $base, 2) : $first->rate, 'raw_cents' => -$raw, 'cap_cents' => $cap, 'amount_cents' => $amount, 'available_on' => $open ? $open->available_on->toDateString() : $this->day($p)->toDateString(), 'status' => $open->status ?? 'approved', 'approved_by' => $open ? null : 'System', 'approved_at' => $open ? null : now()]);
            Audit::record('Commission', 'reversed', Sums::rand($amount)." commission after money went back on {$i->number}", $c, ['Sum' => ['from' => null, 'to' => $c->formula()]], true);
            Notice::send($first->person_id, 'Your earnings changed');
        }
    }

    /** The part of this payment that can earn: no VAT, no passed-on costs, and nothing above the invoice total. */
    private function base(Payment $p, Invoice $i): int
    {
        if ($i->total_cents <= 0) {
            return 0;
        }
        $sum = fn (string $kind): int => (int) $i->payments()->where('status', 'cleared')->where('kind', $kind)->whereKeyNot($p->id)->whereIn('id', $this->seen())->sum('amount_cents');
        $before = min($i->total_cents, $sum('payment') - $sum('refund'));
        $after = min($i->total_cents, $before + $p->amount_cents);
        $part = fn (int $c): int => (int) round($c * ($i->net_cents - $i->passed_cents) / $i->total_cents);

        // Worked out on the running total, so the stages always add up to the whole.
        return $part(max(0, $after)) - $part(max(0, $before));
    }

    /** Payments already worked through, in the order they cleared and not the order they were started. */
    private function seen(): Builder
    {
        return DB::table('commission_runs')->select('payment_id');
    }

    private function excluded(Lead $l): bool
    {
        return (bool) $l->company?->is_public_sector || ($l->service !== null && ! $l->service->earns_commission);
    }

    /** The referral behind this work. New work for the same client counts for the agreed months after the first payment. */
    private function referral(Invoice $i, Payment $p): ?Referral
    {
        $l = $i->lead;
        $r = Referral::query()->with(['link', 'lead.company', 'lead.service'])->where('lead_id', $l->id)->first()
            ?? Referral::query()->with(['link', 'lead.company', 'lead.service'])->whereHas('lead', fn ($q) => $q->where('person_id', $l->person_id)->when($l->company_id, fn ($w) => $w->orWhere('company_id', $l->company_id)))->where('review', '!=', 'refused')->oldest('id')->first();
        if ($r === null || $r->lead === null) {
            return null;
        }
        $first = Payment::query()->with('invoice')->where('status', 'cleared')->where('kind', 'payment')->whereHas('invoice.lead', fn ($q) => $q->whereKey($r->lead_id)->orWhere('person_id', $r->lead->person_id)->when($r->lead->company_id, fn ($w) => $w->orWhere('company_id', $r->lead->company_id)))->where('cleared_at', '>=', $r->first_visit_at)->orderBy('received_on')->orderBy('id')->first();
        if ($first === null || self::deal($first->invoice) === self::deal($i)) {
            return $r;
        }
        $months = (int) $this->settings->get('referral.repeat_months', $this->day($first));

        return $this->day($p)->lte($this->day($first)->copy()->addMonthsNoOverflow($months)) ? $r : null;
    }

    private function day(Payment $p): Carbon
    {
        return Carbon::parse(($p->received_on?->format('Y-m-d') ?? now('Africa/Johannesburg')->toDateString()).' 12:00', 'Africa/Johannesburg');
    }
}
