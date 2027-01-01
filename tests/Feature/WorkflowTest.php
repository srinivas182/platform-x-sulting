<?php

use App\Modules\Billing\Invoicing;
use App\Modules\Billing\Ledger;
use App\Modules\Billing\StaffNotice;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Engagements\Models\Engagement;
use App\Modules\Engagements\NextService;
use App\Modules\Integrations\Connection;
use App\Modules\Messaging\Hours;
use App\Modules\Messaging\Models\Outbox;
use App\Modules\Messaging\PersonMail;
use App\Modules\Workflows\Drafter;
use App\Modules\Workflows\Fire;
use App\Modules\Workflows\Models\Run;
use App\Modules\Workflows\Models\Workflow;
use App\Modules\Workflows\Rules;
use App\Modules\Workflows\Runner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 09:00', 'Africa/Johannesburg'));
    Mail::fake();
    Http::preventStrayRequests();
    $this->artisan('site:install');
    Connection::query()->create(['provider' => 'email', 'status' => 'on', 'credentials' => ['host' => 'smtp.example.com', 'port' => '587', 'username' => 'x', 'password' => 'x', 'from' => 'x@example.com']]);
});

function flow(string $trigger, array $steps, array $more = []): Workflow
{
    return Workflow::create(['name' => 'Test flow', 'trigger' => $trigger, 'steps' => $steps, 'status' => 'on', 'on_at' => now(), 'created_by' => staff()->id, ...$more]);
}

function writes(array $more = []): Lead
{
    test()->post('/enquiry', ['name' => 'Thabo Nkosi', 'email' => 'thabo@nkosi.example', 'company' => 'Nkosi Foods', 'message' => 'Please help us.', 'service' => 'S01', ...$more])->assertSessionHasNoErrors();

    return Lead::query()->latest('id')->firstOrFail();
}

function tick(int $days = 0): void
{
    if ($days) {
        test()->travel($days)->days();
    }
    test()->artisan('messages:tick');
}

const MAILSTEP = ['do' => 'email', 'kind' => 'service', 'subject' => 'Hello {name}', 'body' => 'About {service}', 'button' => '', 'link' => ''];
const TASKSTEP = ['do' => 'task', 'text' => 'Phone {name}', 'days' => '1'];

test('a new lead gets an owner, a task and an answer', function () {
    $busy = staff('sales');
    Lead::create(['reference' => 'L-OLD', 'person_id' => Person::create(['name' => 'Old'])->id, 'owner_id' => $busy->id, 'stage_at' => now()]);
    $free = staff('sales');
    flow('lead', [['do' => 'assign', 'who' => 'turn'], TASKSTEP, MAILSTEP]);
    $l = writes();
    expect($l->owner_id)->toBe($free->id)->and($l->activities()->where('kind', 'task')->value('body'))->toBe('Phone Thabo');
    Mail::assertSent(PersonMail::class, fn ($m) => $m->hasTo('thabo@nkosi.example') && $m->m['subject'] === 'Hello Thabo' && $m->m['paragraphs'] === ['About Pricing and commercial'] && $m->m['stop'] === null);
    expect(Run::query()->sole()->status)->toBe('done');
    // The same event again changes nothing.
    Fire::dispatchSync('lead', $l->id, "lead:{$l->id}", null, 0);
    expect(Run::query()->count())->toBe(1);
});

test('working days skip weekends and public holidays', function () {
    $day = fn (string $at, int $n): string => Hours::workday(CarbonImmutable::parse($at, 'Africa/Johannesburg'), $n)->format('Y-m-d');
    expect($day('2027-02-05 10:00', 1))->toBe('2027-02-08')->and($day('2027-02-06 10:00', 0))->toBe('2027-02-08')->and($day('2027-03-25 10:00', 1))->toBe('2027-03-30');
});

test('conditions decide who starts', function () {
    flow('lead', [TASKSTEP], ['conditions' => [['field' => 'score', 'is' => 'min', 'value' => '100']]]);
    flow('lead', [TASKSTEP], ['conditions' => [['field' => 'service', 'is' => 'yes', 'value' => (string) Service::query()->where('code', 'S01')->value('id')]]]);
    writes();
    expect(Run::query()->count())->toBe(1);
});

