<?php

use App\Modules\Audit\AuditEntry;
use App\Modules\Checks\Definition;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Models\CheckResult;
use App\Modules\Checks\Models\CheckVersion;
use App\Modules\Checks\Report;
use App\Modules\Checks\ReportMail;
use App\Modules\Checks\Scorer;
use App\Modules\Enquiries\EnquiryMail;
use App\Modules\Enquiries\Models\Enquiry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->artisan('site:install')->assertOk());

function check(string $slug = 'profit-leak-finder'): Check
{
    return Check::query()->with(['service', 'version'])->where('slug', $slug)->firstOrFail();
}
function approve(string $slug = 'profit-leak-finder', bool $live = true): Check
{
    $c = check($slug);
    test()->actingAs(staff('consultant'))->post("/hq/checks/{$c->id}/approve", ['role' => 'Pricing specialist', 'sure' => true, 'revision' => $c->revision])->assertSessionHasNoErrors();
    auth()->logout();
    if ($live) {
        $c->service->update(['live_at' => now()]);
    }

    return check($slug);
}
/** @return array<string, mixed> */
function profit(array $more = []): array
{
    return ['raised' => 'b', 'discount' => 'b', 'basis' => 'a', 'known' => 'c', 'biggest' => 'b', 'double' => 'c', 'margin' => 8, 'sales' => 60_000_000, ...$more];
}

test('the profit check gives the score worked out by hand', function () {
    // Price (55+50)/2=53, risk 70, value 35, cost (25+35)/2=30, scale 35.
    // 53*30 + 70*15 + 35*20 + 30*25 + 35*10 = 4440, divided by 100 = 44.
    $r = Scorer::score(check()->definition, profit(), null);
    expect(array_column($r['areas'], 'score', 'id'))->toBe(['price' => 53, 'risk' => 70, 'value' => 35, 'cost' => 30, 'scale' => 35])
        ->and($r['score'])->toBe(44)->and($r['band']['label'])->toBe('Room to improve')->and($r['gap']['id'])->toBe('cost')
        ->and($r['value']['low'])->toBe(600_000)->and($r['value']['high'])->toBe(1_200_000);
});

test('a skipped number never becomes a guess', function () {
    $r = Scorer::score(check()->definition, profit(['sales' => null, 'margin' => null]), null);
    expect($r['value'])->toBeNull()->and($r['noValue'])->not->toBeNull()->and(array_column($r['areas'], 'score', 'id')['cost'])->toBe(25);
});

test('all the best answers give 100 and all the worst stay low', function () {
    $best = Scorer::score(check()->definition, ['raised' => 'a', 'discount' => 'c', 'basis' => 'c', 'known' => 'a', 'biggest' => 'a', 'double' => 'a'], null);
    $worst = Scorer::score(check()->definition, ['raised' => 'c', 'discount' => 'a', 'basis' => 'd', 'known' => 'd', 'biggest' => 'd', 'agreement' => 'c', 'double' => 'd', 'margin' => 0], null);
    expect($best['score'])->toBe(100)->and($best['gap'])->toBeNull()->and($best['band']['tone'])->toBe('good')->and($worst['score'])->toBeLessThan(15)->and($worst['band']['tone'])->toBe('low');
});

test('the project estimate uses the two standard formulas', function () {
    $d = check('project-health-check')->definition;
    $a = ['changes' => 'b', 'risks' => 'b', 'moved' => 'a', 'compare' => 'a', 'finished' => 'a', 'person' => 'a', 'budget' => 100_000_000, 'spent' => 60, 'done' => 50];
    // 100m * (60% - 50%) = 10m. 100m * (60/50 - 1) = 20m. Pace 0.833, so cost = (100 + 58) / 2 = 79.
    $r = Scorer::score($d, $a, null);
    expect($r['value']['low'])->toBe(10_000_000)->and($r['value']['high'])->toBe(20_000_000)->and(array_column($r['areas'], 'score', 'id')['cost'])->toBe(79);
    expect(Scorer::score($d, [...$a, 'done' => 70], null)['value'])->toBeNull();
    expect(Scorer::score($d, [...$a, 'done' => 5], null)['noValue'])->toContain('too early');
    expect(Scorer::score($d, [...$a, 'spent' => 0, 'done' => 0], null)['value'])->toBeNull();
});

test('questions follow the sector and earlier answers', function () {
    $d = check()->definition;
    $ids = fn (array $a, ?string $s) => array_column(Scorer::visible($d, $a, $s), 'id');
    expect($ids(['biggest' => 'a'], null))->not->toContain('agreement')->not->toContain('variations')
        ->and($ids(['biggest' => 'd'], 'construction'))->toContain('agreement')->toContain('variations');
});

