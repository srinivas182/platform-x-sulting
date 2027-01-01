<?php

namespace App\Modules\Assistant;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Billing\Sums;
use App\Modules\Booking\Models\Booking;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Needs;
use App\Modules\Crm\Timeline;
use App\Modules\Engagements\Access;
use App\Modules\Engagements\Models\Engagement;
use App\Modules\Identity\Permission;
use App\Modules\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * What the HQ assistant can look up. Each look-up asks for the same permission as the page itself,
 * so the assistant never knows more than the person who asks.
 *
 * @phpstan-type Row array{href: string, title: string, line: string, names: list<string>, ref?: string}
 */
final class Desk
{
    public function __construct(private User $u, private Needs $needs, private Access $access, private Timeline $timeline, private Settings $settings) {}

    /** @return array<string, array{may: bool, about: string, input: array<string, mixed>}> */
    public function tools(): array
    {
        $word = fn (string $d): array => ['type' => 'string', 'description' => $d];
        $one = fn (string ...$v): array => ['type' => 'string', 'enum' => $v];
        $may = fn (Permission ...$p): bool => array_filter($p, $this->u->allows(...)) !== [];

        return [
            'today' => ['may' => true, 'about' => 'What needs this staff member now, most urgent first', 'input' => []],
            'leads' => ['may' => $may(Permission::LeadsView), 'about' => 'Leads. today = a next step is due or late, hot = strong and open, quiet = nothing planned, new = arrived in 7 days', 'input' => ['show' => $one('today', 'hot', 'quiet', 'new', 'mine')]],
            'find' => ['may' => $may(Permission::LeadsView), 'about' => 'Leads by the name of a person or company, a service or a reference', 'input' => ['text' => $word('The name or reference')]],
            'story' => ['may' => $may(Permission::LeadsView), 'about' => 'The facts about one lead', 'input' => ['ref' => $word('The lead reference, such as L-ABC123')]],
            'meetings' => ['may' => $may(Permission::MeetingsView), 'about' => 'Coming calls', 'input' => ['when' => $one('today', 'week')]],
            'invoices' => ['may' => $may(Permission::BillingView), 'about' => 'Invoices. late = past the due day, open = not paid yet', 'input' => ['show' => $one('late', 'open')]],
            'proposals' => ['may' => $may(Permission::BillingView), 'about' => 'Proposals with clients or waiting for approval', 'input' => ['show' => $one('sent', 'review')]],
            'work' => ['may' => $may(Permission::EngagementsView, Permission::EngagementsWork), 'about' => 'Client work. late = past its finish day', 'input' => ['show' => $one('open', 'late')]],
        ];
    }

    /**
     * @param  array<string, mixed>  $in
     * @return array{says: string, rows: list<Row>}
     */
    public function look(string $tool, array $in = []): array
    {
        if (! ($this->tools()[$tool]['may'] ?? false)) {
            return ['says' => 'You cannot open that, so I cannot look there either.', 'rows' => []];
        }
        $show = is_string($in['show'] ?? null) ? $in['show'] : '';

        return match ($tool) {
            'today' => $this->today(), 'leads' => $this->leads($show), 'find' => $this->find(is_string($in['text'] ?? null) ? $in['text'] : ''), 'story' => $this->story(is_string($in['ref'] ?? null) ? $in['ref'] : ''),
            'meetings' => $this->meetings(($in['when'] ?? '') === 'week'), 'invoices' => $this->invoices($show), 'proposals' => $this->proposals($show), default => $this->work($show),
        };
    }

    /** @return array{says: string, rows: list<Row>} */
    private function today(): array
    {
        $n = $this->needs->for($this->u, 10);

        return ['says' => $n === [] ? 'Nothing needs you right now.' : 'This needs you first.', 'rows' => array_map(fn (array $x): array => ['href' => $x['href'], 'title' => $x['name'], 'line' => $x['why'], 'names' => array_map(trim(...), explode(',', $x['name']))], $n)];
    }

