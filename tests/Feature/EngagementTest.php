<?php

use App\Models\User;
use App\Modules\Audit\AuditEntry;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Billing\Signing;
use App\Modules\Billing\StaffNotice;
use App\Modules\Catalogue\Models\Partner;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Crm\Models\Lead;
use App\Modules\Engagements\Models\Engagement;
use App\Modules\Engagements\Models\Member;
use App\Modules\Engagements\PortalMail;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\InvitationMail;
use App\Modules\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 09:00', 'Africa/Johannesburg'));
    Mail::fake();
    Storage::fake('local');
    $this->artisan('site:install');
});

/** A signed proposal and the work that opens from it, led by a consultant. */
function job(string $email = 'nomsa@khumalocivils.co.za'): Engagement
{
    $by = staff();
    test()->actingAs($by);
    foreach (['billing.legal_name' => 'Example Advice (Pty) Ltd', 'billing.address' => '1 Example Road', 'billing.bank' => 'Example Bank'] as $k => $v) {
        app(Settings::class)->change($k, $v, now()->subDay(), null, $by);
    }
    $x = Enquiry::create(['reference' => 'E-'.fake()->unique()->numerify('######'), 'name' => 'Nomsa Khumalo', 'email' => $email, 'company' => 'Khumalo Civils', 'message' => 'Help', 'source' => [], 'may_market' => false, 'consent_text' => '']);
    $lead = Lead::query()->findOrFail($x->lead_id);
    $lead->update(['service_id' => Service::query()->firstOrFail()->id]);
    test()->post("/hq/leads/{$lead->id}/proposals");
    $p = Proposal::query()->latest('id')->firstOrFail();
    $p->update(['status' => 'sent', 'valid_until' => '2027-03-01', 'subtotal_cents' => 1000000, 'total_cents' => 1000000, 'content' => [...$p->content, 'lines' => [['text' => 'Work', 'qty' => 1, 'each' => 1000000]]]]);
    app(Signing::class)->accept($p->refresh(), $p->fingerprint(), 'Nomsa Khumalo', 'Owner', '127.0.0.1', 'test');
    $e = Engagement::query()->where('proposal_id', $p->id)->firstOrFail();
    test()->put("/hq/engagements/{$e->id}", ['owner_id' => staff('consultant')->id, 'next_step' => 'First meeting'])->assertSessionHasNoErrors();

    return $e->refresh();
}

