<?php

use App\Models\User;
use App\Modules\Billing\Invoicing;
use App\Modules\Billing\Ledger;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Results;
use App\Modules\Campaigns\Sender;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Integrations\Connection;
use App\Modules\Messaging\Hours;
use App\Modules\Messaging\Models\Outbox;
use App\Modules\Messaging\Models\WhatsAppTemplate;
use App\Modules\Messaging\PersonMail;
use App\Modules\Messaging\SendMessage;
use App\Modules\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 09:00', 'Africa/Johannesburg'));
    Mail::fake();
    Http::preventStrayRequests();
    $this->artisan('site:install');
});

function online(): void
{
    $by = staff();
    foreach (['billing.legal_name' => 'Example Advice (Pty) Ltd', 'billing.address' => "1 Example Road\nPretoria"] as $k => $v) {
        app(Settings::class)->change($k, $v, now()->subDay(), null, $by);
    }
    Connection::query()->updateOrCreate(['provider' => 'email'], ['status' => 'on', 'credentials' => ['host' => 'smtp.example.com', 'port' => '587', 'username' => 'x', 'password' => 'x', 'from' => 'x@example.com']]);
    Connection::query()->updateOrCreate(['provider' => 'whatsapp'], ['status' => 'on', 'credentials' => ['phone_number_id' => '111', 'token' => 'tok', 'account_id' => '222', 'app_secret' => 'shh', 'verify_token' => 'long-word']]);
}

function contact(string $name, array $more = []): Person
{
    return Person::create(['name' => $name, 'email' => mb_strtolower($name).'@example.org', 'may_market' => true, 'permission_note' => 'Ticked the box', ...$more]);
}

function plan(array $more = []): Campaign
{
    return Campaign::create(['code' => 'abc'.random_int(1000, 9999), 'name' => 'Test campaign', 'subject' => 'A question, {name}', 'body' => "Hi {name},\n\nHow is {company}?\n\n{us}", 'button' => 'Choose a check', 'link' => '/checks', 'tested_revision' => 1, 'created_by' => staff('marketing')->id, ...$more]);
}

test('only people who agreed get a campaign, and everyone else is left out with the reason', function () {
    online();
    contact('Nomsa');
    contact('Never', ['may_market' => false, 'permission_note' => null]);
    contact('Stopped', ['may_market' => false, 'permission_note' => 'Asked us to stop on 3 January 2027.']);
    contact('Nomail', ['email' => null]);
    $c = plan();
    $this->actingAs(staff())->get("/hq/campaigns/{$c->id}")->assertInertia(fn (Assert $p) => $p->where('count.in', 1)->has('count.out', 3)->where('missing', []));
    $this->post("/hq/campaigns/{$c->id}/ask")->assertSessionHasNoErrors();
    $this->artisan('messages:tick');
    Mail::assertSent(PersonMail::class, 1);
    Mail::assertSent(PersonMail::class, fn ($m) => $m->hasTo('nomsa@example.org') && $m->m['subject'] === 'A question, Nomsa' && str_contains($m->render(), 'How is your company?'));
    expect(Outbox::query()->where('status', 'skipped')->pluck('reason')->sort()->values()->all())->toBe(['No address or number', 'They asked us to stop', 'They have not agreed to this']);
    $this->artisan('messages:tick');
    expect($c->refresh()->status)->toBe('sent');
    Mail::assertSent(PersonMail::class, 1);
});

