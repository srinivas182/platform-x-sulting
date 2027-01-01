<?php

use App\Models\User;
use App\Modules\Assistant\Models\Chat;
use App\Modules\Billing\Invoicing;
use App\Modules\Billing\Ledger;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Messaging\Stop;
use App\Modules\Privacy\Eraser;
use App\Modules\Privacy\Models\PermissionEvent;
use App\Modules\Privacy\Models\PrivacyRequest;
use App\Modules\Privacy\PrivacyMail;
use App\Modules\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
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

function writesIn(string $email = 'nomsa@example.org', bool $yes = true): Person
{
    test()->post('/enquiry', ['name' => 'Nomsa Khumalo', 'email' => $email, 'phone' => '082 555 1234', 'company' => 'Khumalo Civils', 'message' => 'We lose money on every bridge.', 'may_market' => $yes])->assertSessionHasNoErrors();

    return Person::query()->withEmail($email)->sole();
}

function asksPrivacy(string $kind, string $email = 'nomsa@example.org', bool $confirm = true): PrivacyRequest
{
    test()->post('/privacy-request', ['name' => 'Nomsa Khumalo', 'email' => $email, 'kind' => $kind, 'details' => 'My name is spelled wrong'])->assertSessionHasNoErrors();
    $r = PrivacyRequest::query()->latest('id')->firstOrFail();
    if ($confirm) {
        test()->post("/privacy-request/{$r->token}");
    }

    return $r->refresh();
}

/** Every text in the database, so nothing can hide in a table we forgot. */
function everything(): string
{
    $out = '';
    foreach (DB::select("select tablename t from pg_tables where schemaname = 'public'") as $t) {
        $out .= json_encode(DB::table($t->t)->get());
    }

    return $out;
}

test('each yes and no is written down with who, when and how, and can never be changed', function () {
    $p = writesIn();
    Stop::now($p, 'email', 'link in an email');
    $e = PermissionEvent::query()->orderBy('id')->get();
    expect($e)->toHaveCount(2)->and($e[0]->given)->toBeTrue()->and($e[0]->note)->toContain('Ticked the box')->and($e[0]->by_name)->toBe('The person')->and($e[1]->given)->toBeFalse();
    $this->actingAs($s = staff('sales'))->get("/hq/clients/people/{$p->id}")->assertInertia(fn (Assert $x) => $x->has('permissions', 2));
    expect(fn () => DB::transaction(fn () => DB::table('permission_events')->update(['given' => true])))->toThrow(QueryException::class)->and(fn () => DB::transaction(fn () => DB::table('permission_events')->delete()))->toThrow(QueryException::class);
});

test('a yes and a no in the same moment are both written down', function () {
    $p = Person::create(['name' => 'N', 'email' => 'n@example.org', 'may_market' => true, 'permission_note' => 'x']);
    Stop::now($p, 'email', 'x');
    $p->update(['name' => 'M']);
    expect(PermissionEvent::query()->orderBy('id')->pluck('given')->all())->toBe([true, false]);
});

