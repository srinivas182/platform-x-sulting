<?php

namespace App\Modules\Sharing;

use App\Modules\Agents\Models\Agent;
use App\Modules\Checks\Models\CheckResult;
use App\Modules\Crm\Models\Lead;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Settings\Settings;
use App\Modules\Sharing\Models\Link;
use App\Modules\Sharing\Models\Referral;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Connects a new person to whoever shared with them. The first valid referral wins. */
final class Referrals
{
    /** Why a referral cannot earn. These follow from the record and are worked out fresh each time. */
    public const array NEVER = ['staff' => 'Shared by our own team.', 'public' => 'Work for government and public bodies has no reward.', 'service' => 'This kind of work has no reward.', 'late' => 'They got in touch after the referral time had passed.'];

    /** What a person must look at before anything can be earned. */
    public const array LOOK = ['self' => 'The same person or contact details as the sharer.', 'company' => 'The same company as the sharer.', 'known' => 'We already knew this person or company.', 'first' => 'Someone else referred this company first.', 'declared' => 'The sharer works there or it is a public body.'];

    public function __construct(private Settings $settings) {}

    public function checked(CheckResult $r): void
    {
        $link = $this->link($r->source);
        if ($link) {
            $this->make($link, $r->source)->fill(['check_result_id' => $r->id])->save();
        }
    }

    /** Runs after the message, check or booking has become a lead. */
    public function contacted(Enquiry $e): void
    {
        $link = $this->link($e->source);
        if (! $link || $e->lead_id === null) {
            return;
        }
        DB::transaction(function () use ($e, $link): void {
            $lead = Lead::query()->with(['person', 'company', 'service'])->whereKey($e->lead_id)->lockForUpdate()->firstOrFail();
            if (Referral::query()->where('lead_id', $lead->id)->exists()) {
                return;
            }
            $r = Referral::query()->whereNull('lead_id')->where('link_id', $link->id)->whereHas('result', fn ($q) => $q->where('enquiry_id', $e->id)->orWhere(fn ($w) => $w->whereNull('enquiry_id')->where('source->ref_at', $e->source['ref_at'] ?? '')))->latest('id')->first() ?? $this->make($link, $e->source);
            $flags = $this->look($link, $lead, $r);
            $r->fill(['lead_id' => $lead->id, 'flags' => $flags, 'review' => $flags === [] ? 'clear' : 'review'])->save();
            // An agent's own link brings the lead straight to them.
            $agent = $link->person_id ? Agent::query()->where('person_id', $link->person_id)->where('status', 'active')->first() : null;
            if ($agent && $lead->agent_id === null && $flags === []) {
                $lead->update(['agent_id' => $agent->id, 'agent_how' => 'found']);
            }
        });
    }

    /** @return list<string> reasons that always stop a reward */
    public function never(Referral $r): array
    {
        $out = [];
        if ($r->link->person_id === null) {
            $out[] = 'staff';
        }
        if ($r->lead?->company?->is_public_sector) {
            $out[] = 'public';
        }
        if ($r->lead?->service && ! $r->lead->service->earns_commission) {
            $out[] = 'service';
        }
        if ($r->expires_at !== null && $r->lead && $r->lead->created_at->gt($r->expires_at)) {
            $out[] = 'late';
        }

        return $out;
    }

    /** True only when nothing stands in the way. Commission uses the same rules. */
    public function mayEarn(Referral $r, Programme $programme): bool
    {
        return $programme->earns($r->link) && $this->never($r) === [] && in_array($r->review, ['clear', 'allowed'], true) && $r->declaration !== null && $r->state() === 'client';
    }

    /** @param array{works_there: bool, public_sector: bool} $d */
    public function declare(Referral $r, array $d): void
    {
        $bad = $d['works_there'] || $d['public_sector'];
        $r->update(['declaration' => [...$d, 'at' => now()->toIso8601String()], ...($bad ? ['review' => 'review', 'flags' => array_values(array_unique([...$r->flags, 'declared']))] : [])]);
    }

    /** @return list<string> */
    private function look(Link $link, Lead $lead, Referral $r): array
    {
        $out = [];
        $p = $link->person;
        $new = $lead->person;
        if ($p) {
            $mails = array_filter([$p->email, ...$p->other_emails]);
            if ($p->id === $new->id || in_array($new->email, $mails, true) || ($p->phone_key !== null && $p->phone_key === $new->phone_key)) {
                $out[] = 'self';
            } elseif ($p->company_id !== null && $p->company_id === $lead->company_id) {
                $out[] = 'company';
            }
        }
        $since = $r->first_visit_at;
        $same = fn ($q) => $q->where('person_id', $new->id)->when($lead->company_id, fn ($w) => $w->orWhere('company_id', $lead->company_id));
        if ($new->created_at->lt($since->copy()->subMinute()) || ($lead->company && $lead->company->created_at->lt($since->copy()->subMinute()))) {
            $out[] = 'known';
        }
        if (Referral::query()->where('link_id', '!=', $link->id)->where('review', '!=', 'refused')->whereHas('lead', $same)->exists()) {
            $out[] = 'first';
        }

        return array_values(array_unique($out));
    }

    /** @param array<string, mixed> $source */
    private function make(Link $link, array $source): Referral
    {
        $at = isset($source['ref_at']) ? Carbon::parse((string) $source['ref_at']) : now();
        $days = (int) $this->settings->get('referral.days', $at);

        return new Referral(['reference' => 'R-'.Str::upper(Str::random(6)), 'link_id' => $link->id, 'card_id' => is_numeric($source['card'] ?? null) ? (int) $source['card'] : null, 'channel' => (string) ($source['via'] ?? 'link'), 'first_visit_at' => $at, 'expires_at' => $days > 0 ? $at->copy()->addDays($days) : null]);
    }

    /** @param array<string, mixed> $source */
    private function link(array $source): ?Link
    {
        return empty($source['ref']) ? null : Link::query()->whereNull('paused_at')->where('code', (string) $source['ref'])->first();
    }
}