test('marketing needs approval, and only an administrator can give it', function () {
    online();
    contact('Nomsa');
    $c = plan();
    $m = staff('marketing');
    $this->actingAs($m)->post("/hq/campaigns/{$c->id}/ask")->assertSessionHasNoErrors();
    expect($c->refresh()->status)->toBe('review');
    $this->artisan('messages:tick');
    Mail::assertNothingSent();
    $this->put("/hq/campaigns/{$c->id}", ['name' => 'x', 'goal' => 'check', 'audience' => ['who' => 'all'], 'subject' => 'Changed'])->assertSessionHasErrors('send');
    $this->actingAs($m)->post("/hq/campaigns/{$c->id}/back", ['note' => 'x'])->assertForbidden();
    $this->actingAs(staff('sales'))->post("/hq/campaigns/{$c->id}/ask")->assertForbidden();
    $admin = staff();
    $this->actingAs($admin)->get('/hq')->assertSee('asks you to approve it');
    $this->post("/hq/campaigns/{$c->id}/back")->assertSessionHasErrors('note');
    $this->post("/hq/campaigns/{$c->id}/ask");
    expect($c->refresh()->approved_by)->toBe($admin->name);
    // With a limit set by HQ, a small one may go by itself.
    app(Settings::class)->change('marketing.approve_above', 5, now(), null, $admin);
    $d = plan();
    $this->actingAs($m)->post("/hq/campaigns/{$d->id}/ask");
    expect($d->refresh()->status)->toBe('approved');
});

test('a campaign cannot go out untested, unconnected, to a hidden page or with an unknown blank', function (array $more, string $says) {
    online();
    contact('Nomsa');
    if (isset($more['off'])) {
        Connection::query()->where('provider', 'email')->delete();
        $more = [];
    }
    $c = plan($more);
    $this->actingAs(staff())->post("/hq/campaigns/{$c->id}/ask")->assertSessionHasErrors('send');
    expect(implode(' ', app(Sender::class)->missing($c)))->toContain($says);
})->with([[['tested_revision' => null], 'test of this version'], [['off' => 1], 'not connected'], [['link' => '/checks/profit-leak-finder'], 'not live'], [['body' => 'Hi {nmae}'], '{nmae}']]);

test('someone who says stop after approval gets nothing', function () {
    online();
    $p = contact('Nomsa');
    contact('Thabo');
    $c = plan();
    $this->actingAs(staff())->post("/hq/campaigns/{$c->id}/ask");
    Queue::fake();
    $this->artisan('messages:tick');
    $o = Outbox::query()->where('person_id', $p->id)->sole();
    expect($o->status)->toBe('queued');
    $p->update(['may_market' => false, 'permission_note' => 'Asked us to stop on 1 February 2027.']);
    app()->call([new SendMessage($o->id), 'handle']);
    expect($o->refresh()->status)->toBe('skipped')->and($o->reason)->toBe('They asked us to stop');
    $this->post("/hq/campaigns/{$c->id}/stop")->assertSessionHasNoErrors();
    expect(Outbox::query()->where('status', 'queued')->count())->toBe(0)->and($c->refresh()->status)->toBe('stopped');
    Mail::assertNothingSent();
});

test('one press stops the emails, also when a mail program does it', function () {
    online();
    $p = contact('Nomsa');
    $o = Outbox::create(['token' => str_repeat('a', 40), 'person_id' => $p->id, 'channel' => 'email', 'kind' => 'marketing', 'content' => ['subject' => 'x', 'body' => 'x', 'link' => '/checks', 'button' => 'x']]);
    $mail = PersonMail::of($o->load('person'));
    expect($mail->headers()->text)->toMatchArray(['List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'])->and($mail->render())->toContain("/stop/{$o->token}", 'Example Advice (Pty) Ltd', '1 Example Road, Pretoria');
    // Looking at the page changes nothing, because mail filters open links by themselves.
    $this->get("/stop/{$o->token}")->assertInertia(fn (Assert $a) => $a->where('stopped', false)->where('meta.index', false))->assertDontSee('Nomsa');
    expect($p->refresh()->may_market)->toBeTrue();
    $this->post("/stop/{$o->token}", ['List-Unsubscribe' => 'One-Click'])->assertOk();
    expect($p->refresh()->may_market)->toBeFalse()->and($p->permission_note)->toStartWith('Asked us to stop');
    $this->get('/stop/'.str_repeat('b', 40))->assertNotFound();
});

