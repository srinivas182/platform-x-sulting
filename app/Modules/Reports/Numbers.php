<?php

namespace App\Modules\Reports;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Booking\Models\Booking;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Catalogue\Models\Sector;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Checks\Models\CheckResult;
use App\Modules\Commissions\Models\Commission;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\WorkingTime;
use App\Modules\Engagements\Models\Engagement;
use App\Modules\Engagements\Models\Feedback;
use App\Modules\Engagements\Models\Value;
use App\Modules\Messaging\Models\Outbox;
use App\Modules\Reports\Models\WorkCost;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Every number is the sum of the records behind it. The screen, the list you open and the file
 * all come from the same rows, so they can never disagree.
 *
 * @phpstan-type Row array{href: string|null, title: string, line: string, value: float}
 */
final class Numbers
{
    /** Which reports show which numbers. Someone who may open a report may open its numbers. */
    public const array VIEWS = [
        'founder' => ['cash', 'late', 'pipeline', 'clients', 'work', 'realised_year', 'biggest', 'margin'],
        'sales' => ['leads', 'pipeline', 'meetings', 'proposals', 'signed', 'clients', 'win', 'reply'],
        'marketing' => ['visits', 'checks', 'claimed', 'leads', 'sent', 'clicked', 'stopped'],
        'finance' => ['cash', 'income', 'open', 'late', 'margin', 'costs', 'commission', 'biggest'],
        'delivery' => ['work', 'behind', 'found_year', 'approved_year', 'realised_year', 'found_once', 'realised_once', 'happy'],
    ];

    public const array NAMES = ['founder' => 'Founder', 'sales' => 'Sales', 'marketing' => 'Marketing', 'finance' => 'Finance', 'delivery' => 'Client work'];