test('answers to hidden questions are dropped, and bad answers are refused', function () {
    $d = check()->definition;
    expect(Scorer::accept($d, profit(['agreement' => 'a', 'made-up' => 'x']), null))->not->toHaveKey('agreement')->not->toHaveKey('made-up');
    expect(fn () => Scorer::accept($d, profit(['raised' => 'zzz']), null))->toThrow(ValidationException::class);
    expect(fn () => Scorer::accept($d, profit(['margin' => 400]), null))->toThrow(ValidationException::class);
    expect(fn () => Scorer::accept($d, profit(['raised' => null]), null))->toThrow(ValidationException::class);
});

test('visitors cannot use a check before its scoring is approved and its service is live', function () {
    $this->get('/checks/profit-leak-finder')->assertNotFound();
    approve(live: false);
    $this->get('/checks/profit-leak-finder')->assertNotFound();
    $this->get('/checks')->assertInertia(fn (Assert $p) => $p->has('checks', 0));
    approve('project-health-check');
    $this->get('/checks/project-health-check')->assertOk();
    $this->get('/checks')->assertInertia(fn (Assert $p) => $p->has('checks', 1));
});

test('points and weights never reach the browser', function () {
    approve();
    $this->get('/checks/profit-leak-finder')->assertOk()->assertInertia(fn (Assert $p) => $p->missing('check.areas')->missing('check.questions.0.area')->missing('check.questions.0.options.0.points')->missing('check.questions.8.bands'));
});

