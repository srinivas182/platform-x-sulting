<?php

use App\Modules\Billing\Invoicing;
use App\Modules\Billing\Ledger;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalogue\Models\Sector;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Models\CheckResult;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Engagements\Models\Engagement;
use App\Modules\Engagements\Models\Value;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Reports\Insights;
use App\Modules\Reports\Models\ReportMail;
use App\Modules\Reports\Numbers;
use App\Modules\Reports\Period;
use App\Modules\Reports\ReportMailer;
use App\Modules\Reports\ReportPaper;
use App\Modules\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-06-15 09:00', 'Africa/Johannesburg'));
    Mail::fake();
    $this->artisan('site:install');
});

function buyer(string $company, array $more = []): Lead
{
    $c = Company::create(['name' => $company]);
    $l = Lead::create(['reference' => 'L-'.fake()->unique()->numerify('######'), 'person_id' => Person::create(['name' => "Owner of {$company}", 'company_id' => $c->id])->id, 'company_id' => $c->id, 'service_id' => Service::query()->value('id'), 'stage_at' => now(), ...$more]);
    isset($more['created_at']) && $l->forceFill(['created_at' => $more['created_at']])->saveQuietly();

    return $l;
}

/** An invoice of some rand before 15% VAT, paid on a day. */
function takes(Lead $l, int $net, string $day, bool $pay = true): Invoice
{
    $i = app(Invoicing::class)->draft($l, 'extra', 'Work', [['text' => 'Work', 'qty' => 1, 'each' => $net * 100]], 15, $net * 100, $net * 15, null);
    $i->update(['number' => 'INV-'.fake()->unique()->numerify('#####'), 'state' => 'issued', 'issued_on' => $day, 'due_on' => $day]);
    if ($pay) {
        app(Ledger::class)->record($i, 'bank', $i->total_cents, CarbonImmutable::parse($day), null);
    }

    return $i->refresh();
}

function number(string $key, string $period = '30'): ?float
{
    return app(Numbers::class)->value($key, Period::of($period))['value'];
}

test('periods are whole South African days and compare with the same length before', function () {
    $p = Period::of('30');
    expect($p->days())->toBe(['2027-05-17', '2027-06-15'])->and($p->previous()->days())->toBe(['2027-04-17', '2027-05-16'])->and($p->moments()[0])->toBe('2027-05-16 22:00:00');
    expect(Period::of('month')->previous()->days())->toBe(['2027-05-01', '2027-05-15'])->and(Period::of('before')->days())->toBe(['2027-05-01', '2027-05-31'])->and(Period::of('before')->previous()->days())->toBe(['2027-04-01', '2027-04-30'])->and(Period::of('nonsense')->id)->toBe('30');
});

test('money numbers match a sum by hand', function () {
    $a = buyer('Alpha');
    $b = buyer('Beta');
    takes($a, 30000, '2027-06-01');
    $i = takes($b, 10000, '2027-06-10');
    takes($a, 5000, '2027-05-01');
    app(Ledger::class)->refund($i, 575000, now(), 'bank', 'Part back');
    // Cash: 34,500 + 11,500 − 5,750 = 40,250. Without VAT: 30,000 + 10,000 − 5,000 = 35,000.
    expect(number('cash'))->toBe(40250.0)->and(number('income'))->toBe(35000.0)->and(app(Numbers::class)->value('income', Period::of('30'))['before'])->toBe(5000.0);
    // Alpha: 35,000 of 40,000 in twelve months = 87.5%.
    expect(number('biggest'))->toBe(87.5);
    takes($b, 2000, '2027-06-14', false);
    takes($b, 1000, '2027-06-20', false);
    // 2,300 + 1,150 never paid, and 5,750 paid back without a credit note, so it is owed again.
    expect(number('open'))->toBe(9200.0)->and(number('late'))->toBe(8050.0);
    $this->actingAs(staff('finance'))->get('/hq/invoices')->assertInertia(fn (Assert $p) => $p->where('sums.owed', 9200)->where('sums.overdue', 8050));
});