test('it waits, goes on, and stops when the person replies', function () {
    $w = flow('lead', [['do' => 'wait', 'n' => '2', 'unit' => 'workdays'], MAILSTEP, ['do' => 'wait', 'n' => '3', 'unit' => 'days'], MAILSTEP]);
    $l = writes();
    $r = Run::query()->sole();
    expect($r->status)->toBe('waiting')->and($r->wake_at->timezone('Africa/Johannesburg')->format('D H:i'))->toBe('Wed 09:00');
    tick(1);
    Mail::assertNotSent(PersonMail::class);
    tick(1);
    Mail::assertSent(PersonMail::class, 1);
    $this->actingAs(staff('sales'))->post("/hq/leads/{$l->id}/log", ['kind' => 'call', 'body' => 'We spoke']);
    tick(4);
    Mail::assertSent(PersonMail::class, 1);
    expect($r->refresh()->status)->toBe('ended')->and($r->reason)->toBe('They replied, or we spoke to them');
    $this->actingAs(staff())->get("/hq/workflows/{$w->id}?tab=runs")->assertInertia(fn (Assert $a) => $a->has('runs.data.0.logs', 4));
});

test('a won or lost lead is left alone', function () {
    flow('lead', [['do' => 'wait', 'n' => '1', 'unit' => 'days'], MAILSTEP]);
    writes()->update(['stage' => 'lost', 'stage_at' => now(), 'lost_reason' => 'x']);
    tick(2);
    Mail::assertNotSent(PersonMail::class);
    expect(Run::query()->value('reason'))->toBe('The lead was closed');
});

test('marketing words in a workflow still need permission', function () {
    flow('lead', [[...MAILSTEP, 'kind' => 'marketing'], TASKSTEP]);
    writes();
    Mail::assertNotSent(PersonMail::class);
    expect(Outbox::query()->count())->toBe(0)->and(Run::query()->sole()->logs()->orderBy('id')->value('text'))->toContain('They have not agreed');
});

test('a person decides before it goes on', function () {
    flow('lead', [['do' => 'ask', 'text' => 'May we write to {name}?'], MAILSTEP]);
    writes();
    $r = Run::query()->sole();
    Mail::assertNotSent(PersonMail::class);
    $this->actingAs(staff('marketing'))->post("/hq/workflow-runs/{$r->id}/decide", ['yes' => true])->assertForbidden();
    $this->actingAs(staff())->get('/hq/workflows')->assertInertia(fn (Assert $a) => $a->where('asking.0.text', 'May we write to Thabo?'));
    $this->post("/hq/workflow-runs/{$r->id}/decide", ['yes' => true])->assertSessionHasNoErrors();
    Mail::assertSent(PersonMail::class, 1);
    expect($r->refresh()->status)->toBe('done');
});

test('workflows cannot chase each other forever', function () {
    flow('lead', [['do' => 'stage', 'stage' => 'contacted']]);
    flow('stage', [['do' => 'stage', 'stage' => 'qualified']], ['trigger_value' => 'contacted']);
    for ($n = 0; $n < 3; $n++) {
        flow('stage', [TASKSTEP], ['trigger_value' => 'qualified']);
    }
    $l = writes();
    expect($l->refresh()->stage)->toBe('qualified')->and(Run::query()->max('depth'))->toBe(2);
    // One that would be the fourth in a row is not started.
    app(Runner::class)->fire('stage', $l, 'deep', 'qualified', Runner::DEEP);
    expect(Run::query()->where('event', 'deep')->exists())->toBeFalse();
});

test('a broken step is tried again, then asks for help', function () {
    flow('lead', [TASKSTEP]);
    Activity::creating(fn (Activity $a) => $a->kind === 'task' && ! cache('fixed') ? throw new RuntimeException('Broken') : null);
    writes();
    $r = Run::query()->sole();
    expect($r->status)->toBe('waiting')->and($r->tries)->toBe(1);
    tick(1);
    tick(1);
    tick(1);
    expect($r->refresh()->status)->toBe('failed');
    $this->actingAs(staff())->get('/hq')->assertSee('A workflow step did not work');
    cache(['fixed' => true]);
    $this->post("/hq/workflow-runs/{$r->id}/again");
    expect($r->refresh()->status)->toBe('done')->and(Activity::query()->where('kind', 'task')->count())->toBe(1);
});