test('a visitor sees the result first, then asks for the report', function () {
    Mail::fake();
    approve();
    $to = $this->post('/checks/profit-leak-finder', ['answers' => profit(), 'sector' => ''])->assertSessionHasNoErrors()->headers->get('Location');
    $r = CheckResult::query()->firstOrFail();
    expect($to)->toEndWith("/results/{$r->token}")->and(Enquiry::query()->count())->toBe(0);
    $this->get($to)->assertOk()->assertInertia(fn (Assert $p) => $p->where('result.score', 44)->where('claimed', false)->where('meta.index', false)->missing('answers'));
    $this->get("{$to}/report.pdf")->assertNotFound();
    $this->post($to, ['name' => 'Nomsa Khumalo', 'email' => 'nomsa@example.com', 'call' => true])->assertSessionHasNoErrors();
    $e = Enquiry::query()->firstOrFail();
    expect($e->message)->toBe('Finished the Profit Leak Finder and scored 44 out of 100. Biggest gap: Cost. Asked us to get in touch.')->and($r->fresh()->enquiry_id)->toBe($e->id);
    Mail::assertQueued(ReportMail::class, fn (ReportMail $m): bool => $m->hasTo('nomsa@example.com'));
    Mail::assertQueued(EnquiryMail::class, 1);
    $pdf = $this->get("{$to}/report.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($pdf->getContent())->toStartWith('%PDF');
    $this->get($to)->assertDontSee('Nomsa');
});

test('asking twice sends one report and makes one enquiry', function () {
    Mail::fake();
    approve();
    $this->post('/checks/profit-leak-finder', ['answers' => profit()]);
    $url = '/results/'.CheckResult::query()->value('token');
    $this->post($url, ['name' => 'N', 'email' => 'n@example.com']);
    $this->post($url, ['name' => 'Other', 'email' => 'other@example.com']);
    expect(Enquiry::query()->count())->toBe(1);
    Mail::assertQueued(ReportMail::class, 1);
});

test('an old result keeps its version when the scoring changes', function () {
    $c = approve();
    $this->post('/checks/profit-leak-finder', ['answers' => profit()]);
    $r = CheckResult::query()->with('version')->firstOrFail();
    $d = $c->definition;
    $d['questions'][0]['options'][1]['points'] = 0;
    $d['areas']['cost']['action'] = 'A new action';
    $this->actingAs(staff())->put("/hq/checks/{$c->id}", ['name' => $c->name, 'definition' => $d, 'revision' => $c->revision])->assertSessionHasNoErrors();
    approve();
    expect(check()->version?->number)->toBe(2)->and($r->fresh()->result['score'])->toBe(44);
    expect(app(Report::class)->html($r))->not->toContain('A new action');
    $this->post('/checks/profit-leak-finder', ['answers' => profit()]);
    expect(CheckResult::query()->latest('id')->firstOrFail()->result['score'])->not->toBe(44);
});

test('the database itself refuses to change an approved version', function () {
    approve();
    expect(fn () => DB::transaction(fn () => DB::table('check_versions')->update(['number' => 9])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('check_versions')->delete()))->toThrow(QueryException::class);
});

test('saving a draft changes nothing for visitors', function () {
    $c = approve();
    $d = $c->definition;
    $d['questions'][0]['text'] = 'A changed question';
    $this->actingAs(staff('consultant'))->put("/hq/checks/{$c->id}", ['name' => $c->name, 'definition' => $d, 'revision' => $c->revision]);
    $this->get('/checks/profit-leak-finder')->assertInertia(fn (Assert $p) => $p->where('check.questions.0.text', 'When did you last raise your prices?'));
    $this->put("/hq/checks/{$c->id}", ['name' => $c->name, 'definition' => $d, 'revision' => $c->revision])->assertSessionHasErrors('name');
});

test('an incomplete check cannot be approved', function (Closure $break, string $says) {
    $d = check()->definition;
    $break($d);
    check()->update(['definition' => Definition::clean($d)]);
    $this->actingAs(staff())->post('/hq/checks/'.check()->id.'/approve', ['role' => 'Specialist', 'sure' => true, 'revision' => check()->revision])->assertSessionHasErrors(['approve' => $says]);
    expect(CheckVersion::query()->count())->toBe(0);
})->with([
    'weights' => [function (array &$d) {
        $d['areas']['price']['weight'] = 10;
    }, 'The five weights must add up to 100.'],
    'empty answer' => [function (array &$d) {
        $d['questions'][0]['options'][0]['label'] = '';
    }, 'Question 1 has an empty answer.'],
    'broken link' => [function (array &$d) {
        $d['questions'][5]['showIf']['question'] = 'gone';
    }, 'Question 6 depends on an earlier answer that is not there.'],
    'area nobody must answer' => [function (array &$d) {
        $d['questions'][7]['required'] = false;
    }, 'Scale needs a scored question that everyone must answer, or a weight of 0.'],
]);

test('only a specialist or administrator can approve, and it is written in history', function () {
    $c = check();
    $this->actingAs(staff('marketing'))->post("/hq/checks/{$c->id}/approve", ['role' => 'x', 'sure' => true, 'revision' => 1])->assertForbidden();
    $this->get("/hq/checks/{$c->id}")->assertForbidden();
    $this->actingAs(staff('consultant'))->post("/hq/checks/{$c->id}/approve", ['role' => 'Pricing specialist', 'sure' => false, 'revision' => 1])->assertSessionHasErrors('sure');
    approve();
    expect(AuditEntry::query()->where('summary', 'Approved scoring version 1 of Profit Leak Finder, as Pricing specialist')->exists())->toBeTrue()->and($c->service->fresh()->scoring_approved_at)->not->toBeNull();
});

test('trying a draft stores nothing', function () {
    $c = check();
    $this->actingAs(staff('consultant'))->postJson("/hq/checks/{$c->id}/try", ['definition' => $c->definition, 'answers' => profit(), 'sector' => null])->assertOk()->assertJsonPath('result.score', 44);
    expect(CheckResult::query()->count())->toBe(0);
});

test('question counts hold no people and ignore made-up questions', function () {
    approve();
    $this->postJson('/checks/profit-leak-finder/reached', ['question' => 'raised'])->assertNoContent();
    $this->postJson('/checks/profit-leak-finder/reached', ['question' => 'raised'])->assertNoContent();
    $this->postJson('/checks/profit-leak-finder/reached', ['question' => 'nonsense'])->assertNoContent();
    expect(DB::table('check_steps')->pluck('reached', 'question')->all())->toBe(['raised' => 2]);
    $this->actingAs(staff('marketing'))->get('/hq/checks')->assertOk()->assertInertia(fn (Assert $p) => $p->where('checks.0.started', 2));
});

test('answers nobody claimed are deleted after 90 days and claimed ones stay', function () {
    Mail::fake();
    approve();
    $this->post('/checks/profit-leak-finder', ['answers' => profit()]);
    $this->post('/checks/profit-leak-finder', ['answers' => profit()]);
    $this->post('/results/'.CheckResult::query()->orderBy('id')->value('token'), ['name' => 'N', 'email' => 'n@example.com']);
    $this->travel(91)->days();
    $this->artisan('model:prune', ['--model' => [CheckResult::class]]);
    expect(CheckResult::query()->count())->toBe(1)->and(CheckResult::query()->firstOrFail()->enquiry_id)->not->toBeNull();
});