/** Someone outside the company who can sign in and open the work. */
function guest(Engagement $e, string $side = 'client', bool $main = true): User
{
    $u = User::factory()->role($side)->create();
    $partner = $side === 'partner' ? Partner::create(['name' => 'Example Law', 'field' => 'Law', 'summary' => 'x', 'agreement_signed_on' => '2027-01-01', 'may_name' => false]) : null;
    Member::create(['engagement_id' => $e->id, 'side' => $side, 'user_id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'main' => $side === 'client' && $main, 'partner_id' => $partner?->id]);

    return $u;
}

function lead(Engagement $e): User
{
    return User::query()->findOrFail($e->owner_id);
}

test('signed work opens once, with the plan for its service', function () {
    $e = job();
    expect($e->stage)->toBe('setup')->and($e->items()->where('kind', 'approval')->count())->toBe(3)->and($e->items()->pluck('title'))->toContain('Write the price and discount rule')->and($e->items()->where('kind', 'approval')->where('shared', false)->exists())->toBeFalse();
    app(Signing::class)->accept($e->proposal, '', 'x', 'x', '', '');
    expect(Engagement::query()->count())->toBe(1);
});

test('people see only the work that is theirs', function () {
    $a = job();
    $b = job('other@firm.co.za');
    $this->actingAs(lead($a))->get("/hq/engagements/{$a->id}")->assertOk();
    $this->get("/hq/engagements/{$b->id}")->assertNotFound();
    $this->post("/hq/engagements/{$b->id}/messages", ['body' => 'x'])->assertNotFound();
    $this->get('/hq/engagements')->assertInertia(fn (Assert $p) => $p->has('list.data', 1));
    $this->actingAs(staff('sales'))->get("/hq/engagements/{$b->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('can', false));
    $this->post("/hq/engagements/{$b->id}/messages", ['body' => 'x'])->assertForbidden();
    $this->actingAs(staff('marketing'))->get('/hq/engagements')->assertForbidden();
    $client = guest($a);
    $this->actingAs($client)->get("/portal/{$a->id}")->assertOk();
    $this->get("/portal/{$b->id}")->assertNotFound();
    $this->get('/hq')->assertForbidden();
    $this->get('/home')->assertRedirect('/portal');
    $this->actingAs(staff())->get('/portal')->assertForbidden();
});

test('an invited client joins and lands on their work', function () {
    $e = job();
    $this->actingAs(lead($e))->post("/hq/engagements/{$e->id}/people", ['side' => 'client', 'name' => 'Nomsa Khumalo', 'email' => 'Nomsa@KhumaloCivils.co.za', 'main' => true])->assertSessionHasNoErrors();
    $url = '';
    Mail::assertQueued(InvitationMail::class, function ($m) use (&$url) {
        $url = $m->url;

        return ! $m->role->isStaff() && ! str_contains($m->render(), 'two-step');
    });
    auth()->logout();
    $this->post($url, ['name' => 'Nomsa Khumalo', 'password' => 'four quiet blue doors', 'password_confirmation' => 'four quiet blue doors'])->assertRedirect('/portal');
    $this->get('/portal')->assertRedirect("/portal/{$e->id}");
    $u = User::query()->where('email', 'nomsa@khumalocivils.co.za')->firstOrFail();
    expect($u->roles)->toBe(['client'])->and(Member::query()->where('user_id', $u->id)->value('main'))->toBeTrue();
    // A client never shows among staff and cannot be given a staff role there.
    $this->actingAs(staff())->get('/hq/people')->assertInertia(fn (Assert $p) => $p->where('people', fn ($x) => ! collect($x)->contains('email', $u->email)));
    $this->put("/hq/people/{$u->id}", ['roles' => ['admin']])->assertNotFound();
});

test('staff are not added as guests, and partners need a signed agreement and two steps', function () {
    $e = job();
    $this->actingAs(lead($e));
    $this->post("/hq/engagements/{$e->id}/people", ['side' => 'client', 'name' => 'x', 'email' => staff('sales')->email])->assertSessionHasErrors('email');
    $p = Partner::create(['name' => 'Example Law', 'field' => 'Law', 'summary' => 'x', 'may_name' => false]);
    $who = ['side' => 'partner', 'name' => 'Sipho', 'email' => 'sipho@example.com', 'job' => 'Claims', 'partner_id' => $p->id];
    $this->post("/hq/engagements/{$e->id}/people", $who)->assertSessionHasErrors('partner_id');
    $p->update(['agreement_signed_on' => '2027-01-10']);
    $this->post("/hq/engagements/{$e->id}/people", $who)->assertSessionHasNoErrors();
    $u = User::factory()->role('partner')->withoutTwoFactor()->create();
    $this->actingAs($u)->get('/portal')->assertRedirect('/two-step');
});

test('stages move in order and only when the work is ready', function () {
    $e = job();
    $this->actingAs(lead($e))->post("/hq/engagements/{$e->id}/stage", ['to' => 'design'])->assertSessionHasErrors('stage');
    $this->post("/hq/engagements/{$e->id}/stage", ['to' => 'diagnose'])->assertSessionHasErrors('stage');
    $client = guest($e);
    $ask = $e->items()->where('kind', 'approval')->where('stage', 'setup')->firstOrFail();
    $this->put("/hq/engagements/{$e->id}/items/{$ask->id}", ['done' => true])->assertSessionHasErrors('item');
    $this->actingAs(guest($e, main: false))->post("/portal/{$e->id}/items/{$ask->id}", ['yes' => true])->assertForbidden();
    $this->actingAs($client)->post("/portal/{$e->id}/items/{$ask->id}", ['yes' => false])->assertSessionHasErrors('answer');
    $this->post("/portal/{$e->id}/items/{$ask->id}", ['yes' => true])->assertSessionHasNoErrors();
    $this->actingAs(lead($e))->post("/hq/engagements/{$e->id}/stage", ['to' => 'diagnose'])->assertSessionHasNoErrors();
    expect($e->refresh()->stage)->toBe('diagnose')->and($ask->refresh()->done_by)->toBe($client->name);
    $this->post("/hq/engagements/{$e->id}/stage", ['to' => 'setup'])->assertSessionHasErrors('reason');
    $this->delete("/hq/engagements/{$e->id}/items/{$ask->id}")->assertSessionHasErrors('item');
    Mail::assertQueued(PortalMail::class, fn ($m) => ! str_contains($m->render(), $e->title));
});

test('a finding reaches the client only after a second qualified person', function () {
    $e = job();
    $writer = lead($e);
    $client = guest($e);
    $this->actingAs($writer)->post("/hq/engagements/{$e->id}/papers", ['title' => 'Discounts leak', 'body' => 'Facts', 'finding' => true])->assertSessionHasNoErrors();
    $p = $e->papers()->firstOrFail();
    $step = fn (string $s, array $more = []) => $this->put("/hq/engagements/{$e->id}/papers/{$p->id}", ['step' => $s, ...$more]);
    $step('share')->assertSessionHasErrors('paper');
    $step('pass')->assertSessionHasErrors('paper');
    $step('ask')->assertSessionHasNoErrors();
    $step('pass')->assertSessionHasErrors('paper');
    $this->actingAs($client)->get("/portal/{$e->id}")->assertInertia(fn (Assert $a) => $a->has('papers', 0));
    $this->get("/portal/{$e->id}/papers/{$p->id}")->assertNotFound();
    $second = staff('consultant');
    $this->actingAs($second)->put("/hq/engagements/{$e->id}/papers/{$p->id}", ['step' => 'pass'])->assertNotFound();
    $this->actingAs($writer)->post("/hq/engagements/{$e->id}/people", ['side' => 'team', 'user_id' => $second->id])->assertSessionHasNoErrors();
    $this->actingAs($second)->get('/hq')->assertInertia(fn (Assert $a) => $a->where('needs.0.why', 'A finding waits for your review.'));
    $step('return')->assertSessionHasErrors('note');
    $step('pass')->assertSessionHasNoErrors();
    expect($p->refresh()->reviewer_name)->toBe($second->name);
    $this->actingAs($client)->get("/portal/{$e->id}")->assertInertia(fn (Assert $a) => $a->has('papers', 1)->where('papers.0.reviewer', $second->name));
    // Taking it back means it must be reviewed again.
    $this->actingAs($writer);
    $step('hide');
    expect($p->refresh()->status)->toBe('draft')->and($p->reviewed_at)->toBeNull();
});

test('value is realised only when the main client contact confirms the amount they saw', function () {
    $e = job();
    $client = guest($e);
    $row = ['title' => 'Fewer discounts', 'kind' => 'profit', 'often' => 'year', 'start' => 'R900,000 a year in discounts', 'method' => 'Half of the discounts are not needed', 'owner_name' => 'Nomsa', 'found' => 450000];
    $this->actingAs(lead($e))->post("/hq/engagements/{$e->id}/values", [...$row, 'start' => ''])->assertSessionHasErrors('start');
    $this->post("/hq/engagements/{$e->id}/values", $row)->assertSessionHasNoErrors();
    $v = $e->values()->firstOrFail();
    $result = ['result' => 380000, 'result_on' => '2027-02-01', 'result_note' => 'Sales report'];
    $this->post("/hq/engagements/{$e->id}/values/{$v->id}/result", $result)->assertSessionHasErrors('value');
    $say = fn (string $s, ?int $a, array $more = []) => $this->post("/portal/{$e->id}/values/{$v->id}", ['step' => $s, 'amount' => $a, ...$more]);
    $this->actingAs(guest($e, main: false));
    $say('approve', 45000000)->assertForbidden();
    $this->actingAs($client);
    $say('confirm', 45000000)->assertSessionHasErrors('value');
    $say('approve', 45000000)->assertSessionHasNoErrors();
    $this->actingAs(lead($e))->post("/hq/engagements/{$e->id}/values/{$v->id}", $row)->assertSessionHasErrors('value');
    $this->post("/hq/engagements/{$e->id}/values/{$v->id}/result", $result)->assertSessionHasNoErrors();
    $this->actingAs($client);
    $say('query', 38000000)->assertSessionHasErrors('note');
    $say('confirm', 1)->assertSessionHasErrors('value');
    $say('confirm', 38000000)->assertSessionHasNoErrors();
    expect($v->refresh()->status)->toBe('realised')->and($v->confirmed_by)->toBe($client->name)->and(AuditEntry::query()->where('action', 'confirmed')->exists())->toBeTrue();
    $this->actingAs(lead($e))->delete("/hq/engagements/{$e->id}/values/{$v->id}", ['reason' => 'x'])->assertSessionHasErrors('value');
    expect(fn () => DB::transaction(fn () => DB::statement('update engagement_values set result_cents = 1')))->toThrow(QueryException::class);
});

test('the database refuses value that no client confirmed', function () {
    $e = job();
    $v = $e->values()->create(['title' => 'x', 'kind' => 'saving', 'start' => 'x', 'method' => 'x', 'owner_name' => 'x', 'found_cents' => 100]);
    expect(fn () => DB::transaction(fn () => DB::statement("update engagement_values set status = 'realised', result_cents = 100 where id = {$v->id}")))->toThrow(QueryException::class);
});

test('a partner sees only their part, and access ends with the work', function () {
    $e = job();
    $partner = guest($e, 'partner');
    $m = Member::query()->where('user_id', $partner->id)->firstOrFail();
    $this->actingAs(lead($e));
    $this->post("/hq/engagements/{$e->id}/items", ['kind' => 'task', 'stage' => 'setup', 'title' => 'Read the contract', 'member_id' => $m->id]);
    $this->post("/hq/engagements/{$e->id}/messages", ['body' => 'For the client']);
    $this->post("/hq/engagements/{$e->id}/messages", ['body' => 'For the partner', 'thread' => $m->id]);
    $this->post("/hq/engagements/{$e->id}/papers", ['title' => 'Team only', 'body' => 'x']);
    $this->actingAs($partner)->get("/portal/{$e->id}")->assertInertia(fn (Assert $a) => $a->component('portal/assignment')->has('items', 1)->has('messages', 1)->has('papers', 0)->missing('values')->missing('invoices')->missing('people'));
    $paper = $e->papers()->firstOrFail();
    $this->get("/portal/{$e->id}/papers/{$paper->id}")->assertNotFound();
    $other = $e->items()->where('kind', 'task')->where('member_id', null)->firstOrFail();
    $this->post("/portal/{$e->id}/items/{$other->id}", ['yes' => true])->assertNotFound();
    $this->post("/portal/{$e->id}/papers", ['title' => 'Opinion', 'finding' => true, 'file' => UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n%%EOF")])->assertSessionHasNoErrors();
    $finding = $e->papers()->where('side', 'partner')->firstOrFail();
    expect($finding->status)->toBe('review');
    // After review the client sees it, without the partner's name.
    $this->actingAs(lead($e))->put("/hq/engagements/{$e->id}/papers/{$finding->id}", ['step' => 'pass'])->assertSessionHasNoErrors();
    $this->actingAs(guest($e))->get("/portal/{$e->id}")->assertInertia(fn (Assert $a) => $a->where('papers.0.by', 'our team'))->assertDontSee($partner->name);
    $e->update(['stage' => 'closed', 'closed_at' => now()]);
    $this->actingAs($partner)->get("/portal/{$e->id}")->assertNotFound();
});

test('partner access also ends on its last day, by hand, or without an agreement', function (string $how) {
    $e = job();
    $partner = guest($e, 'partner');
    $this->actingAs($partner)->get("/portal/{$e->id}")->assertOk();
    $m = Member::query()->where('user_id', $partner->id)->firstOrFail();
    match ($how) {
        'last day' => $m->update(['until' => '2027-01-31']),
        'by hand' => $m->update(['ended_at' => now()]),
        default => Partner::query()->whereKey($m->partner_id)->update(['agreement_signed_on' => null]),
    };
    $this->get("/portal/{$e->id}")->assertNotFound();
})->with(['last day', 'by hand', 'no agreement']);

test('feedback is asked at agreed points, and a case study only after', function () {
    $e = job();
    $client = guest($e);
    $e->items()->where('kind', '!=', 'task')->update(['status' => 'done']);
    $this->actingAs(lead($e))->post("/hq/engagements/{$e->id}/stage", ['to' => 'diagnose'])->assertSessionHasNoErrors();
    $this->post("/hq/engagements/{$e->id}/stage", ['to' => 'disrupt'])->assertSessionHasNoErrors();
    $this->post("/hq/engagements/{$e->id}/story")->assertSessionHasErrors('story');
    $f = $e->feedback()->sole();
    $this->actingAs($client)->post("/portal/{$e->id}/feedback/{$f->id}", ['score' => 2, 'words' => 'Slow'])->assertSessionHasNoErrors();
    Mail::assertQueued(StaffNotice::class, fn ($m) => str_contains($m->line, 'not happy'));
    $this->post("/portal/{$e->id}/feedback/{$f->id}", ['score' => 5])->assertNotFound();
    $f->update(['score' => 5]);
    $e->values()->create(['title' => 'x', 'kind' => 'saving', 'start' => 'x', 'method' => 'x', 'owner_name' => 'x', 'found_cents' => 100, 'result_cents' => 100, 'status' => 'realised', 'confirmed_user_id' => $client->id, 'confirmed_by' => 'x', 'confirmed_at' => now()]);
    $this->actingAs(lead($e))->post("/hq/engagements/{$e->id}/story")->assertSessionHasNoErrors();
    $this->actingAs($client)->post("/portal/{$e->id}/story", ['yes' => false]);
    expect($e->refresh()->story)->toBe('no');
});

test('work closes only with confirmed value or a reason', function () {
    $e = job();
    guest($e);
    $e->update(['stage' => 'drive']);
    $e->items()->update(['status' => 'done']);
    $this->actingAs(lead($e))->post("/hq/engagements/{$e->id}/stage", ['to' => 'closed'])->assertSessionHasErrors('reason');
    $this->post("/hq/engagements/{$e->id}/stage", ['to' => 'closed', 'reason' => 'The client stopped the project'])->assertSessionHasNoErrors();
    expect($e->refresh()->closed_at)->not->toBeNull()->and($e->no_value_reason)->toBe('The client stopped the project');
});

test('only the main contact sees invoices', function () {
    $e = job();
    $this->actingAs(guest($e))->get("/portal/{$e->id}")->assertInertia(fn (Assert $a) => $a->has('invoices', 1)->where('proposal', $e->proposal->token));
    $this->actingAs(guest($e, main: false))->get("/portal/{$e->id}")->assertInertia(fn (Assert $a) => $a->where('invoices', null)->where('proposal', null));
});

test('a consultant helps only with the proposals they were asked about', function () {
    $e = job();
    $c = staff('consultant');
    $p = Proposal::query()->firstOrFail();
    $this->actingAs($c)->get('/hq/proposals')->assertOk()->assertInertia(fn (Assert $a) => $a->has('proposals.data', 0));
    $this->get("/hq/proposals/{$p->id}")->assertNotFound();
    $this->actingAs(staff('sales'))->post("/hq/leads/{$e->lead_id}/proposals");
    $new = Proposal::query()->latest('id')->firstOrFail();
    $this->put("/hq/proposals/{$new->id}/helper", ['drafter_id' => $c->id])->assertSessionHasNoErrors();
    $this->actingAs($c)->get("/hq/proposals/{$new->id}")->assertOk()->assertInertia(fn (Assert $a) => $a->where('invoices', []));
    $this->put("/hq/proposals/{$new->id}", ['title' => 'Better', 'revision' => 1, 'discount' => 0, 'valid_days' => 14, 'terms' => $new->terms, 'content' => $new->content])->assertSessionHasNoErrors();
    $this->post("/hq/proposals/{$new->id}/send")->assertForbidden();
    $this->get('/hq/invoices')->assertForbidden();
});

test('a removed guest is signed out', function () {
    $u = guest(job());
    $u->update(['suspended_at' => now()]);
    $this->actingAs($u)->get('/portal')->assertRedirect('/login');
});
