<?php

namespace App\Modules\Crm;

use App\Models\User;
use App\Modules\Agents\Models\Agent;
use App\Modules\Agents\Models\Claim;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Commissions\Models\Commission;
use App\Modules\Commissions\Models\Payout;
use App\Modules\Crm\Models\Lead;
use App\Modules\Engagements\Access;
use App\Modules\Engagements\Models\Engagement;
use App\Modules\Identity\Permission;
use App\Modules\Sharing\Models\Referral;
use App\Modules\Workflows\Models\Run;
use App\Modules\Workflows\Models\Workflow;
use Illuminate\Database\Eloquent\Builder;

/** What a salesperson should do today, most urgent first. */
final class Needs
{
    public function __construct(private Access $access) {}

    /** @return list<array{id: string, href: string, name: string, why: string, tone: string}> */
    public function for(User $u, int $limit = 8): array
    {
        $money = [...$this->money($u), ...$this->work($u)];
        if (! $u->allows(Permission::LeadsEdit)) {
            return array_slice($money, 0, $limit);
        }
        $out = [];
        $mine = fn (Builder $q): Builder => $q->where(fn ($w) => $w->where('owner_id', $u->id)->orWhereNull('owner_id'));
        $add = function (Builder $q, string $tone, \Closure $why) use (&$out, $limit): void {
            foreach ($q->with(['person', 'company', 'next'])->limit($limit)->get() as $l) {
                if ($l instanceof Lead) {
                    $out[$l->id] ??= ['id' => "l{$l->id}", 'href' => "/hq/leads/{$l->id}", 'name' => $l->person->name.($l->company ? ", {$l->company->name}" : ''), 'why' => $why($l), 'tone' => $tone];
                }
            }
        };
        $today = now('Africa/Johannesburg')->toDateString();
        $add($this->waiting()->tap($mine)->orderByDesc('score'), 'bad', fn (Lead $l): string => 'Hot lead, no reply yet. '.$this->waited($l));
        $add(Lead::query()->open()->where('owner_id', $u->id)->whereHas('next', fn ($q) => $q->where('due_on', '<', $today)), 'warn', fn (Lead $l): string => "Late: {$l->next?->body}");
        $add(Lead::query()->open()->where('owner_id', $u->id)->whereHas('next', fn ($q) => $q->where('due_on', $today)), 'info', fn (Lead $l): string => "Today: {$l->next?->body}");
        $add(Lead::query()->idle()->tap($mine)->where('score', '>=', Lead::WARM)->orderByDesc('score'), 'plain', fn (Lead $l): string => 'Nothing planned. Decide the next step.');

        return array_slice([...$money, ...array_values($out)], 0, $limit);
    }

    /** @return list<array{id: string, href: string, name: string, why: string, tone: string}> */
    private function money(User $u): array
    {
        $out = [];
        if ($u->allows(Permission::ProposalsApprove)) {
            foreach (Proposal::query()->with('lead.person')->where('status', 'review')->limit(10)->get() as $p) {
                $out[] = ['id' => "p{$p->id}", 'href' => "/hq/proposals/{$p->id}", 'name' => "{$p->reference} for {$p->lead->person->name}", 'why' => 'A proposal needs your approval.', 'tone' => 'warn'];
            }
        }
        if ($u->allows(Permission::ReferralsReview) && ($n = Referral::query()->where('review', 'review')->count()) > 0) {
            $out[] = ['id' => 'refs', 'href' => '/hq/referrals?show=check', 'name' => $n === 1 ? 'One referral to check' : "{$n} referrals to check", 'why' => 'Something looks unusual. Allow it or refuse it.', 'tone' => 'warn'];
        }
        if ($u->allows(Permission::CampaignsApprove) && ($c = Campaign::query()->where('status', 'review')->first())) {
            $out[] = ['id' => 'camp', 'href' => "/hq/campaigns/{$c->id}", 'name' => "Campaign: {$c->name}", 'why' => "{$c->asked_by} asks you to approve it.", 'tone' => 'warn'];
        }
        if ($u->allows(Permission::WorkflowsApprove)) {
            if ($w = Workflow::query()->where('status', 'review')->first()) {
                $out[] = ['id' => 'flow', 'href' => "/hq/workflows/{$w->id}", 'name' => "Workflow: {$w->name}", 'why' => "{$w->asked_by} asks you to switch it on.", 'tone' => 'warn'];
            }
            if (($n = Run::query()->where('status', 'asking')->count()) > 0) {
                $out[] = ['id' => 'runs', 'href' => '/hq/workflows', 'name' => $n === 1 ? 'A workflow waits for your decision' : "{$n} workflow steps wait for your decision", 'why' => 'Say yes or no, and it goes on.', 'tone' => 'warn'];
            }
            if ($r = Run::query()->where('status', 'failed')->where('ended_at', '>=', now()->subDays(14))->first()) {
                $out[] = ['id' => 'bad', 'href' => "/hq/workflows/{$r->workflow_id}?tab=runs", 'name' => 'A workflow step did not work', 'why' => 'Open it, fix the cause and try again.', 'tone' => 'bad'];
            }
        }
        if ($u->allows(Permission::AgentsManage)) {
            $n = Claim::query()->where('status', 'open')->count();
            $new = Agent::query()->where('status', 'applied')->count();
            if ($n + $new > 0) {
                $out[] = ['id' => 'agents', 'href' => '/hq/agents', 'name' => $n > 0 ? 'An agent waits for your decision' : 'Someone applied to be an agent', 'why' => $n > 0 ? 'Decide who keeps a company we already know.' : 'Read the application.', 'tone' => 'warn'];
            }
        }
        if ($u->allows(Permission::CommissionsApprove) && ($p = Payout::query()->where('status', 'ready')->where('prepared_by', '!=', $u->id)->first())) {
            $out[] = ['id' => 'payout', 'href' => "/hq/payouts/{$p->id}", 'name' => "Payout {$p->number}", 'why' => 'It was prepared by someone else and waits for your approval.', 'tone' => 'warn'];
        }
        if ($u->allows(Permission::CommissionsPrepare) && ! $u->allows(Permission::CommissionsApprove) && ($n = Commission::query()->where('status', 'ready')->whereNull('held')->count()) > 0) {
            $out[] = ['id' => 'lines', 'href' => '/hq/commissions', 'name' => $n === 1 ? 'One commission line to approve' : "{$n} commission lines to approve", 'why' => 'The waiting time is over.', 'tone' => 'info'];
        }
        if ($u->allows(Permission::BillingEdit)) {
            foreach (Payment::query()->with('invoice')->whereIn('status', ['proof', 'check'])->oldest()->limit(10)->get() as $p) {
                $out[] = ['id' => "m{$p->id}", 'href' => "/hq/invoices/{$p->invoice_id}", 'name' => (string) $p->invoice->number, 'why' => $p->status === 'proof' ? 'A client sent proof of payment. Check it against the bank.' : 'An online payment does not match. Check it.', 'tone' => 'warn'];
            }
            $late = Invoice::query()->whereIn('state', ['issued', 'part'])->where('due_on', '<', now('Africa/Johannesburg')->toDateString())->count();
            if ($late > 0) {
                $out[] = ['id' => 'late', 'href' => '/hq/invoices?show=overdue', 'name' => $late === 1 ? 'One invoice is overdue' : "{$late} invoices are overdue", 'why' => 'Send a reminder or phone the client.', 'tone' => 'bad'];
            }
        }

        return $out;
    }

