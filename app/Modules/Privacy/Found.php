<?php

namespace App\Modules\Privacy;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Booking\Models\Booking;
use App\Modules\Checks\Models\CheckResult;
use App\Modules\Commissions\Models\Commission;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Person;
use App\Modules\Engagements\Models\Member;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Privacy\Models\PermissionEvent;
use App\Modules\Privacy\Models\PrivacyRequest;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Everything we hold about one person, found by their address and every record that was merged into theirs. */
final class Found
{
    /**
     * @param  list<int>  $people
     * @param  list<int>  $leads
     * @param  list<string>  $emails
     */
    private function __construct(public array $people, public array $leads, public array $emails, public ?User $user) {}

    public static function for(PrivacyRequest $r): self
    {
        return self::person($r->person_id, $r->email);
    }

    public static function person(?int $id, ?string $email): self
    {
        $q = Person::query()->where(fn ($w) => $w->where('id', $id ?? 0)->when($email, fn ($x) => $x->orWhere('email', $email)->orWhereJsonContains('other_emails', $email)));
        $ids = $q->get(['id', 'merged_into_id'])->flatMap(fn (Person $p): array => array_filter([$p->id, $p->merged_into_id]))->unique();
        // Merges can follow each other, so keep looking until nothing new turns up.
        do {
            $n = $ids->count();
            $ids = $ids->merge(Person::query()->whereIn('merged_into_id', $ids)->pluck('id'))->unique()->values();
        } while ($ids->count() > $n);
        $mails = Person::query()->whereIn('id', $ids)->get(['email', 'other_emails'])->flatMap(fn (Person $p): array => [$p->email, ...$p->other_emails])->push($email)->filter()->unique()->values();

        return new self(array_values($ids->map(fn ($i): int => (int) $i)->all()), array_values(DB::table('leads')->whereIn('person_id', $ids)->pluck('id')->map(fn ($i): int => (int) $i)->all()), array_values($mails->all()), User::query()->whereIn('email', $mails)->first());
    }

    public function nothing(): bool
    {
        return $this->people === [] && $this->user === null && ! Member::query()->whereIn('email', $this->emails)->exists() && ! Enquiry::query()->whereIn('email', $this->emails)->exists();
    }

    /**
     * The full copy, in groups a person can read.
     *
     * @return array<string, list<array<string, string|null>>>
     */
    public function all(): array
    {
        $day = fn (?CarbonInterface $d): ?string => $d?->timezone('Africa/Johannesburg')->format('j F Y');
        $rand = fn (int $c): string => 'R'.number_format($c / 100, 2);
        $enquiries = Enquiry::query()->where(fn ($q) => $q->whereIn('person_id', $this->people)->orWhereIn('email', $this->emails))->oldest('id')->get();
        $out = [
            'Your details' => Person::query()->with('company')->whereIn('id', $this->people)->get()->map(fn (Person $p): array => ['Name' => $p->name, 'Email' => implode(', ', array_filter([$p->email, ...$p->other_emails])), 'Phone' => $p->phone, 'Job' => $p->job, 'Company' => $p->company?->name, 'First contact' => $day($p->created_at)])->all(),
            'Your permissions' => PermissionEvent::query()->whereIn('person_id', $this->people)->oldest('id')->get()->map(fn (PermissionEvent $e): array => ['When' => $day($e->created_at), 'For' => $e->channel === 'email' ? 'Tips and news by email' : 'WhatsApp messages', 'Answer' => $e->given ? 'Yes' : 'No', 'How' => $e->note, 'Recorded by' => $e->by_name])->all(),
            'Messages you sent us' => $enquiries->map(fn (Enquiry $e): array => ['When' => $day($e->created_at), 'Name' => $e->name, 'Email' => $e->email, 'Phone' => $e->phone, 'Company' => $e->company, 'Message' => $e->message])->all(),
            'Free checks' => CheckResult::query()->with('version.check')->whereIn('enquiry_id', $enquiries->modelKeys())->oldest('id')->get()->map(fn (CheckResult $c): array => ['When' => $day($c->created_at), 'Check' => $c->version->check->name, 'Score' => isset($c->result['score']) ? "{$c->result['score']} of 100" : null])->all(),
            'Calls' => Booking::query()->whereIn('enquiry_id', $enquiries->modelKeys())->oldest('starts_at')->get()->map(fn (Booking $b): array => ['When' => $b->starts_at->timezone('Africa/Johannesburg')->format('j F Y, H:i'), 'Status' => ucfirst($b->status), 'Next step' => $b->next_step])->all(),
            'What our team wrote' => Activity::query()->where(fn ($q) => $q->whereIn('person_id', $this->people)->orWhereIn('lead_id', $this->leads))->oldest('happened_at')->get()->map(fn (Activity $a): array => ['When' => $day($a->happened_at), 'Kind' => ucfirst($a->kind), 'Text' => $a->body, 'By' => $a->by_name])->all(),
            'Proposals' => Proposal::query()->whereIn('lead_id', $this->leads)->whereNotNull('sent_at')->oldest('id')->get()->map(fn (Proposal $p): array => ['Reference' => $p->reference, 'Title' => $p->title, 'Amount' => $rand($p->total_cents), 'Signed' => $day($p->accepted_at)])->all(),
            'Invoices' => Invoice::query()->whereIn('lead_id', $this->leads)->whereNotNull('number')->oldest('id')->get()->map(fn (Invoice $i): array => ['Number' => $i->number, 'For' => $i->label, 'Amount' => $rand($i->total_cents), 'Sent' => $day($i->issued_on)])->all(),
            'Earnings' => Commission::query()->whereIn('person_id', $this->people)->oldest('id')->get()->map(fn (Commission $c): array => ['When' => $day($c->created_at), 'Amount' => $rand($c->amount_cents), 'Status' => ucfirst($c->status)])->all(),
            'Your account' => $this->user ? [['Name' => $this->user->name, 'Email' => $this->user->email, 'Made on' => $day($this->user->created_at), 'Last seen' => $day($this->user->last_seen_at)]] : [],
            'Client work you take part in' => Member::query()->with('engagement')->where(fn ($q) => $q->whereIn('email', $this->emails)->when($this->user, fn ($x) => $x->orWhere('user_id', $this->user?->id)))->get()->map(fn (Member $m): array => ['Work' => $m->engagement->title, 'Part' => ucfirst($m->side), 'Ended' => $day($m->ended_at)])->all(),
        ];

        return array_map(array_values(...), array_filter($out));
    }
}