    /** @return array<string, array{label: string, unit: 'money'|'count'|'percent'|'hours'|'score', how: string, now?: bool, add?: 'mean'|'middle'|'top'}> */
    public static function all(): array
    {
        return [
            'cash' => ['label' => 'Cash received', 'unit' => 'money', 'how' => 'Every payment that arrived in this time, with VAT, less money we paid back.'],
            'income' => ['label' => 'Income', 'unit' => 'money', 'how' => 'Cash received without VAT. Each payment counts by its share of the invoice before VAT.'],
            'open' => ['label' => 'Waiting to be paid', 'unit' => 'money', 'now' => true, 'how' => 'What clients still owe on every invoice we sent, today. Money paid back without a credit note counts as owed again.'],
            'late' => ['label' => 'Overdue', 'unit' => 'money', 'now' => true, 'how' => 'What clients still owe on invoices past their due day, today.'],
            'margin' => ['label' => 'Gross margin', 'unit' => 'money', 'how' => 'Income, less the costs recorded on client work, less commission. Salaries and rent are not in it. It is only as complete as the costs you record.'],
            'costs' => ['label' => 'Direct costs', 'unit' => 'money', 'how' => 'Costs someone recorded on client work in this time, such as a partner’s fee.'],
            'commission' => ['label' => 'Commission earned', 'unit' => 'money', 'how' => 'Commission from client payments in this time, for sharers and agents. Cancelled lines do not count.'],
            'biggest' => ['label' => 'Largest client', 'unit' => 'percent', 'now' => true, 'add' => 'top', 'how' => 'The share of the last 12 months’ income that came from one client. Above 30% is a risk, because losing that client hurts.'],
            'pipeline' => ['label' => 'Open pipeline', 'unit' => 'money', 'now' => true, 'how' => 'The likely value staff typed on each open lead, today. A lead without a value counts as zero.'],
            'leads' => ['label' => 'New leads', 'unit' => 'count', 'how' => 'Leads that started in this time, from the website or added by hand.'],
            'meetings' => ['label' => 'Calls held', 'unit' => 'count', 'how' => 'Calls in this time that someone marked as held.'],
            'proposals' => ['label' => 'Proposals sent', 'unit' => 'count', 'how' => 'Proposals that went to a client for the first time in this time.'],
            'signed' => ['label' => 'Signed', 'unit' => 'money', 'how' => 'The value of proposals clients signed in this time, without VAT.'],
            'clients' => ['label' => 'New clients', 'unit' => 'count', 'how' => 'Leads that moved to Won in this time.'],
            'win' => ['label' => 'Win rate', 'unit' => 'percent', 'add' => 'mean', 'how' => 'Of the leads that closed in this time, the share we won. Open leads do not count.'],
            'reply' => ['label' => 'First reply', 'unit' => 'hours', 'add' => 'middle', 'how' => 'Working hours between a new lead and our first reply. This is the middle one: half were faster. Leads without a reply do not count.'],
            'visits' => ['label' => 'Website visits', 'unit' => 'count', 'how' => 'Times someone came to the website. One person who comes twice counts twice. We do not know who they are, and robots are left out as far as we can see them.'],
            'checks' => ['label' => 'Checks finished', 'unit' => 'count', 'how' => 'Free checks someone finished in this time, with or without leaving their details.'],
            'claimed' => ['label' => 'Left their details', 'unit' => 'count', 'how' => 'Finished checks where the person asked for the report.'],
            'sent' => ['label' => 'Campaign messages', 'unit' => 'count', 'how' => 'Campaign emails and WhatsApp messages that went out in this time.'],
            'clicked' => ['label' => 'Campaign clicks', 'unit' => 'count', 'how' => 'People who followed the link in a campaign email sent in this time. Each person counts once for each campaign.'],
            'stopped' => ['label' => 'Asked us to stop', 'unit' => 'count', 'how' => 'People who pressed the stop link in an email sent in this time.'],
            'work' => ['label' => 'Open client work', 'unit' => 'count', 'now' => true, 'how' => 'Client work that is not closed, today.'],
            'behind' => ['label' => 'Work behind plan', 'unit' => 'count', 'now' => true, 'how' => 'Open client work past the day it should be finished, today.'],
            'found_year' => ['label' => 'Value found, every year', 'unit' => 'money', 'how' => 'Yearly value our team wrote down in this time. Nobody has approved it yet, so it is an estimate.'],
            'approved_year' => ['label' => 'Value approved, every year', 'unit' => 'money', 'how' => 'Yearly value a client approved in this time.'],
            'realised_year' => ['label' => 'Value realised, every year', 'unit' => 'money', 'how' => 'Yearly value with a measured result that the client confirmed in this time.'],
            'found_once' => ['label' => 'Value found, one time', 'unit' => 'money', 'how' => 'One-time value our team wrote down in this time. It is an estimate.'],
            'realised_once' => ['label' => 'Value realised, one time', 'unit' => 'money', 'how' => 'One-time value with a measured result that the client confirmed in this time.'],
            'happy' => ['label' => 'Client score', 'unit' => 'score', 'add' => 'mean', 'how' => 'The average of the scores clients gave us in this time, from 1 to 5.'],
        ];
    }

    /**
     * The number, its records and the same number for the time before.
     *
     * @return array{value: float|null, before: float|null, n: int}
     */
    public function value(string $key, Period $p): array
    {
        $d = self::all()[$key] ?? throw new InvalidArgumentException("Unknown number {$key}");
        $one = function (Period $p) use ($key, $d): array {
            $rows = null;

            return $this->quick($key, $p) ?? [self::sum($d['add'] ?? 'sum', $rows = $this->rows($key, $p)), count($rows)];
        };
        [$value, $n] = $one($p);

        return ['value' => $value, 'before' => empty($d['now']) ? $one($p->previous())[0] : null, 'n' => $n];
    }

