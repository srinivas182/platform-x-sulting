<?php

namespace App\Modules\Reports\Http;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Crm\Needs;
use App\Modules\Engagements\Models\Engagement;
use App\Modules\Identity\Permission;
use App\Modules\Reports\Insights;
use App\Modules\Reports\Models\ReportMail;
use App\Modules\Reports\Models\WorkCost;
use App\Modules\Reports\Numbers;
use App\Modules\Reports\Period;
use App\Modules\Reports\ReportPaper;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController
{
    public function __construct(private Numbers $numbers) {}

    public function index(Request $request, Needs $needs, Insights $insights): Response
    {
        $u = $this->user($request);
        $views = self::views($u);
        $view = $this->view($request, $views);
        $p = Period::of($request->string('period')->value());
        $by = $this->split($request, $u, $view);
        $all = Numbers::all();

        return Inertia::render('hq/reports', [
            'view' => $view, 'views' => array_intersect_key(Numbers::NAMES, array_flip($views)), 'period' => $p->id, 'periods' => Period::CHOICES, 'text' => $p->text(), 'before' => $p->before(),
            'numbers' => array_map(fn (string $k): array => ['key' => $k, 'label' => $all[$k]['label'], 'unit' => $all[$k]['unit'], 'how' => $all[$k]['how'], 'now' => ! empty($all[$k]['now']), ...$this->numbers->value($k, $p)], Numbers::VIEWS[$view]),
            'path' => in_array($view, ['founder', 'sales', 'marketing'], true) ? array_map(fn (array $s): array => [...$s, 'key' => $s['key'] && in_array($s['key'], Numbers::VIEWS[$view], true) ? $s['key'] : null], $this->numbers->path($p)) : null,
            'months' => match ($view) {
                'founder', 'finance' => ['label' => 'Cash received each month', 'unit' => 'money', 'rows' => $this->numbers->months('cash')], 'sales', 'marketing' => ['label' => 'New leads each month', 'unit' => 'count', 'rows' => $this->numbers->months('leads')], default => null
            },
            'splits' => $view === 'delivery' ? [] : self::splits($u), 'by' => $by, 'compare' => $view === 'delivery' ? [] : $this->numbers->compare($by, $p),
            'needs' => $view === 'founder' ? $needs->for($u, 6) : null, 'insights' => $view === 'marketing' ? $insights->all() : null,
            'costs' => $view === 'finance' ? ['missing' => $this->numbers->withoutCosts(), 'may' => $u->allows(Permission::BillingEdit), 'work' => Engagement::query()->with(['lead.person', 'lead.company'])->latest('id')->limit(200)->get()->map(fn (Engagement $e): array => ['id' => $e->id, 'name' => "{$e->client()}, {$e->title}"])] : null,
            'mail' => ReportMail::query()->where('user_id', $u->id)->where('view', $view)->value('every'),
        ]);
    }

    /** The records behind one number. */
    public function show(Request $request, string $key): Response
    {
        $d = $this->may($request, $key);
        $p = Period::of($request->string('period')->value());
        $v = $this->numbers->value($key, $p);
        $rows = $this->numbers->rows($key, $p, 500);

        return Inertia::render('hq/report', ['number' => ['key' => $key, 'label' => $d['label'], 'unit' => $d['unit'], 'how' => $d['how'], 'now' => ! empty($d['now']), 'add' => $d['add'] ?? 'sum', 'value' => $v['value']], 'rows' => array_slice($rows, 0, 500), 'n' => $v['n'], 'period' => $p->id, 'text' => $p->text(), 'back' => $request->string('view')->value()]);
    }

    /** One number with its records, or a whole report, for a spreadsheet. */
    public function csv(Request $request): StreamedResponse
    {
        $p = Period::of($request->string('period')->value());
        $key = $request->string('number')->value();
        $u = $this->user($request);
        if ($key !== '') {
            $d = $this->may($request, $key);
            $lines = [['Record', 'About', $d['label']], ...array_map(fn (array $r): array => [$r['title'], $r['line'], $r['value']], $this->numbers->rows($key, $p))];
            $name = $key;
        } else {
            $name = $this->view($request, self::views($u));
            $all = Numbers::all();
            $lines = [['Number', $p->text(), 'Before', 'How it is worked out']];
            foreach (Numbers::VIEWS[$name] as $k) {
                $v = $this->numbers->value($k, $p);
                $lines[] = [$all[$k]['label'], $v['value'] ?? '', $v['before'] ?? '', $all[$k]['how']];
            }
            if ($name !== 'delivery') {
                $by = $this->split($request, $u, $name);
                $lines = [...$lines, [], [Numbers::SPLITS[$by], 'New leads', 'New clients', 'Income'], ...array_map(array_values(...), $this->numbers->compare($by, $p))];
            }
        }
        Audit::record('Reports', 'exported', "Downloaded the {$name} report", money: true);
        $safe = fn (mixed $v): string => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'{$v}" : (string) $v;

        return response()->streamDownload(function () use ($lines, $safe): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($lines as $l) {
                fputcsv($out, array_map($safe, $l), escape: '');
            }
            fclose($out);
        }, "{$name}-".now('Africa/Johannesburg')->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=utf-8', 'Cache-Control' => 'private, no-store']);
    }

    public function pdf(Request $request, ReportPaper $paper): HttpResponse
    {
        $view = $this->view($request, self::views($this->user($request)));
        Audit::record('Reports', 'exported', "Downloaded the {$view} report as PDF", money: true);

        return response($paper->make($view, Period::of($request->string('period')->value())), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"{$view}-report.pdf\"", 'Cache-Control' => 'private, no-store']);
    }

    /** People ask for their own emails only. */
    public function mail(Request $request): RedirectResponse
    {
        $u = $this->user($request);
        $d = $request->validate(['view' => ['required', Rule::in(self::views($u))], 'every' => 'nullable|in:week,month']);
        if (empty($d['every'])) {
            ReportMail::query()->where('user_id', $u->id)->where('view', $d['view'])->delete();

            return back()->with('success', 'You get no more emails for this report.');
        }
        ReportMail::query()->updateOrCreate(['user_id' => $u->id, 'view' => $d['view']], ['every' => $d['every'], 'next_on' => self::next($d['every'])->toDateString()]);

        return back()->with('success', $d['every'] === 'week' ? 'You get it every Monday morning.' : 'You get it on the first day of every month.');
    }

    public function cost(Request $request): RedirectResponse
    {
        $d = $request->validate(['engagement_id' => 'required|exists:engagements,id', 'text' => 'required|string|max:200', 'amount' => 'required|numeric|min:0.01|max:100000000|decimal:0,2', 'spent_on' => 'required|date_format:Y-m-d|before_or_equal:today'], ['engagement_id.required' => 'Choose the work.', 'text.required' => 'Say what it was for.', 'amount.required' => 'Fill in the amount.']);
        $c = WorkCost::create(['engagement_id' => $d['engagement_id'], 'text' => $d['text'], 'cents' => (int) round($d['amount'] * 100), 'spent_on' => $d['spent_on'], 'by_name' => $this->user($request)->name]);
        Audit::record('Reports', 'cost', "Recorded a cost of R{$d['amount']} on {$c->engagement->reference}", $c, money: true);

        return back()->with('success', 'Recorded. The margin is worked out again.');
    }

    public static function next(string $every): CarbonImmutable
    {
        $d = CarbonImmutable::now('Africa/Johannesburg')->startOfDay();

        return $every === 'week' ? $d->next('Monday') : $d->startOfMonth()->addMonth();
    }

    /** @return list<string> */
    public static function views(User $u): array
    {
        return array_values(array_filter(array_keys(Numbers::VIEWS), fn (string $v): bool => $u->allows(Permission::from("reports.{$v}"))));
    }

    /** @return array<string, string> names of sharers and agents only for people who may open those pages */
    private static function splits(User $u): array
    {
        return array_filter(Numbers::SPLITS, fn (string $k): bool => match ($k) {
            'affiliate' => $u->allows(Permission::ReferralsView), 'agent' => $u->allows(Permission::AgentsView), default => true
        }, ARRAY_FILTER_USE_KEY);
    }

    private function split(Request $request, User $u, string $view): string
    {
        $by = $request->string('by')->value();

        return isset(self::splits($u)[$by]) ? $by : ($view === 'marketing' ? 'from' : 'service');
    }

    /** @param list<string> $views */
    private function view(Request $request, array $views): string
    {
        abort_if($views === [], 403);
        $v = $request->string('view')->value();
        abort_if($v !== '' && isset(Numbers::VIEWS[$v]) && ! in_array($v, $views, true), 403);

        return in_array($v, $views, true) ? $v : $views[0];
    }

    /** @return array{label: string, unit: string, how: string, now?: bool, add?: string} */
    private function may(Request $request, string $key): array
    {
        $d = Numbers::all()[$key] ?? abort(404);
        $ok = array_filter(self::views($this->user($request)), fn (string $v): bool => in_array($key, Numbers::VIEWS[$v], true));
        abort_if($ok === [], 403);

        return $d;
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