test('quiet leads and late invoices start once', function () {
    flow('quiet', [TASKSTEP], ['trigger_value' => '14']);
    $l = writes();
    tick(10);
    expect(Run::query()->count())->toBe(0);
    tick(5);
    tick(1);
    expect(Run::query()->count())->toBe(1);
    flow('late', [TASKSTEP, ['do' => 'wait', 'n' => '5', 'unit' => 'days'], ['do' => 'alert', 'text' => 'Still late', 'who' => 'admins']], ['trigger_value' => '5', 'ends' => ['paid']]);
    $i = app(Invoicing::class)->draft($l, 'extra', 'Work', [['text' => 'Work', 'qty' => 1, 'each' => 100000]], 0, 100000, 0, null);
    $i->update(['number' => 'INV-1', 'state' => 'issued', 'issued_on' => now(), 'due_on' => now()->addDays(2)]);
    tick(8);
    $r = Run::query()->where('event', "late:{$i->id}")->sole();
    expect($r->status)->toBe('waiting');
    app(Ledger::class)->record($i->refresh(), 'bank', 100000, now(), null);
    tick(6);
    expect($r->refresh()->reason)->toBe('The invoice is paid');
    Mail::assertNotQueued(StaffNotice::class, fn ($m) => str_contains($m->line, 'needs you'));
});

test('a workflow must be whole, tested and approved before it runs', function () {
    $m = staff('marketing');
    $this->actingAs($m)->post('/hq/workflows', ['ready' => 'new'])->assertRedirect();
    $w = Workflow::query()->sole();
    $this->post("/hq/workflows/{$w->id}/on")->assertSessionHasErrors('on');
    $this->post("/hq/workflows/{$w->id}/test")->assertSessionHasNoErrors()->assertSessionHas('trial', fn ($t) => $t['made'] && count($t['steps']) === 3);
    Mail::assertNothingSent();
    expect(Activity::query()->count())->toBe(0);
    $this->post("/hq/workflows/{$w->id}/on")->assertSessionHasNoErrors();
    expect($w->refresh()->status)->toBe('review');
    $f = ['name' => 'x', 'trigger' => 'lead', 'steps' => [TASKSTEP], 'conditions' => [], 'ends' => []];
    $this->put("/hq/workflows/{$w->id}", $f)->assertSessionHasErrors('steps');
    $admin = staff();
    $this->actingAs($admin)->get('/hq')->assertSee('asks you to switch it on');
    $this->post("/hq/workflows/{$w->id}/on");
    expect($w->refresh()->status)->toBe('on')->and($w->on_by)->toBe($admin->name);
    $this->post("/hq/workflows/{$w->id}/off");
    $this->put("/hq/workflows/{$w->id}", $f)->assertSessionHasNoErrors();
    $this->post("/hq/workflows/{$w->id}/on")->assertSessionHasErrors('on');
    $this->put("/hq/workflows/{$w->id}", [...$f, 'steps' => [[...TASKSTEP, 'text' => '']]])->assertSessionHasNoErrors();
    $this->post("/hq/workflows/{$w->id}/test")->assertSessionHasErrors('on');
});

test('a test with a real lead changes nothing', function () {
    $l = writes();
    $w = flow('lead', [['do' => 'stage', 'stage' => 'qualified'], MAILSTEP, ['do' => 'only', 'field' => 'score', 'is' => 'min', 'value' => '100'], TASKSTEP], ['status' => 'draft']);
    $this->actingAs(staff())->post("/hq/workflows/{$w->id}/test", ['lead' => $l->id])->assertSessionHas('trial', fn ($t) => count($t['steps']) === 3 && $t['steps'][2]['ok'] === false);
    expect($l->refresh()->stage)->toBe('new')->and(Outbox::query()->count())->toBe(0);
});