    /**
     * The same answer as adding up the records, worked out inside the database. A test compares the two.
     *
     * @return array{float|null, int}|null nothing when the records have to be read
     */
    public function quick(string $key, Period $p): ?array
    {
        $at = $p->moments();
        $days = $p->days();
        $get = $this->total(...);
        $leads = fn (): QueryBuilder => DB::table('leads');
        $owed = fn (): QueryBuilder => DB::table('invoices')->whereIn('state', ['issued', 'part']);

        switch ($key) {
            case 'cash': return $get($this->paid($p), 'sum('.self::SIGN.' * payments.amount_cents) / 100.0');
            case 'income': return $get($this->paid($p), 'sum('.self::SIGN.' * '.self::NET.') / 100.0');
            case 'open': return $get($owed(), 'sum(balance_cents) / 100.0');
            case 'late': return $get($owed()->where('due_on', '<', now('Africa/Johannesburg')->toDateString()), 'sum(balance_cents) / 100.0');
            case 'costs': return $get(DB::table('work_costs')->whereBetween('spent_on', $days), 'sum(cents) / 100.0');
            case 'commission': return $get(DB::table('commissions')->where('status', '!=', 'cancelled')->whereBetween('created_at', $at), 'sum(amount_cents) / 100.0');
            case 'margin':
                $parts = array_map(fn (string $k): array => $this->quick($k, $p) ?? [0.0, 0], ['income', 'costs', 'commission']);

                return [round($parts[0][0] - $parts[1][0] - $parts[2][0], 2), array_sum(array_column($parts, 1))];
            case 'pipeline': return $get(Lead::query()->open()->toBase(), 'sum(value_cents) / 100.0');
            case 'leads': return $get($leads()->whereBetween('created_at', $at), 'count(*)');
            case 'clients': return $get($leads()->where('stage', 'won')->whereBetween('stage_at', $at), 'count(*)');
            case 'win':
                [$v, $n] = $get($leads()->whereIn('stage', ['won', 'lost'])->whereBetween('stage_at', $at), "avg(case when stage = 'won' then 100.0 else 0 end)");

                return [$n ? $v : null, $n];
            case 'reply':
                $rows = $leads()->whereNotNull('first_reply_at')->whereBetween('created_at', $at)->get(['created_at', 'first_reply_at']);

                return [self::sum('middle', array_values($rows->map(fn (object $l): array => ['value' => round(WorkingTime::minutes(Carbon::parse($l->created_at), Carbon::parse($l->first_reply_at)) / 60, 1)])->all())), $rows->count()];
        }

        return null;
    }

    /**
     * @param  literal-string  $sum
     * @return array{float, int}
     */
    private function total(QueryBuilder $q, string $sum): array
    {
        $r = $q->selectRaw("coalesce({$sum}, 0) as v, count(*) as n")->first();

        return [round((float) ($r->v ?? 0), 2), (int) ($r->n ?? 0)];
    }

    private const string SIGN = "(case when payments.kind = 'refund' then -1 else 1 end)";

    /** The part of a payment that is not VAT, in the same whole cents as net() below. */
    private const string NET = '(case when invoices.total_cents > 0 then round(payments.amount_cents::numeric * invoices.net_cents / invoices.total_cents) else 0 end)';

    private function paid(Period $p): QueryBuilder
    {
        return DB::table('payments')->join('invoices', 'invoices.id', '=', 'payments.invoice_id')->where('payments.status', 'cleared')->whereBetween('payments.received_on', $p->days());
    }

    /** @param list<array{value: float, ...}> $rows */
    public static function sum(string $how, array $rows): ?float
    {
        $v = array_column($rows, 'value');
        if ($v === []) {
            return $how === 'sum' ? 0.0 : null;
        }
        if ($how === 'middle') {
            sort($v);
            $m = intdiv(count($v), 2);

            return round(count($v) % 2 ? $v[$m] : ($v[$m - 1] + $v[$m]) / 2, 1);
        }

        return round(match ($how) {
            'mean' => array_sum($v) / count($v), 'top' => max($v), default => array_sum($v)
        }, 2);
    }