test('the answer to a request never shows whether we know someone', function () {
    writesIn();
    $known = $this->post('/privacy-request', ['name' => 'X', 'email' => 'nomsa@example.org', 'kind' => 'see']);
    $not = $this->post('/privacy-request', ['name' => 'X', 'email' => 'nobody@example.org', 'kind' => 'see']);
    expect($known->getSession()->get('success'))->toBe($not->getSession()->get('success'));
    Mail::assertQueued(PrivacyMail::class, 2);
    $r = PrivacyRequest::query()->firstOrFail();
    $this->get("/privacy-request/{$r->token}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('ask.known', false)->missing('ask.email')->missing('ask.name'));
});

test('nothing is shown or deleted before we know who asks', function () {
    writesIn();
    $r = asksPrivacy('delete', confirm: false);
    $this->actingAs($a = staff())->post("/hq/privacy/{$r->id}/erase", ['sure' => $r->reference, 'password' => 'password'])->assertSessionHasErrors('ask');
    $s = asksPrivacy('see', confirm: false);
    $this->actingAs($a)->get("/hq/privacy/{$s->id}/copy.pdf")->assertSessionHasErrors('ask');
    $this->get("/privacy-request/{$s->token}/copy.pdf")->assertNotFound();
    // Opening the link is not enough, because mail filters do that too.
    $this->get("/privacy-request/{$s->token}");
    expect($s->refresh()->confirmed_at)->toBeNull();
    foreach (['sales', 'finance', 'marketing', 'consultant'] as $role) {
        $this->actingAs(staff($role))->get('/hq/privacy')->assertForbidden();
    }
});

test('a person gets their own copy for seven days', function () {
    $p = writesIn();
    writesIn('other@example.org');
    Activity::log(Lead::query()->where('person_id', $p->id)->sole(), 'note', 'She prefers mornings');
    $r = asksPrivacy('see');
    $this->actingAs(staff())->get("/hq/privacy/{$r->id}")->assertInertia(fn (Assert $x) => $x->where('ask.known', true)->where('found.0.group', 'Your details'));
    expect(substr((string) $this->get("/hq/privacy/{$r->id}/copy.pdf")->getContent(), 0, 4))->toBe('%PDF');
    $this->post("/hq/privacy/{$r->id}/finish")->assertSessionHasNoErrors();
    Mail::assertQueued(PrivacyMail::class, fn ($m) => $m->what === 'ready' && $m->hasTo('nomsa@example.org'));
    auth()->logout();
    $json = (string) $this->get("/privacy-request/{$r->token}/copy.json")->assertOk()->getContent();
    expect($json)->toContain('We lose money on every bridge', 'She prefers mornings')->not->toContain('other@example.org');
    $this->travel(8)->days();
    $this->get("/privacy-request/{$r->token}/copy.json")->assertNotFound();
});

test('deleting takes the person out of every table', function () {
    $p = writesIn();
    $l = Lead::query()->where('person_id', $p->id)->sole();
    Storage::disk('local')->put('leads/1/plan.pdf', 'x');
    Activity::log($l, 'file', 'plan.pdf', ['file' => ['path' => 'leads/1/plan.pdf', 'name' => 'plan.pdf']]);
    Activity::log($l, 'call', 'Nomsa Khumalo said the bank refused');
    Chat::create(['kind' => 'site', 'lead_id' => $l->id])->messages()->create(['who' => 'you', 'body' => 'I am Nomsa Khumalo']);
    $r = asksPrivacy('delete');
    $admin = staff();
    $this->actingAs($admin)->post("/hq/privacy/{$r->id}/erase", ['sure' => 'no', 'password' => 'password'])->assertSessionHasErrors('sure');
    $this->post("/hq/privacy/{$r->id}/erase", ['sure' => $r->reference, 'password' => 'wrong'])->assertSessionHasErrors('password');
    $this->post("/hq/privacy/{$r->id}/erase", ['sure' => $r->reference, 'password' => 'password'])->assertSessionHasNoErrors();
    expect(everything())->not->toContain('nomsa@example.org')->not->toContain('082 555 1234')->not->toContain('0825551234')->not->toContain('lose money on every bridge')->not->toContain('the bank refused')->not->toContain('Nomsa');
    Storage::disk('local')->assertMissing('leads/1/plan.pdf');
    Mail::assertQueued(PrivacyMail::class, fn ($m) => $m->what === 'done' && $m->hasTo('nomsa@example.org'));
    expect($p->refresh()->name)->toBe(Eraser::GONE)->and(Lead::query()->count())->toBe(1);
    $this->assertDatabaseHas('audit_entries', ['area' => 'Privacy', 'action' => 'deleted']);
    // They may come back by themselves, and start with a clean record.
    auth()->logout();
    expect(writesIn()->id)->not->toBe($p->id);
});

test('tax papers stay and open business comes first', function () {
    $p = writesIn();
    $l = Lead::query()->where('person_id', $p->id)->sole();
    app(Settings::class)->change('billing.legal_name', 'Example (Pty) Ltd', now()->subDay(), null, staff());
    $i = app(Invoicing::class)->draft($l, 'extra', 'Work', [['text' => 'Work', 'qty' => 1, 'each' => 100000]], 15, 100000, 15000, null);
    $i->update(['number' => 'INV-1', 'state' => 'issued', 'issued_on' => '2027-02-01', 'due_on' => '2027-02-08', 'bill_to' => ['name' => 'Khumalo Civils']]);
    $r = asksPrivacy('delete');
    $send = fn () => $this->actingAs(staff())->post("/hq/privacy/{$r->id}/erase", ['sure' => $r->reference, 'password' => 'password']);
    $send()->assertSessionHasErrors('erase');
    expect($p->refresh()->email)->toBe('nomsa@example.org');
    app(Ledger::class)->record($i, 'bank', 115000, now(), null);
    $this->get("/hq/privacy/{$r->id}")->assertInertia(fn (Assert $x) => $x->where('waits', [])->has('stays', 4));
    $send()->assertSessionHasNoErrors();
    expect($i->refresh()->bill_to['name'])->toBe('Khumalo Civils')->and($p->refresh()->email)->toBeNull();
    $this->get("/hq/invoices/{$i->id}")->assertOk();
    $this->get("/hq/leads/{$l->id}")->assertOk();
});

test('merged records are found and deleted together', function () {
    $a = writesIn();
    $b = Person::create(['name' => 'N Khumalo', 'email' => 'old@example.org', 'phone' => '082 555 1234']);
    $this->actingAs(staff())->post('/hq/duplicates/merge', ['type' => 'person', 'keep' => $a->id, 'gone' => $b->id])->assertSessionHasNoErrors();
    auth()->logout();
    $r = asksPrivacy('delete', 'old@example.org');
    $this->actingAs(staff())->post("/hq/privacy/{$r->id}/erase", ['sure' => $r->reference, 'password' => 'password'])->assertSessionHasNoErrors();
    expect(Person::query()->whereNotNull('email')->count())->toBe(0)->and((string) json_encode(DB::table('crm_merges')->get()))->not->toContain('example.org');
});

test('someone who was deleted does not come back through an import', function () {
    writesIn();
    $r = asksPrivacy('delete');
    $this->actingAs(staff())->post("/hq/privacy/{$r->id}/erase", ['sure' => $r->reference, 'password' => 'password']);
    $this->withSession(['import' => [['name' => 'Nomsa', 'email' => 'nomsa@example.org', 'phone' => null, 'job' => null, 'company' => null], ['name' => 'Thabo', 'email' => 'thabo@example.org', 'phone' => null, 'job' => null, 'company' => null]]])->post('/hq/transfer/import', ['basis' => 'They gave us their card at a fair', 'sure' => true]);
    expect(Person::query()->whereNotNull('email')->pluck('email')->all())->toBe(['thabo@example.org']);
});

test('someone who objects gets no more marketing at once', function () {
    $p = writesIn();
    asksPrivacy('object');
    expect($p->refresh()->may_market)->toBeFalse();
});

test('old contacts go only after the time HQ chose, and only when nothing is open', function () {
    writesIn('quiet@example.org', false);
    writesIn('agreed@example.org', true);
    $busy = writesIn('busy@example.org', false);
    $this->travel(13)->months();
    Activity::log(Lead::query()->where('person_id', $busy->id)->sole(), 'call', 'We spoke');
    $this->artisan('privacy:clean');
    expect(Person::query()->whereNotNull('email')->count())->toBe(3);
    app(Settings::class)->change('privacy.keep_months', 12, now(), null, staff());
    $this->artisan('privacy:clean');
    expect(Person::query()->whereNotNull('email')->orderBy('email')->pluck('email')->all())->toBe(['agreed@example.org', 'busy@example.org'])->and(Enquiry::query()->where('email', 'quiet@example.org')->exists())->toBeFalse();
});

test('staff write down a request made by phone', function () {
    $p = writesIn();
    $this->actingAs(staff())->post('/hq/privacy', ['name' => 'Nomsa', 'person_id' => $p->id, 'kind' => 'see', 'checked_how' => ''])->assertSessionHasErrors('checked_how');
    $this->post('/hq/privacy', ['name' => 'Nomsa', 'person_id' => $p->id, 'kind' => 'see', 'checked_how' => 'I phoned the number on file'])->assertSessionHasNoErrors();
    $r = PrivacyRequest::query()->sole();
    expect($r->known())->toBeTrue()->and($r->due_on->toDateString())->toBe('2027-03-03');
    $this->post("/hq/privacy/{$r->id}/finish", ['refuse' => true])->assertSessionHasErrors('outcome');
});

test('a client account is closed with the rest, and staff cannot be deleted this way', function () {
    $p = writesIn();
    $u = User::factory()->role('client')->create(['name' => 'Nomsa Khumalo', 'email' => 'nomsa@example.org']);
    $r = asksPrivacy('delete');
    $admin = staff();
    $this->actingAs($admin)->post("/hq/privacy/{$r->id}/erase", ['sure' => $r->reference, 'password' => 'password'])->assertSessionHasNoErrors();
    expect($u->refresh()->suspended_at)->not->toBeNull()->and($u->email)->not->toContain('nomsa')->and($u->roles)->toBe([])->and(everything())->not->toContain('Nomsa');
    auth()->logout();
    $s = staff('sales');
    $own = asksPrivacy('delete', $s->email);
    $this->actingAs($admin)->post("/hq/privacy/{$own->id}/erase", ['sure' => $own->reference, 'password' => 'password'])->assertSessionHasErrors('erase');
});