test('a workflow can never touch money, prices or approvals', function () {
    expect(array_keys(Rules::STEPS))->toBe(['task', 'alert', 'email', 'whatsapp', 'wait', 'only', 'assign', 'ask', 'stage', 'note'])->and(array_keys(Rules::STAGES))->not->toContain('won');
    $w = flow('lead', [], ['status' => 'draft']);
    $this->actingAs(staff())->put("/hq/workflows/{$w->id}", ['name' => 'x', 'trigger' => 'lead', 'steps' => [['do' => 'approve_payout', 'id' => 1], ['do' => 'stage', 'stage' => 'won', 'extra' => 'y']], 'conditions' => [], 'ends' => []]);
    expect($w->refresh()->steps)->toBe([['do' => 'stage', 'stage' => 'won']])->and(Rules::problems('lead', null, [], $w->steps))->toHaveKey('steps.0');
});

test('switching off lets people finish or stops them', function () {
    $w = flow('lead', [['do' => 'wait', 'n' => '1', 'unit' => 'days'], TASKSTEP], ['ends' => []]);
    writes();
    $this->actingAs(staff())->post("/hq/workflows/{$w->id}/off", ['finish' => true]);
    tick(1);
    expect(Run::query()->sole()->status)->toBe('done');
    $w->refresh()->update(['status' => 'on']);
    $this->post('/enquiry', ['name' => 'Other', 'email' => 'other@nkosi.example', 'message' => 'Please help us.']);
    $this->post("/hq/workflows/{$w->id}/off", ['finish' => false]);
    expect(Run::query()->latest('id')->value('status'))->toBe('ended');
});

test('a plain description becomes a draft, with or without Claude', function () {
    $d = app(Drafter::class);
    expect($d->draft('When an invoice is unpaid and overdue, phone them')['draft']['trigger'])->toBe('late')->and($d->draft('xyz qqq'))->toBeNull();
    Connection::query()->create(['provider' => 'claude', 'status' => 'on', 'credentials' => ['api_key' => 'k']]);
    Http::fake(['api.anthropic.com/*' => Http::sequence()->push(['content' => [['type' => 'tool_use', 'input' => ['name' => 'Missed call', 'trigger' => 'missed', 'steps' => [['do' => 'wait', 'n' => 2, 'unit' => 'days'], ['do' => 'set_price', 'text' => 'x'], ['do' => 'task', 'text' => 'Phone {name}', 'days' => 1]]]]]])->push([], 500)]);
    $this->actingAs(staff('marketing'))->post('/hq/workflows', ['text' => 'When someone misses a call, phone them after two days'])->assertRedirect();
    $w = Workflow::query()->sole();
    expect($w->status)->toBe('draft')->and(array_column($w->steps, 'do'))->toBe(['wait', 'task']);
    // When Claude does not answer, the list still helps.
    expect($d->draft('When someone misses a call, phone them')['by'])->toBe('list');
});

test('every ready workflow is whole', function () {
    foreach (Drafter::ready() as $w) {
        expect(Rules::problems($w['trigger'], $w['trigger_value'], $w['conditions'], Rules::clean($w['steps'])))->toBe([], $w['id']);
    }
});

test('finished work suggests what could help next, and a person opens the lead', function () {
    $l = writes();
    $e = Engagement::create(['reference' => 'X-1', 'lead_id' => $l->id, 'service_id' => $l->service_id, 'title' => 'Review', 'stage' => 'drive', 'stage_at' => now(), 'owner_id' => staff()->id]);
    $next = app(NextService::class)->for($e);
    expect(array_column($next, 'name'))->toBe(['Procurement and supply chain', 'Talent and organisation']);
    $this->actingAs(staff())->get("/hq/engagements/{$e->id}")->assertInertia(fn (Assert $a) => $a->has('nextServices', 2));
    $this->post("/hq/engagements/{$e->id}/next-service", ['service_id' => $next[0]['id']])->assertSessionHasNoErrors();
    expect(Lead::query()->count())->toBe(2)->and(Lead::query()->latest('id')->firstOrFail()->next?->body)->toContain('Procurement')->and(app(NextService::class)->for($e->refresh()))->toHaveCount(1);
    $e->update(['stage' => 'closed', 'closed_at' => now()]);
    Mail::assertNotSent(PersonMail::class);
});