test('a stop survives a merge and its undo', function () {
    $keep = contact('Nomsa');
    $gone = contact('Nomsak', ['may_market' => false, 'permission_note' => 'Asked us to stop on 3 January 2027.']);
    $this->actingAs(staff())->post('/hq/duplicates/merge', ['type' => 'person', 'keep' => $keep->id, 'gone' => $gone->id])->assertSessionHasNoErrors();
    expect($keep->refresh()->may_market)->toBeFalse();
    $this->post('/hq/duplicates/'.DB::table('crm_merges')->value('id').'/undo');
    expect($keep->refresh()->may_market)->toBeFalse();
});

test('nobody gets more than the monthly limit', function () {
    online();
    $p = contact('Nomsa');
    for ($n = 0; $n < 4; $n++) {
        Outbox::create(['token' => str_repeat((string) $n, 40), 'person_id' => $p->id, 'channel' => 'email', 'kind' => 'marketing', 'status' => 'sent', 'sent_at' => now()->subDays(5)]);
    }
    $c = plan();
    $this->actingAs(staff())->get("/hq/campaigns/{$c->id}")->assertInertia(fn (Assert $a) => $a->where('count.in', 0)->where('count.out.0.why', 'They already had enough messages this month'));
    $this->travel(26)->days();
    $this->get("/hq/campaigns/{$c->id}")->assertInertia(fn (Assert $a) => $a->where('count.in', 1));
});

test('messages keep to the allowed hours', function (string $at, bool $open, string $next) {
    $t = CarbonImmutable::parse($at, 'Africa/Johannesburg');
    expect(Hours::open($t))->toBe($open)->and(Hours::next($t)->format('Y-m-d H:i'))->toBe($next);
})->with([
    ['2027-02-01 08:00', true, '2027-02-01 08:00'], ['2027-02-01 20:00', false, '2027-02-02 08:00'], ['2027-02-06 08:30', false, '2027-02-06 09:00'], ['2027-02-06 13:00', false, '2027-02-08 08:00'],
    ['2027-02-07 10:00', false, '2027-02-08 08:00'], ['2027-03-26 10:00', false, '2027-03-27 09:00'],
]);

test('a planned time outside the allowed hours is refused, and nothing leaves on a Sunday', function () {
    online();
    contact('Nomsa');
    $c = plan();
    $f = ['name' => 'x', 'goal' => 'check', 'audience' => ['who' => 'all'], 'subject' => $c->subject, 'body' => $c->body, 'button' => $c->button, 'link' => $c->link];
    $this->actingAs(staff())->put("/hq/campaigns/{$c->id}", [...$f, 'send_at' => '2027-02-07T10:00'])->assertSessionHasErrors('send_at');
    $this->put("/hq/campaigns/{$c->id}", [...$f, 'send_at' => '2027-02-03T10:00'])->assertSessionHasNoErrors();
    $this->post("/hq/campaigns/{$c->id}/ask")->assertSessionHasNoErrors();
    $this->artisan('messages:tick');
    Mail::assertNothingSent();
    $this->travelTo(CarbonImmutable::parse('2027-02-07 10:00', 'Africa/Johannesburg'));
    $this->artisan('messages:tick');
    Mail::assertNothingSent();
    $this->travelTo(CarbonImmutable::parse('2027-02-08 08:00', 'Africa/Johannesburg'));
    $this->artisan('messages:tick');
    Mail::assertSent(PersonMail::class, 1);
});

test('a changed message must be tested again, and the test goes only to the sender', function () {
    online();
    contact('Nomsa');
    $c = plan();
    $m = staff('marketing');
    $this->actingAs($m)->put("/hq/campaigns/{$c->id}", ['name' => 'x', 'goal' => 'check', 'audience' => ['who' => 'all'], 'subject' => 'New', 'subject_b' => 'Other', 'body' => $c->body, 'button' => 'Go', 'link' => '/checks']);
    expect($c->refresh()->revision)->toBe(2);
    $this->post("/hq/campaigns/{$c->id}/ask")->assertSessionHasErrors('send');
    $this->post("/hq/campaigns/{$c->id}/test")->assertSessionHasNoErrors();
    Mail::assertSent(PersonMail::class, 2);
    Mail::assertSent(PersonMail::class, fn ($x) => $x->hasTo($m->email) && str_starts_with($x->m['subject'], 'Test: '));
    expect($c->refresh()->tested_revision)->toBe(2);
});