    /** @return list<Row> the records, or only the first ones for a screen */
    public function rows(string $key, Period $p, ?int $limit = null): array
    {
        $at = $p->moments();
        $days = $p->days();
        $today = now('Africa/Johannesburg')->toDateString();
        $row = fn (?string $href, string $title, string $line, float|int $value): array => ['href' => $href, 'title' => $title, 'line' => $line, 'value' => (float) $value];

        return array_values(match ($key) {
            'cash', 'income' => $this->payments($p, $limit)->map(fn (Payment $x): array => $row("/hq/invoices/{$x->invoice_id}", "{$x->invoice->number}, ".self::client($x->invoice->lead), self::day($x->received_on).($x->kind === 'refund' ? ', paid back' : ''), ($x->kind === 'refund' ? -1 : 1) * ($key === 'cash' ? $x->amount_cents : self::net($x)) / 100))->all(),
            'open', 'late' => Invoice::query()->with(['lead.person', 'lead.company'])->whereIn('state', ['issued', 'part'])->when($key === 'late', fn ($q) => $q->where('due_on', '<', $today))->orderBy('due_on')->get()->map(fn (Invoice $i): array => $row("/hq/invoices/{$i->id}", "{$i->number}, ".self::client($i->lead), 'Due '.self::day($i->due_on), $i->balance_cents / 100))->all(),
            'margin' => [...$this->rows('income', $p), ...array_map(fn (array $r): array => [...$r, 'value' => -$r['value'], 'line' => "Cost. {$r['line']}"], $this->rows('costs', $p)), ...array_map(fn (array $r): array => [...$r, 'value' => -$r['value'], 'line' => "Commission. {$r['line']}"], $this->rows('commission', $p))],
            'costs' => WorkCost::query()->with(['engagement.lead.person', 'engagement.lead.company'])->whereBetween('spent_on', $days)->orderByDesc('spent_on')->get()->map(fn (WorkCost $c): array => $row("/hq/engagements/{$c->engagement_id}", "{$c->text}, {$c->engagement->client()}", self::day($c->spent_on), $c->cents / 100))->all(),
            'commission' => Commission::query()->with(['person', 'invoice'])->where('status', '!=', 'cancelled')->whereBetween('created_at', $at)->latest('id')->get()->map(fn (Commission $c): array => $row('/hq/commissions?show='.$c->status, $c->person->name.', '.$c->role, "From {$c->invoice->number}", $c->amount_cents / 100))->all(),
            'biggest' => $this->clients(),
            'pipeline' => Lead::query()->with(['person', 'company'])->open()->orderByRaw('value_cents desc nulls last')->limit($limit)->get()->map(fn (Lead $l): array => $row("/hq/leads/{$l->id}", self::client($l), Lead::STAGES[$l->stage].($l->value_cents === null ? ', no value yet' : ''), (int) $l->value_cents / 100))->all(),
            'leads' => Lead::query()->with(['person', 'company'])->whereBetween('created_at', $at)->latest('id')->limit($limit)->get()->map(fn (Lead $l): array => $row("/hq/leads/{$l->id}", self::client($l), self::day($l->created_at).', '.Lead::STAGES[$l->stage], 1))->all(),
            'clients' => Lead::query()->with(['person', 'company'])->where('stage', 'won')->whereBetween('stage_at', $at)->latest('stage_at')->limit($limit)->get()->map(fn (Lead $l): array => $row("/hq/leads/{$l->id}", self::client($l), 'Won '.self::day($l->stage_at), 1))->all(),
            'win' => Lead::query()->with(['person', 'company'])->whereIn('stage', ['won', 'lost'])->whereBetween('stage_at', $at)->latest('stage_at')->limit($limit)->get()->map(fn (Lead $l): array => $row("/hq/leads/{$l->id}", self::client($l), $l->stage === 'won' ? 'Won' : 'Lost: '.($l->lost_reason ?? 'no reason'), $l->stage === 'won' ? 100 : 0))->all(),
            'reply' => Lead::query()->with(['person', 'company'])->whereNotNull('first_reply_at')->whereBetween('created_at', $at)->latest('id')->limit($limit)->get()->map(fn (Lead $l): array => $row("/hq/leads/{$l->id}", self::client($l), 'Arrived '.self::day($l->created_at), round(WorkingTime::minutes($l->created_at, $l->first_reply_at ?? now()) / 60, 1)))->all(),
            'meetings' => Booking::query()->with(['enquiry', 'host.user'])->where('status', 'attended')->whereBetween('starts_at', $at)->latest('starts_at')->get()->map(fn (Booking $b): array => $row($b->enquiry->lead_id ? "/hq/leads/{$b->enquiry->lead_id}" : null, $b->enquiry->name, self::day($b->starts_at).', with '.$b->host->user->name, 1))->all(),
            'proposals' => Proposal::query()->with(['lead.person', 'lead.company'])->whereBetween('sent_at', $at)->latest('sent_at')->get()->map(fn (Proposal $x): array => $row("/hq/proposals/{$x->id}", "{$x->reference}, ".self::client($x->lead), Proposal::STATUSES[$x->status], 1))->all(),
            'signed' => Proposal::query()->with(['lead.person', 'lead.company'])->where('status', 'accepted')->whereBetween('accepted_at', $at)->latest('accepted_at')->get()->map(fn (Proposal $x): array => $row("/hq/proposals/{$x->id}", "{$x->reference}, ".self::client($x->lead), 'Signed '.self::day($x->accepted_at), ($x->subtotal_cents - $x->discount_cents) / 100))->all(),
            'visits' => DB::table('page_views')->whereBetween('day', $days)->where('visits', '>', 0)->selectRaw('path, sum(visits) as n')->groupBy('path')->orderByDesc('n')->get()->map(fn ($v): array => $row((string) $v->path, (string) $v->path === '/' ? 'Home' : (string) $v->path, 'The first page of the visit', (int) $v->n))->all(),
            'checks', 'claimed' => CheckResult::query()->with('version.check')->when($key === 'claimed', fn ($q) => $q->whereNotNull('enquiry_id'))->whereBetween('created_at', $at)->latest('id')->get()->groupBy(fn (CheckResult $r): string => $r->version->check->name)->map(fn ($g, string $name): array => $row('/hq/checks/'.$g->firstOrFail()->version->check->id, $name, 'Free check', $g->count()))->sortByDesc('value')->all(),
            'sent', 'clicked', 'stopped' => $this->campaigns($key, $at),
            'work', 'behind' => Engagement::query()->with(['lead.person', 'lead.company'])->whereNull('closed_at')->when($key === 'behind', fn ($q) => $q->where('due_on', '<', $today))->orderBy('due_on')->get()->map(fn (Engagement $e): array => $row("/hq/engagements/{$e->id}", "{$e->title}, {$e->client()}", Engagement::STAGES[$e->stage].($e->due_on ? ', finish by '.self::day($e->due_on) : ''), 1))->all(),
            'found_year', 'approved_year', 'realised_year', 'found_once', 'realised_once' => $this->worth($key, $at),
            'happy' => Feedback::query()->with(['engagement.lead.person', 'engagement.lead.company'])->whereNotNull('score')->whereBetween('answered_at', $at)->latest('answered_at')->get()->map(fn (Feedback $f): array => $row("/hq/engagements/{$f->engagement_id}?tab=people", $f->engagement->client(), (string) ($f->words ?? 'No words'), (int) $f->score))->all(),
            default => throw new InvalidArgumentException("Unknown number {$key}"),
        });
    }