    /** @return array{says: string, rows: list<Row>} */
    private function leads(string $show): array
    {
        $day = now('Africa/Johannesburg')->toDateString();
        $q = Lead::query()->open()->orderByDesc('score');
        [$q, $some, $none] = match ($show) {
            'hot' => [$q->where('score', '>=', Lead::HOT), 'These are your hot leads, strongest first.', 'No hot leads are open.'],
            'quiet' => [$q->idle(), 'Nothing is planned for these leads.', 'Every open lead has a next step.'],
            'new' => [$q->where('created_at', '>=', now()->subDays(7))->reorder('id', 'desc'), 'These arrived in the last seven days.', 'No new leads in the last seven days.'],
            'mine' => [$q->where('owner_id', $this->u->id), 'You look after these leads.', 'You do not look after an open lead.'],
            default => [$q->where(fn (Builder $w) => $w->whereHas('next', fn ($n) => $n->where('due_on', '<=', $day))->orWhere(fn ($x) => $x->where('score', '>=', Lead::HOT)->whereNull('first_reply_at'))), 'These leads need a call today. The next step is due or late, or a hot lead has no reply yet.', 'No lead needs a call today.'],
        };

        return $this->list($q, $some, $none);
    }

    /** @return array{says: string, rows: list<Row>} */
    private function find(string $text): array
    {
        $text = trim(mb_substr($text, 0, 100));
        if (mb_strlen($text) < 2) {
            return ['says' => 'Give me a name or a reference.', 'rows' => []];
        }
        $like = '%'.addcslashes($text, '%_\\').'%';

        return $this->list(Lead::query()->where(fn (Builder $q) => $q->where('reference', 'ilike', $like)->orWhereHas('person', fn ($p) => $p->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like))->orWhereHas('company', fn ($c) => $c->where('name', 'ilike', $like))->orWhereHas('service', fn ($s) => $s->where('name', 'ilike', $like)))->latest('id'), 'I found this.', 'I found nobody with that name.');
    }

    /**
     * @param  Builder<Lead>  $q
     * @return array{says: string, rows: list<Row>}
     */
    private function list(Builder $q, string $some, string $none): array
    {
        $n = (clone $q)->reorder()->count();
        $rows = [];
        foreach ($q->with(['person', 'company', 'service', 'next'])->limit(10)->get() as $l) {
            $rows[] = self::row($l);
        }

        return ['says' => $n === 0 ? $none : $some.($n > 10 ? " There are {$n}. Here are the first ten." : ''), 'rows' => $rows];
    }

    /** @return Row */
    public static function row(Lead $l): array
    {
        $next = $l->next;

        return ['href' => "/hq/leads/{$l->id}", 'ref' => $l->reference, 'title' => $l->person->name.($l->company ? ", {$l->company->name}" : ''), 'names' => array_values(array_filter([$l->person->name, $l->company?->name])),
            'line' => implode('. ', array_filter([Lead::STAGES[$l->stage], "Score {$l->score}", $l->service?->name, $next ? "Next: {$next->body}".($next->due_on ? " ({$next->due_on->format('j M')})" : '') : ($l->isOpen() ? 'Nothing planned' : null)]))];
    }

    /** @return array{says: string, rows: list<Row>} */
    private function story(string $ref): array
    {
        $l = self::lead($ref);
        if ($l === null) {
            return ['says' => 'I found no lead with that reference.', 'rows' => []];
        }
        $talks = Activity::query()->where('lead_id', $l->id)->whereIn('kind', Activity::REPLIES)->latest('happened_at');
        $last = (clone $talks)->first();
        $says = [Lead::STAGES[$l->stage].' since '.$l->stage_at->timezone('Africa/Johannesburg')->format('j F').'.', "The score is {$l->score}.", $l->service ? "They need {$l->service->name}." : 'The need is not clear yet.', $l->owner ? "{$l->owner->name} looks after them." : 'Nobody looks after them yet.'];
        $says[] = $last ? 'We last spoke on '.$last->happened_at->timezone('Africa/Johannesburg')->format('j F').', by '.mb_strtolower(Activity::KINDS[$last->kind]).', '.(($n = $talks->count()) === 1 ? 'once' : "{$n} times").' in all.' : 'We have not spoken yet.';
        $says[] = $l->next ? "Next: {$l->next->body}".($l->next->due_on ? ', due '.$l->next->due_on->format('j F') : '').'.' : ($l->isOpen() ? 'Nothing is planned.' : '');
        if ($this->settings->get('assistant.notes') === 'on') {
            $notes = array_slice(array_filter($this->timeline->for('lead_id', $l->id), fn (array $t): bool => trim((string) $t['body']) !== ''), 0, 8);
            $says[] = "\nLatest on their story:\n".implode("\n", array_map(fn (array $t): string => "- {$t['title']}: ".Str::limit((string) $t['body'], 300), $notes));
        }

        return ['says' => trim(implode(' ', array_filter($says))), 'rows' => [self::row($l)]];
    }

    public static function lead(string $ref): ?Lead
    {
        return Lead::query()->with(['person', 'company', 'service', 'owner', 'next'])->where('reference', mb_strtoupper(trim($ref)))->first();
    }

    /** @return array{says: string, rows: list<Row>} */
    private function meetings(bool $week): array
    {
        $end = $week ? now()->addDays(7) : now('Africa/Johannesburg')->endOfDay()->utc();
        $all = $this->u->allows(Permission::MeetingsManage) || $this->u->allows(Permission::LeadsEdit);
        $q = Booking::query()->with(['enquiry', 'host.user'])->where('status', 'booked')->whereBetween('starts_at', [now(), $end])->when(! $all, fn ($w) => $w->whereHas('host', fn ($h) => $h->where('user_id', $this->u->id)))->orderBy('starts_at')->limit(12)->get();
        $rows = [];
        foreach ($q as $b) {
            $rows[] = ['href' => '/hq/meetings', 'title' => $b->enquiry->name, 'names' => [$b->enquiry->name, $b->host->user->name], 'line' => $b->whenText().', with '.$b->host->user->name];
        }

        return ['says' => $rows === [] ? ($week ? 'No calls in the next seven days.' : 'No more calls today.') : ($week ? 'Calls in the next seven days.' : 'Calls still to come today.'), 'rows' => $rows];
    }

    /** @return array{says: string, rows: list<Row>} */
    private function invoices(string $show): array
    {
        $day = now('Africa/Johannesburg')->toDateString();
        $q = Invoice::query()->whereIn('state', ['issued', 'part'])->when($show !== 'open', fn ($w) => $w->where('due_on', '<', $day));
        $sum = (int) (clone $q)->sum('balance_cents');
        $n = (clone $q)->count();
        $rows = [];
        foreach ($q->with(['lead.person', 'lead.company'])->orderBy('due_on')->limit(10)->get() as $i) {
            $name = $i->lead->company->name ?? $i->lead->person->name;
            $rows[] = ['href' => "/hq/invoices/{$i->id}", 'title' => "{$i->number}, {$name}", 'names' => array_values(array_filter([$i->lead->person->name, $i->lead->company?->name])), 'line' => Sums::exact($i->balance_cents).' open, due '.$i->due_on?->format('j F')];
        }

        return ['says' => $n === 0 ? ($show === 'open' ? 'Every invoice is paid.' : 'No invoice is late.') : ($show === 'open' ? '' : 'Late: ').($n === 1 ? 'one invoice' : "{$n} invoices").', '.Sums::exact($sum).' in all.', 'rows' => $rows];
    }

    /** @return array{says: string, rows: list<Row>} */
    private function proposals(string $show): array
    {
        $rows = [];
        foreach (Proposal::query()->with(['lead.person', 'lead.company'])->where('status', $show === 'review' ? 'review' : 'sent')->orderBy('sent_at')->limit(10)->get() as $p) {
            $rows[] = ['href' => "/hq/proposals/{$p->id}", 'title' => "{$p->reference}, ".($p->lead->company->name ?? $p->lead->person->name), 'names' => array_values(array_filter([$p->lead->person->name, $p->lead->company?->name])), 'line' => "{$p->title}, ".Sums::exact($p->total_cents).($p->valid_until ? '. Open until '.$p->valid_until->format('j F') : '').($p->opens ? '. They opened it' : '')];
        }

        return ['says' => $rows === [] ? ($show === 'review' ? 'No proposal waits for approval.' : 'No proposal is with a client.') : ($show === 'review' ? 'These wait for approval.' : 'These are with clients.'), 'rows' => $rows];
    }

    /** @return array{says: string, rows: list<Row>} */
    private function work(string $show): array
    {
        $day = now('Africa/Johannesburg')->toDateString();
        $rows = [];
        foreach ($this->access->list($this->u)->whereNull('closed_at')->when($show === 'late', fn ($q) => $q->where('due_on', '<', $day))->with(['lead.person', 'lead.company'])->orderBy('due_on')->limit(10)->get() as $e) {
            $rows[] = ['href' => "/hq/engagements/{$e->id}", 'title' => "{$e->title}, {$e->client()}", 'names' => array_values(array_filter([$e->lead->person->name, $e->lead->company?->name])), 'line' => Engagement::STAGES[$e->stage].($e->due_on ? '. Finish by '.$e->due_on->format('j F') : '').($e->next_step ? ". Next: {$e->next_step}" : '')];
        }

        return ['says' => $rows === [] ? ($show === 'late' ? 'No work is late.' : 'You have no open work.') : ($show === 'late' ? 'This work is past its finish day.' : 'This is the open work.'), 'rows' => $rows];
    }
}
