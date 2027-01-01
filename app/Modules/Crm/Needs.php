<?php

namespace App\Modules\Crm;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Crm\Models\Lead;
use App\Modules\Identity\Permission;
use Illuminate\Database\Eloquent\Builder;

/** What a salesperson should do today, most urgent first. */
final class Needs
{
    /** @return list<array{id: string, href: string, name: string, why: string, tone: string}> */
    public function for(User $u, int $limit = 8): array
    {
        $money = $this->money($u);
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