    /**
     * From a visit to a payment. Each step counts what happened in the time, so it is not the same group of people.
     *
     * @return list<array{label: string, n: int, key: string|null}>
     */
    public function path(Period $p): array
    {
        $n = fn (string $k): int => (int) ($this->quick($k, $p)[0] ?? self::sum('sum', $this->rows($k, $p)));
        $opened = (int) DB::table('page_views')->whereBetween('day', $p->days())->where('path', 'like', '/checks/%')->sum('views');
        $paid = $this->paid($p)->where('payments.kind', 'payment')->distinct()->count('invoices.lead_id');

        return [['label' => 'Visits', 'n' => $n('visits'), 'key' => 'visits'], ['label' => 'Opened a check', 'n' => $opened, 'key' => null], ['label' => 'Finished a check', 'n' => $n('checks'), 'key' => 'checks'], ['label' => 'New leads', 'n' => $n('leads'), 'key' => 'leads'], ['label' => 'Calls held', 'n' => $n('meetings'), 'key' => 'meetings'], ['label' => 'Proposals sent', 'n' => $n('proposals'), 'key' => 'proposals'], ['label' => 'New clients', 'n' => $n('clients'), 'key' => 'clients'], ['label' => 'Clients who paid', 'n' => $paid, 'key' => null]];
    }

    public const array SPLITS = ['service' => 'Service', 'sector' => 'Sector', 'from' => 'Where they came from', 'campaign' => 'Campaign', 'card' => 'Share card', 'affiliate' => 'Sharer', 'agent' => 'Agent'];