    /** @return list<array{id: string, href: string, name: string, why: string, tone: string}> */
    private function work(User $u): array
    {
        $out = [];
        if (! $u->allows(Permission::EngagementsWork)) {
            return $out;
        }
        $add = function (Engagement $e, string $why, string $tone, string $tab) use (&$out): void {
            $out[] = ['id' => "w{$e->id}{$tab}", 'href' => "/hq/engagements/{$e->id}?tab={$tab}", 'name' => "{$e->title} for {$e->client()}", 'why' => $why, 'tone' => $tone];
        };
        $today = now('Africa/Johannesburg')->toDateString();
        $mine = $this->access->list($u)->whereNull('closed_at')->where(fn ($q) => $q->whereHas('members', fn ($m) => $m->where('side', 'team')->where('user_id', $u->id)->whereNull('ended_at'))->when($u->allows(Permission::EngagementsManage), fn ($x) => $x->orWhereNull('owner_id')))->with(['lead.person', 'lead.company', 'papers', 'items.member', 'messages', 'feedback'])->limit(40)->get();
        foreach ($mine as $e) {
            if ($e->owner_id === null) {
                $add($e, 'New work. Choose who leads it.', 'warn', 'now');
            }
            if ($e->feedback->contains(fn ($f): bool => $f->score !== null && $f->score <= 2 && $f->answered_at?->gt(now()->subDays(3)))) {
                $add($e, 'The client is not happy. Phone them today.', 'bad', 'people');
            }
            if ($e->papers->contains(fn ($p): bool => $p->status === 'review' && $p->author_id !== $u->id)) {
                $add($e, 'A finding waits for your review.', 'warn', 'papers');
            }
            foreach ($e->messages->groupBy(fn ($m): int => $m->member_id ?? 0) as $thread) {
                if ($e->owner_id === $u->id && ! $thread->sortBy('id')->last()?->from_team) {
                    $add($e, 'A message waits for your answer.', 'warn', 'messages');
                    break;
                }
            }
            $late = $e->items->first(fn ($i): bool => $i->status === 'open' && $i->member?->user_id === $u->id && $i->due_on !== null && $i->due_on->format('Y-m-d') < $today);
            if ($late) {
                $add($e, "Late: {$late->title}", 'warn', 'plan');
            }
        }

        return $out;
    }

    public function count(User $u): int
    {
        return count(array_filter($this->for($u, 50), fn (array $n): bool => $n['tone'] !== 'plain'));
    }

    /** @return Builder<Lead> hot leads nobody has answered */
    public function waiting(): Builder
    {
        return Lead::query()->open()->where('score', '>=', Lead::HOT)->whereNull('first_reply_at');
    }

    private function waited(Lead $l): string
    {
        $m = WorkingTime::minutes($l->created_at, now());

        return $m < 60 ? 'Just arrived.' : 'Waiting '.intdiv($m, 60).' working '.(intdiv($m, 60) === 1 ? 'hour.' : 'hours.');
    }
}
