<?php

namespace App\Modules\Sharing;

use App\Modules\Billing\Models\Payment;
use App\Modules\Sharing\Models\Card;
use App\Modules\Sharing\Models\Link;
use App\Modules\Sharing\Models\Referral;
use Illuminate\Support\Facades\DB;

/** Prepares cards for the person who shares them, and the totals for HQ. */
final class Kit
{
    public function __construct(private Programme $programme) {}

    /** @return list<array<string, mixed>> live cards with this person's own addresses */
    public function cards(Link $l): array
    {
        return array_values(Card::query()->live()->with(['service', 'sector'])->orderBy('position')->orderBy('id')->get()->map(fn (Card $c): array => $this->card($c, $l))->all());
    }

    /** @return array<string, mixed> */
    public function card(Card $c, Link $l): array
    {
        $v = $c->updated_at->getTimestamp().($l->show_name ? '' : 'n');

        return ['id' => $c->id, 'name' => $c->name, 'headline' => $c->headline, 'line' => $c->line, 'need' => $c->service?->problem, 'service' => $c->service?->name, 'sector' => $c->sector?->name, 'campaign' => $c->campaign,
            'url' => url("/s/{$l->code}/{$c->id}"), 'texts' => $c->texts, 'images' => array_map(fn (string $s): string => "/s/{$l->code}/{$c->id}/{$s}.png?{$v}", ['wide' => 'wide', 'post' => 'post', 'story' => 'story'])];
    }

    /** @return array<string, mixed> what both the portal and HQ need to open the sharing screen */
    public function for(Link $l): array
    {
        return ['cards' => $this->cards($l), 'link' => ['url' => url("/s/{$l->code}"), 'code' => $l->code, 'showName' => $l->show_name, 'name' => $l->firstName(), 'disclosure' => $this->programme->disclosure($l), 'paused' => $l->paused_at !== null, 'opens' => (int) DB::table('share_opens')->where('link_id', $l->id)->sum('opens')]];
    }

    /** @return array<int, array{opens: int, checks: int, leads: int, clients: int, money: float}> by card */
    public function totals(): array
    {
        $out = [];
        $blank = ['opens' => 0, 'checks' => 0, 'leads' => 0, 'clients' => 0, 'money' => 0.0];
        foreach (DB::table('share_opens')->whereNotNull('card_id')->selectRaw('card_id, sum(opens) as n')->groupBy('card_id')->get() as $r) {
            $out[(int) $r->card_id] = [...$blank, 'opens' => (int) $r->n];
        }
        $paid = Payment::query()->join('invoices', 'invoices.id', '=', 'payments.invoice_id')->where('payments.status', 'cleared')->selectRaw("invoices.lead_id as lead, sum(case when payments.kind = 'refund' then -payments.amount_cents else payments.amount_cents end) as cents")->groupBy('invoices.lead_id')->pluck('cents', 'lead');
        foreach (Referral::query()->whereNotNull('card_id')->with('lead')->get() as $r) {
            $id = (int) $r->card_id;
            $out[$id] ??= $blank;
            $out[$id]['checks'] += $r->check_result_id !== null ? 1 : 0;
            $out[$id]['leads'] += $r->lead_id !== null ? 1 : 0;
            $out[$id]['clients'] += $r->state() === 'client' ? 1 : 0;
            $out[$id]['money'] += (int) ($paid[$r->lead_id] ?? 0) / 100;
        }

        return $out;
    }
}