    /**
     * Leads, clients and income side by side. Income belongs to the lead it was paid for.
     *
     * @return list<array{name: string, leads: int, clients: int, income: float}>
     */
    public function compare(string $by, Period $p): array
    {
        $at = $p->moments();
        $paid = $this->paid($p)->groupBy('invoices.lead_id')->selectRaw('invoices.lead_id as id, sum('.self::SIGN.' * '.self::NET.') as cents')->pluck('cents', 'id');
        // Plain rows, because a year can hold many thousands of leads.
        $leads = DB::table('leads')->leftJoin('companies', 'companies.id', '=', 'leads.company_id')
            ->where(fn ($q) => $q->whereBetween('leads.created_at', $at)->orWhere(fn ($w) => $w->where('stage', 'won')->whereBetween('stage_at', $at))->orWhereIn('leads.id', $this->paid($p)->select('invoices.lead_id')))
            ->get(['leads.id', 'leads.service_id', 'leads.agent_id', 'leads.source', 'leads.stage', 'leads.created_at', 'leads.stage_at', 'companies.sector_id']);
        $names = match ($by) {
            'service' => Service::query()->pluck('name', 'id'), 'sector' => Sector::query()->pluck('name', 'id'), 'campaign' => Campaign::query()->pluck('name', 'code'),
            'agent' => DB::table('agents')->join('people', 'people.id', '=', 'agents.person_id')->pluck('people.name', 'agents.id'),
            'card' => DB::table('referrals')->join('share_cards', 'share_cards.id', '=', 'referrals.card_id')->where('review', '!=', 'refused')->whereNotNull('lead_id')->pluck('share_cards.name', 'lead_id'),
            'affiliate' => DB::table('referrals')->join('share_links', 'share_links.id', '=', 'referrals.link_id')->join('people', 'people.id', '=', 'share_links.person_id')->where('review', '!=', 'refused')->whereNotNull('lead_id')->pluck('people.name', 'lead_id'),
            default => collect(),
        };
        $name = function (\stdClass $l) use ($by, $names): ?string {
            $source = in_array($by, ['campaign', 'from'], true) ? (array) json_decode((string) $l->source, true) : [];

            return match ($by) {
                'service' => $names[$l->service_id] ?? 'Not chosen yet', 'sector' => $names[$l->sector_id] ?? 'Not known', 'agent' => $names[$l->agent_id] ?? null, 'card', 'affiliate' => $names[$l->id] ?? null,
                'campaign' => isset($source['campaign']) ? ($names[$source['campaign']] ?? (string) $source['campaign']) : null,
                default => isset($source['how']) ? 'Added by hand' : self::channel($source['channel'] ?? $source['from'] ?? null),
            };
        };
        $sum = [];
        foreach ($leads as $l) {
            if (($k = $name($l)) === null) {
                continue;
            }
            $sum[$k] ??= ['leads' => 0, 'clients' => 0, 'cents' => 0];
            $sum[$k]['leads'] += $l->created_at >= $at[0] && $l->created_at <= $at[1] ? 1 : 0;
            $sum[$k]['clients'] += $l->stage === 'won' && $l->stage_at >= $at[0] && $l->stage_at <= $at[1] ? 1 : 0;
            $sum[$k]['cents'] += (int) ($paid[$l->id] ?? 0);
        }
        $out = [];
        foreach ($sum as $k => $x) {
            $out[] = ['name' => (string) $k, 'leads' => $x['leads'], 'clients' => $x['clients'], 'income' => round($x['cents'] / 100, 2)];
        }
        usort($out, fn (array $a, array $b): int => [$b['income'], $b['clients'], $b['leads']] <=> [$a['income'], $a['clients'], $a['leads']]);

        return $out;
    }

    /** The name people know a channel by. */
    private static function channel(?string $c): string
    {
        return match ($k = mb_strtolower(trim((string) $c))) {
            '', 'direct' => 'Straight to the website', 'linkedin' => 'LinkedIn', 'whatsapp' => 'WhatsApp', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', default => Str::ucfirst($k),
        };
    }

    /** @return list<array{month: string, value: float}> the last twelve months */
    public function months(string $key): array
    {
        $out = [];
        $m = CarbonImmutable::now('Africa/Johannesburg')->startOfMonth();
        for ($n = 11; $n >= 0; $n--) {
            $one = $m->subMonths($n);
            $out[] = ['month' => $one->format('M Y'), 'value' => (float) ($this->quick($key, Period::monthOf($one))[0] ?? self::sum('sum', $this->rows($key, Period::monthOf($one))))];
        }

        return $out;
    }

