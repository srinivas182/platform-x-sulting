<?php

namespace App\Modules\Campaigns;

use App\Modules\Billing\Models\Payment;
use App\Modules\Booking\Models\Booking;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Checks\Models\CheckResult;
use App\Modules\Crm\Models\Lead;
use App\Modules\Messaging\Models\Outbox;

/** What happened after a campaign. Money is what clients paid, without VAT and refunds. */
final class Results
{
    public const int DAYS = 90;

    /** @return array<string, mixed> */
    public function for(Campaign $c): array
    {
        $m = $c->messages();
        $n = fn (string $status): int => (clone $m)->where('status', $status)->count();
        $until = $c->started_at?->copy()->addDays(self::DAYS);
        $leads = $c->started_at ? $this->leads($c) : [];
        $won = Lead::query()->whereKey($leads)->where('stage', 'won')->whereBetween('stage_at', [$c->started_at ?? now(), $until ?? now()])->count();
        $cents = 0;
        foreach (Payment::query()->with('invoice')->where('status', 'cleared')->whereBetween('cleared_at', [$c->started_at ?? now(), $until ?? now()])->whereHas('invoice', fn ($q) => $q->whereIn('lead_id', $leads))->get() as $p) {
            $cents += ($p->kind === 'refund' ? -1 : 1) * ($p->invoice->total_cents > 0 ? (int) round($p->amount_cents * $p->invoice->net_cents / $p->invoice->total_cents) : 0);
        }

        return [
            'steps' => [
                ['label' => 'Sent', 'n' => $n('sent')], ...($c->channel === 'whatsapp' ? [['label' => 'Arrived', 'n' => (clone $m)->whereNotNull('delivered_at')->count()]] : [['label' => 'Clicked', 'n' => (clone $m)->whereNotNull('clicked_at')->count()]]),
                ['label' => 'Finished a check', 'n' => CheckResult::query()->where('source->campaign', $c->code)->count()],
                ['label' => 'Booked a call', 'n' => Booking::query()->whereHas('enquiry', fn ($q) => $q->whereIn('lead_id', $leads))->whereBetween('created_at', [$c->started_at ?? now(), $until ?? now()])->count()],
                ['label' => 'Became a client', 'n' => $won],
            ],
            'money' => $cents / 100, 'waiting' => $n('queued') + $n('sending'), 'failed' => $n('failed'), 'stopped' => (clone $m)->whereNotNull('stopped_at')->count(),
            'out' => (clone $m)->whereIn('status', ['skipped', 'failed'])->selectRaw('reason, count(*) as n')->groupBy('reason')->orderByDesc('n')->toBase()->get()->map(fn ($r): array => ['why' => (string) $r->reason, 'n' => (int) $r->n])->all(),
            'versions' => $c->subject_b ? $this->versions($c) : null, 'days' => self::DAYS,
        ];
    }

    /** @return list<int> leads that came from it, and leads of people who clicked */
    private function leads(Campaign $c): array
    {
        $ids = Lead::query()->where('created_at', '>=', $c->started_at)->where('source->campaign', $c->code)->pluck('id')
            ->merge(Lead::query()->whereIn('person_id', Outbox::query()->where('campaign_id', $c->id)->whereNotNull('clicked_at')->select('person_id'))->pluck('id'))->unique()->values();

        return array_values(array_map(intval(...), $ids->all()));
    }

    /** @return array{a: array{subject: string, sent: int, clicked: int}, b: array{subject: string, sent: int, clicked: int}, says: string} */
    private function versions(Campaign $c): array
    {
        $of = function (string $v) use ($c): array {
            $q = $c->messages()->where('version', $v)->where('status', 'sent');

            return ['subject' => (string) ($v === 'a' ? $c->subject : $c->subject_b), 'sent' => (clone $q)->count(), 'clicked' => (clone $q)->whereNotNull('clicked_at')->count()];
        };
        $a = $of('a');
        $b = $of('b');

        return ['a' => $a, 'b' => $b, 'says' => self::verdict($a['sent'], $a['clicked'], $b['sent'], $b['clicked'])];
    }

    /** Names a winner only when the difference is unlikely to be luck (two proportions, 95 in 100). */
    public static function verdict(int $an, int $ac, int $bn, int $bc): string
    {
        if (min($an, $bn) < 100) {
            return 'Too few people to name a winner. You need at least 100 for each.';
        }
        $p = ($ac + $bc) / ($an + $bn);
        $se = sqrt($p * (1 - $p) * (1 / $an + 1 / $bn));
        $z = $se > 0 ? ($ac / $an - $bc / $bn) / $se : 0.0;

        return abs($z) < 1.96 ? 'No clear winner. The difference may be luck.' : 'The '.($z > 0 ? 'first' : 'second').' subject did better, and it is unlikely to be luck.';
    }
}