test('a click is followed to a client and their money', function () {
    online();
    $p = contact('Nomsa');
    contact('Thabo');
    $c = plan(['subject_b' => 'Another question']);
    $this->actingAs(staff())->post("/hq/campaigns/{$c->id}/ask");
    $this->artisan('messages:tick');
    auth()->logout();
    $o = Outbox::query()->where('person_id', $p->id)->sole();
    expect(Outbox::query()->pluck('version')->sort()->values()->all())->toBe(['a', 'b']);
    // A mail filter opens the link at once.
    $this->withHeader('User-Agent', 'Mozilla/5.0')->get("/go/{$o->token}")->assertRedirect('/checks');
    expect($o->refresh()->clicked_at)->toBeNull();
    $this->travel(5)->minutes();
    $this->get("/go/{$o->token}")->assertRedirect('/checks');
    expect($o->refresh()->clicked_at)->not->toBeNull();
    $this->post('/enquiry', ['name' => 'Nomsa', 'email' => 'nomsa@example.org', 'message' => 'Please help us.'])->assertSessionHasNoErrors();
    $l = Lead::query()->sole();
    expect($l->source['campaign'])->toBe($c->code);
    $l->update(['stage' => 'won', 'stage_at' => now()]);
    $i = app(Invoicing::class)->draft($l, 'extra', 'Work', [['text' => 'Work', 'qty' => 1, 'each' => 1000000]], 15, 1000000, 150000, null);
    $i->update(['number' => 'INV-1', 'issued_on' => now(), 'due_on' => now()]);
    app(Ledger::class)->record(Invoice::query()->sole(), 'bank', 1150000, now(), null);
    $r = app(Results::class)->for($c->refresh());
    expect(array_column($r['steps'], 'n'))->toBe([2, 1, 0, 0, 1])->and($r['money'])->toBe(10000)->and($r['versions']['says'])->toContain('Too few');
    $this->actingAs(staff('sales'))->get("/hq/campaigns/{$c->id}")->assertInertia(fn (Assert $a) => $a->where('results.money', 10000));
});

test('a winner is named only when it is unlikely to be luck', function () {
    expect(Results::verdict(50, 20, 50, 1))->toContain('Too few')->and(Results::verdict(200, 20, 200, 18))->toContain('No clear winner')->and(Results::verdict(500, 60, 500, 25))->toContain('first subject did better');
});