    /** Open jobs with no cost on record, so nobody trusts the margin too much. */
    public function withoutCosts(): int
    {
        return Engagement::query()->where('created_at', '>=', now()->subYear())->whereNotIn('id', WorkCost::query()->select('engagement_id'))->count();
    }

    /** @return Collection<int, Payment> */
    private function payments(Period $p, ?int $limit = null): Collection
    {
        return Payment::query()->with(['invoice.lead.person', 'invoice.lead.company'])->where('status', 'cleared')->whereBetween('received_on', $p->days())->orderByDesc('received_on')->orderByDesc('id')->limit($limit)->get()->toBase();
    }

    /** @return list<Row> */
    private function clients(): array
    {
        $sum = array_values($this->paid(Period::year())->join('leads', 'leads.id', '=', 'invoices.lead_id')->leftJoin('companies', 'companies.id', '=', 'leads.company_id')->join('people', 'people.id', '=', 'leads.person_id')
            ->groupByRaw("case when leads.company_id is null then 'p' || leads.person_id else 'c' || leads.company_id end")
            ->selectRaw('min(leads.company_id) as company, min(leads.person_id) as person, min(coalesce(companies.name, people.name)) as title, sum('.self::SIGN.' * '.self::NET.') as cents')
            ->get()->map(fn (object $r): array => ['href' => $r->company ? "/hq/clients/companies/{$r->company}" : "/hq/clients/people/{$r->person}", 'title' => (string) $r->title, 'cents' => (int) $r->cents])->all());
        $all = array_sum(array_column($sum, 'cents'));
        usort($sum, fn (array $a, array $b): int => $b['cents'] <=> $a['cents']);

        return $all <= 0 ? [] : array_map(fn (array $r): array => ['href' => $r['href'], 'title' => $r['title'], 'line' => 'R'.number_format($r['cents'] / 100, 0, '.', ',').' without VAT', 'value' => round($r['cents'] * 100 / $all, 1)], $sum);
    }

    /**
     * @param  array{string, string}  $at
     * @return list<Row>
     */
    private function campaigns(string $key, array $at): array
    {
        $field = ['sent' => 'sent_at', 'clicked' => 'clicked_at', 'stopped' => 'stopped_at'][$key];
        $n = Outbox::query()->whereNotNull('campaign_id')->where('status', 'sent')->whereBetween('sent_at', $at)->whereNotNull($field)->selectRaw('campaign_id, count(*) as n')->groupBy('campaign_id')->pluck('n', 'campaign_id');
        $out = [];
        foreach (Campaign::query()->whereKey($n->keys())->latest('id')->get() as $c) {
            $out[] = ['href' => "/hq/campaigns/{$c->id}", 'title' => $c->name, 'line' => $c->channel === 'email' ? 'Email' : 'WhatsApp', 'value' => (float) $n[$c->id]];
        }

        return $out;
    }

    /**
     * @param  array{string, string}  $at
     * @return list<Row>
     */
    private function worth(string $key, array $at): array
    {
        [$what, $often] = explode('_', $key);
        [$day, $cents] = ['found' => ['created_at', 'found_cents'], 'approved' => ['approved_at', 'approved_cents'], 'realised' => ['confirmed_at', 'result_cents']][$what];
        $out = [];
        foreach (Value::query()->with(['engagement.lead.person', 'engagement.lead.company'])->where('often', $often)->where('status', '!=', 'rejected')->when($what === 'realised', fn ($q) => $q->where('status', 'realised'))->whereBetween($day, $at)->latest($day)->get() as $v) {
            $out[] = ['href' => "/hq/engagements/{$v->engagement_id}?tab=value", 'title' => "{$v->title}, {$v->engagement->client()}", 'line' => Value::KINDS[$v->kind], 'value' => (int) $v->getAttribute($cents) / 100];
        }

        return $out;
    }

    /** The part of a payment that is not VAT. */
    private static function net(Payment $p): int
    {
        return $p->invoice->total_cents > 0 ? (int) round($p->amount_cents * $p->invoice->net_cents / $p->invoice->total_cents) : 0;
    }

    private static function client(Lead $l): string
    {
        return $l->company->name ?? $l->person->name;
    }

    private static function day(?\DateTimeInterface $d): string
    {
        return $d ? CarbonImmutable::instance($d)->setTimezone('Africa/Johannesburg')->format('j M Y') : 'no day';
    }
}