test('the margin takes off costs and commission', function () {
    $a = buyer('Alpha');
    takes($a, 30000, '2027-06-01');
    $e = Engagement::create(['reference' => 'X-1', 'lead_id' => $a->id, 'title' => 'Review', 'stage_at' => now()]);
    $this->actingAs(staff('sales'))->post('/hq/costs', [])->assertForbidden();
    $this->actingAs(staff('finance'))->post('/hq/costs', ['engagement_id' => $e->id, 'text' => 'Partner fee', 'amount' => '4500.50', 'spent_on' => '2027-06-05'])->assertSessionHasNoErrors();
    DB::table('commissions')->insert(['person_id' => $a->person_id, 'role' => 'affiliate', 'lead_id' => $a->id, 'invoice_id' => Invoice::query()->value('id'), 'payment_id' => DB::table('payments')->value('id'), 'deal' => 'x', 'paid_cents' => 1, 'base_cents' => 1, 'rate' => 1, 'raw_cents' => 100000, 'amount_cents' => 100000, 'available_on' => now(), 'created_at' => now(), 'updated_at' => now()]);
    expect(number('margin'))->toBe(24499.5);
});

test('sales numbers match a count by hand', function () {
    buyer('One', ['stage' => 'won']);
    buyer('Two', ['stage' => 'lost', 'lost_reason' => 'x']);
    buyer('Three', ['stage' => 'lost', 'lost_reason' => 'x']);
    buyer('Four', ['value_cents' => 5000000]);
    buyer('Five', ['value_cents' => 2500000, 'created_at' => now()->subDays(45)]);
    // Two working hours, and then a weekend that does not count: Friday 16:00 to Monday 09:00.
    buyer('Six', ['created_at' => CarbonImmutable::parse('2027-06-11 16:00', 'Africa/Johannesburg')->utc(), 'first_reply_at' => CarbonImmutable::parse('2027-06-14 09:00', 'Africa/Johannesburg')->utc()]);
    expect(number('leads'))->toBe(5.0)->and(number('clients'))->toBe(1.0)->and(number('win'))->toBe(33.33)->and(number('pipeline'))->toBe(75000.0)->and(number('reply'))->toBe(2.0);
});

test('value is never mixed: every year apart from one time, found apart from realised', function () {
    $e = Engagement::create(['reference' => 'X-1', 'lead_id' => buyer('Alpha')->id, 'title' => 'Review', 'stage_at' => now()]);
    $v = fn (array $m) => DB::table('engagement_values')->insert(['engagement_id' => $e->id, 'title' => 'x', 'kind' => 'saving', 'start' => 'x', 'method' => 'x', 'owner_name' => 'x', 'found_cents' => 1000000, 'created_at' => now(), 'updated_at' => now(), 'often' => 'year', 'status' => 'found', ...$m]);
    $v([]);
    $v(['often' => 'once', 'found_cents' => 300000]);
    $v(['status' => 'rejected']);
    expect(number('found_year'))->toBe(10000.0)->and(number('found_once'))->toBe(3000.0)->and(number('realised_year'))->toBe(0.0)->and(Value::query()->count())->toBe(3);
});