test('whatsapp uses only approved templates and its own permission', function () {
    online();
    Http::fake(['graph.facebook.com/v23.0/222/*' => Http::response(['data' => [
        ['name' => 'hello', 'language' => 'en', 'status' => 'APPROVED', 'category' => 'MARKETING', 'components' => [['type' => 'BODY', 'text' => 'Hi {{1}}, a new check is ready.']]],
        ['name' => 'two', 'language' => 'en', 'status' => 'APPROVED', 'category' => 'MARKETING', 'components' => [['type' => 'BODY', 'text' => '{{1}} {{2}}']]],
        ['name' => 'no', 'language' => 'en', 'status' => 'REJECTED', 'category' => 'MARKETING', 'components' => [['type' => 'BODY', 'text' => 'x']]],
    ]]), 'graph.facebook.com/v23.0/111/messages' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
    $this->actingAs(staff())->post('/hq/campaigns/templates')->assertSessionHasNoErrors();
    expect(WhatsAppTemplate::query()->usable()->pluck('name')->all())->toBe(['hello']);
    // Nomsa agreed to email only.
    contact('Nomsa', ['phone' => '082 111 2222']);
    $t = contact('Thabo', ['phone' => '083 111 2222', 'may_whatsapp' => true, 'whatsapp_note' => 'Ticked']);
    $c = plan(['channel' => 'whatsapp', 'template_id' => WhatsAppTemplate::query()->where('name', 'hello')->value('id')]);
    $this->post("/hq/campaigns/{$c->id}/ask")->assertSessionHasNoErrors();
    $this->artisan('messages:tick');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/messages') && $r['to'] === '27831112222' && $r['template']['components'][0]['parameters'][0]['text'] === 'Thabo');
    $o = Outbox::query()->where('person_id', $t->id)->sole();
    expect($o->status)->toBe('sent')->and(Outbox::query()->where('status', 'skipped')->count())->toBe(1);
    $send = function (array $value, string $key = 'shh') {
        $body = json_encode(['entry' => [['changes' => [['value' => $value]]]]]);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $key)], $body);
    };
    $send(['statuses' => [['id' => 'wamid.1', 'status' => 'read']]], 'wrong')->assertForbidden();
    $send(['statuses' => [['id' => 'wamid.1', 'status' => 'read']]])->assertOk();
    expect($o->refresh()->delivered_at)->not->toBeNull();
    $send(['messages' => [['from' => '27831112222', 'id' => 'in.1', 'text' => ['body' => 'STOP']]]])->assertOk();
    $send(['messages' => [['from' => '27831112222', 'id' => 'in.1', 'text' => ['body' => 'STOP']]]])->assertOk();
    expect($t->refresh()->may_whatsapp)->toBeFalse()->and($t->may_market)->toBeTrue()->and(Activity::query()->where('kind', 'reply')->count())->toBe(1);
    $this->get('/webhooks/whatsapp?hub_verify_token=long-word&hub_challenge=42')->assertOk()->assertSee('42');
    $this->get('/webhooks/whatsapp?hub_verify_token=no&hub_challenge=42')->assertForbidden();
});

test('only the person gives whatsapp permission, for the number they typed', function () {
    $f = ['name' => 'Nomsa', 'email' => 'nomsa@example.org', 'message' => 'Please help us.', 'may_whatsapp' => true];
    $this->post('/enquiry', $f);
    $p = Person::query()->sole();
    expect($p->may_whatsapp)->toBeFalse();
    $this->post('/enquiry', [...$f, 'phone' => '082 111 2222']);
    expect($p->refresh()->may_whatsapp)->toBeTrue()->and($p->may_market)->toBeFalse();
    $this->actingAs(staff())->put("/hq/clients/people/{$p->id}", ['name' => 'Nomsa', 'email' => $p->email, 'phone' => '082 999 2222']);
    expect($p->refresh()->may_whatsapp)->toBeFalse();
});

test('every ready campaign is complete and uses known blanks', function () {
    $this->actingAs(staff('marketing'))->get('/hq/campaigns')->assertInertia(fn (Assert $a) => $a->has('ready', 25));
    foreach (['launch', 's-S01', 'x-construction'] as $id) {
        $this->post('/hq/campaigns', ['ready' => $id])->assertRedirect();
        $c = Campaign::query()->latest('id')->firstOrFail();
        expect($c->subject)->not->toBeEmpty()->and(implode(' ', app(Sender::class)->missing($c)))->not->toContain('blank')->not->toContain('Write a subject');
    }
});

test('emails we send show on the story by subject, without their content', function () {
    $p = contact('Nomsa');
    Mail::swap(new MailManager(app()));
    config(['mail.default' => 'array']);
    Mail::to('nomsa@example.org')->send(new PersonMail(['subject' => 'Your result', 'paragraphs' => ['Secret words'], 'button' => null, 'url' => null, 'why' => 'x', 'stop' => null]));
    expect(Activity::query()->where('kind', 'sent')->sole()->only(['body', 'person_id']))->toBe(['body' => 'Your result', 'person_id' => $p->id]);
    Mail::to(User::factory()->create()->email)->send(new PersonMail(['subject' => 'Staff', 'paragraphs' => [], 'button' => null, 'url' => null, 'why' => 'x', 'stop' => null]));
    expect(Activity::query()->where('kind', 'sent')->count())->toBe(1);
});