test('every number on every report opens its own records, and they add up to it', function () {
    takes(buyer('Alpha', ['stage' => 'won']), 30000, '2027-06-01');
    $this->actingAs(staff());
    foreach (Numbers::VIEWS as $view => $keys) {
        $this->get("/hq/reports?view={$view}&period=90")->assertOk()->assertInertia(fn (Assert $p) => $p->has('numbers', count($keys)));
        foreach ($keys as $k) {
            $this->get("/hq/reports/{$k}?period=90&view={$view}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('number.value', fn ($v) => (float) $v === (float) Numbers::sum(Numbers::all()[$k]['add'] ?? 'sum', app(Numbers::class)->rows($k, Period::of('90')))));
        }
    }
    expect(array_diff(array_keys(Numbers::all()), array_merge(...array_values(Numbers::VIEWS))))->toBe([]);
});

test('each role sees its own reports and numbers', function () {
    $this->actingAs(staff('marketing'))->get('/hq/reports')->assertInertia(fn (Assert $p) => $p->where('view', 'marketing')->where('views', ['marketing' => 'Marketing'])->missing('splits.affiliate')->where('costs', null));
    foreach (['/hq/reports?view=finance', '/hq/reports/cash', '/hq/reports.csv?number=margin', '/hq/reports.pdf?view=founder'] as $url) {
        $this->get($url)->assertForbidden();
    }
    $this->get('/hq/reports?by=affiliate')->assertInertia(fn (Assert $p) => $p->where('by', 'from'));
    $this->put('/hq/reports/mail', ['view' => 'finance', 'every' => 'week'])->assertSessionHasErrors('view');
    $this->actingAs(staff('consultant'))->get('/hq/reports')->assertForbidden();
    $this->get('/hq/reports/leads')->assertForbidden();
    $this->actingAs(staff('finance'))->get('/hq/reports/cash')->assertOk();
});

test('income goes to the service, sector and source it came from', function () {
    $s = Sector::query()->orderBy('position')->first();
    $l = buyer('Alpha', ['stage' => 'won', 'source' => ['channel' => 'newsletter', 'campaign' => 'abc']]);
    $l->company?->update(['sector_id' => $s?->id]);
    takes($l, 30000, '2027-06-01');
    // An old lead that pays now brings income but is not a new lead.
    takes(buyer('Old', ['created_at' => now()->subYear(), 'service_id' => null, 'source' => ['how' => 'Met at a fair']]), 1000, '2027-06-02');
    $c = fn (string $by): array => app(Numbers::class)->compare($by, Period::of('30'));
    expect($c('service'))->toBe([['name' => Service::query()->firstOrFail()->name, 'leads' => 1, 'clients' => 1, 'income' => 30000.0], ['name' => 'Not chosen yet', 'leads' => 0, 'clients' => 0, 'income' => 1000.0]])
        ->and($c('sector')[0]['name'])->toBe($s?->name)->and(array_column($c('from'), 'name'))->toBe(['Newsletter', 'Added by hand'])->and($c('campaign'))->toHaveCount(1);
});

test('visits are counted without knowing who came', function () {
    $ua = ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/130'];
    $this->withHeaders($ua)->get('/contact?utm_source=LinkedIn')->assertOk();
    $this->withHeaders($ua)->get('/checks')->assertOk();
    $this->withHeaders(['User-Agent' => 'Googlebot'])->get('/checks');
    $this->withHeaders($ua)->get('/results/'.str_repeat('a', 40));
    $rows = DB::table('page_views')->orderBy('id')->get(['path', 'channel', 'views', 'visits'])->map(fn ($r) => (array) $r)->all();
    expect($rows)->toBe([['path' => '/contact', 'channel' => 'linkedin', 'views' => 1, 'visits' => 1], ['path' => '/checks', 'channel' => 'linkedin', 'views' => 1, 'visits' => 0]])->and(number('visits'))->toBe(1.0);
    $this->actingAs(staff())->withHeaders($ua)->get('/checks');
    expect((int) DB::table('page_views')->sum('views'))->toBe(2);
});

test('a sector stays closed until enough companies took part', function () {
    $check = Check::query()->firstOrFail();
    $v = $check->versions()->create(['number' => 1, 'definition' => $check->definition, 'approved_by' => staff()->id, 'approver_name' => 'A', 'approver_role' => 'x', 'created_at' => now()]);
    $s = Sector::query()->orderBy('position')->firstOrFail();
    $add = function (int $n, int $score) use ($v, $s): void {
        $c = Company::query()->firstOrCreate(['name' => "Company {$n}"], ['sector_id' => $s->id]);
        $e = Enquiry::create(['reference' => 'E-'.fake()->unique()->numerify('######'), 'name' => "P {$n}", 'email' => "p{$n}@c{$n}.example", 'company' => "Company {$n}", 'message' => 'Hello there', 'source' => [], 'may_market' => false, 'consent_text' => '']);
        CheckResult::create(['token' => fake()->unique()->sha1(), 'check_version_id' => $v->id, 'sector_id' => $s->id, 'enquiry_id' => $e->id, 'answers' => [], 'result' => ['score' => $score, 'areas' => [['id' => 'price', 'label' => 'Price', 'score' => $score], ['id' => 'risk', 'label' => 'Risk', 'score' => 90]]], 'source' => [], 'created_at' => now()]);
    };
    foreach (range(1, 9) as $n) {
        $add($n, 40);
    }
    // The same company again does not make the group larger.
    $add(9, 60);
    expect(app(Insights::class)->all()['sectors'][0])->toMatchArray(['companies' => 9, 'score' => null, 'weak' => null]);
    $add(10, 20);
    // Eight at 40, one now at 60, one at 20: 400 / 10 = 40.
    expect(app(Insights::class)->all()['sectors'][0])->toMatchArray(['companies' => 10, 'score' => 40, 'weak' => 'Price']);
    app(Settings::class)->change('insights.minimum', 1, now(), null, staff());
    expect(app(Insights::class)->all()['need'])->toBe(5);
});

test('files are safe to open, recorded and hold no names in the PDF', function () {
    takes(buyer('=Evil Ltd'), 30000, '2027-06-01');
    $this->actingAs(staff());
    $csv = $this->get('/hq/reports.csv?number=biggest')->assertOk()->streamedContent();
    expect($csv)->toContain("'=Evil Ltd", '100');
    expect($this->get('/hq/reports.csv?view=finance')->streamedContent())->toContain('Cash received', '34500', 'Service,"New leads"');
    expect(substr((string) $this->get('/hq/reports.pdf?view=founder')->assertOk()->getContent(), 0, 4))->toBe('%PDF');
    $this->assertDatabaseHas('audit_entries', ['action' => 'exported']);
});

test('a report goes by email on its day, only while the person may see it', function () {
    $f = staff('finance');
    $gone = staff('sales');
    $this->actingAs($f)->put('/hq/reports/mail', ['view' => 'finance', 'every' => 'month'])->assertSessionHasNoErrors();
    ReportMail::create(['user_id' => $gone->id, 'view' => 'finance', 'every' => 'week', 'next_on' => '2027-06-21']);
    $this->artisan('reports:send');
    Mail::assertNothingQueued();
    $this->travelTo(CarbonImmutable::parse('2027-07-01 06:00', 'Africa/Johannesburg'));
    $this->artisan('reports:send');
    $this->artisan('reports:send');
    Mail::assertQueued(ReportMailer::class, 1);
    Mail::assertQueued(ReportMailer::class, fn ($m) => $m->hasTo($f->email) && str_contains($m->render(), 'totals only') && count($m->attachments()) === 1);
    expect(ReportMail::query()->sole()->next_on->format('Y-m-d'))->toBe('2027-08-01')->and(substr(app(ReportPaper::class)->make('finance', Period::of('before')), 0, 4))->toBe('%PDF');
});

test('the quick sums in the database give exactly what the records add up to', function () {
    mt_srand(3);
    for ($n = 0; $n < 40; $n++) {
        $at = now()->subDays(mt_rand(0, 70));
        $l = buyer("Company {$n}", ['stage' => ['new', 'won', 'lost'][$n % 3], 'stage_at' => $at, 'value_cents' => $n % 4 ? mt_rand(1, 999999) : null, 'created_at' => $at, 'first_reply_at' => $n % 2 ? $at->copy()->addMinutes(mt_rand(1, 3000)) : null]);
        $i = takes($l, mt_rand(1, 9000), $at->toDateString(), $n % 5 !== 0);
        $n % 5 && $n % 7 === 1 && app(Ledger::class)->refund($i, mt_rand(1, 100), $at, 'bank', 'x');
        $e = Engagement::create(['reference' => "X-{$n}", 'lead_id' => $l->id, 'title' => 'x', 'stage_at' => now()]);
        DB::table('work_costs')->insert(['engagement_id' => $e->id, 'text' => 'x', 'cents' => mt_rand(1, 9999), 'spent_on' => $at->toDateString(), 'by_name' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    }
    $quick = 0;
    foreach (Numbers::all() as $key => $d) {
        foreach (['30', '90', 'before'] as $period) {
            $rows = app(Numbers::class)->rows($key, Period::of($period));
            if (($q = app(Numbers::class)->quick($key, Period::of($period))) !== null) {
                expect($q)->toBe([Numbers::sum($d['add'] ?? 'sum', $rows), count($rows)], $key);
                $quick++;
            }
        }
    }
    expect($quick)->toBe(36)->and(array_sum(array_column(app(Numbers::class)->compare('service', Period::of('90')), 'income')))->toBe(number('income', '90'));
});
