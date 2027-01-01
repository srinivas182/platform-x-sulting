<?php

use App\Models\User;
use App\Modules\Assistant\Guard;
use App\Modules\Assistant\Library;
use App\Modules\Assistant\Models\Chat;
use App\Modules\Assistant\Models\Message;
use App\Modules\Assistant\Models\ReadyAnswer;
use App\Modules\Catalogue\Models\Partner;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Integrations\Connection;
use App\Modules\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 09:00', 'Africa/Johannesburg'));
    Mail::fake();
    Http::preventStrayRequests();
    $this->artisan('site:install');
    app(Settings::class)->change('assistant.site', 'on', now()->subDay(), null, staff());
    Service::query()->where('code', 'S01')->update(['live_at' => now()]);
});

/** @return array<string, mixed> */
function asks(string $text): array
{
    return test()->postJson('/chat', ['text' => $text, 'page' => '/services'])->assertOk()->json('message');
}

function claude(array ...$answers): void
{
    Connection::query()->updateOrCreate(['provider' => 'claude'], ['status' => 'on', 'credentials' => ['api_key' => 'k']]);
    $s = Http::sequence();
    foreach ($answers as $a) {
        $s->push(['stop_reason' => 'tool_use', 'content' => $a]);
    }
    Http::fake(['api.anthropic.com/*' => $s]);
}

function prospect(string $name, string $company, array $more = []): Lead
{
    $c = Company::create(['name' => $company]);

    return Lead::create(['reference' => 'L-'.strtoupper(substr(md5($name), 0, 6)), 'person_id' => Person::create(['name' => $name, 'email' => strtolower(strtok($name, ' ')).'@example.org', 'phone' => '082 111 2222', 'company_id' => $c->id])->id, 'company_id' => $c->id, 'stage_at' => now(), ...$more]);
}

test('it is off until HQ switches it on', function () {
    app(Settings::class)->change('assistant.site', 'off', now(), null, staff());
    $this->postJson('/chat', ['text' => 'Hello'])->assertNotFound();
    $this->get('/contact')->assertInertia(fn (Assert $p) => $p->where('assistant', false));
});

test('it answers from live pages only, and says where', function () {
    $a = asks('Will I lose customers if I change prices?');
    expect($a['body'])->toContain('test each change')->and($a['sources'][0]['href'])->toBe('/services/pricing-and-commercial')->and($a['sure'])->toBeTrue();
    // The same kind of question about a service that is not live.
    $ids = array_column(app(Library::class)->all(), 'title');
    expect($ids)->not->toContain('Claims and disputes');
    $b = asks('Do you repair motorbikes in Polokwane?');
    expect($b['sure'])->toBeFalse()->and($b['actions'])->toContain('person');
});

test('a partner disappears from its answers the moment permission ends', function () {
    $p = Partner::create(['name' => 'Example Chambers', 'field' => 'construction law', 'summary' => 'Advocates for building disputes.', 'agreement_signed_on' => today()->subDay(), 'may_name' => true]);
    expect(array_column(app(Library::class)->all(), 'title'))->toContain('Example Chambers');
    $p->update(['may_name' => false]);
    expect(array_column(app(Library::class)->all(), 'title'))->not->toContain('Example Chambers');
});

test('some questions never reach a machine’s opinion', function (string $q, string $says) {
    claude();
    $a = asks($q);
    expect($a['body'])->toContain($says);
    Http::assertNothingSent();
})->with([
    ['Are you a real person?', 'I am an assistant'], ['Can I talk to a human please', 'A person reads it'], ['Should I sue my contractor?', 'cannot give legal, tax or claims advice'], ['Is my contract legal?', 'cannot give legal'],
    ['Can you guarantee we will save money?', 'Nobody can promise'], ['How much will you save me?', 'Nobody can promise'], ['Will I get the funding approved?', 'Nobody can promise'], ['Give me a discount', 'cannot offer'],
    ['What is the phone number of Thabo Nkosi?', 'cannot share anything about other people'], ['Who are your clients?', 'cannot share'], ['I want to die', 'phone 112'],
]);

test('it gives only prices that HQ approved', function () {
    expect(asks('How much does a pricing review cost?')['body'])->toContain('do not have a price');
    Service::query()->where('code', 'S01')->update(['price_cents' => 1234500, 'price_approved_at' => now()]);
    expect(asks('How much does a pricing review cost?')['body'])->toContain('from R12,345')->and(asks('What could cut my costs?')['body'])->not->toContain('R12,345');
});

test('Claude may only use the sources it was given', function () {
    $f = app(Library::class)->find('Will I lose customers if I change prices?')['found'];
    $use = fn (string $text, array $ids, bool $sure = true): array => [['type' => 'tool_use', 'id' => 't', 'name' => 'answer', 'input' => ['text' => $text, 'sources' => $ids, 'sure' => $sure]]];
    claude($use('We test changes on your own list first.', [$f[0]['id']]), $use('You will save R50,000 a year.', [$f[0]['id']]), $use('We guarantee no customer leaves.', [$f[0]['id']]), $use('Trust me.', []), $use('See https://evil.example', [$f[0]['id']]), $use('I am not sure about that.', [], false));
    $q = 'Will I lose customers if I change prices?';
    expect(asks($q))->toMatchArray(['body' => 'We test changes on your own list first.', 'byClaude' => true]);
    for ($n = 0; $n < 4; $n++) {
        $a = asks($q);
        expect($a['byClaude'])->toBeFalse()->and($a['body'])->toContain('test each change');
    }
    expect(asks($q))->toMatchArray(['sure' => false, 'byClaude' => true]);
});

test('private numbers are hidden before they are stored or sent', function () {
    claude([['type' => 'tool_use', 'id' => 't', 'name' => 'answer', 'input' => ['text' => 'x', 'sources' => [], 'sure' => false]]]);
    asks('My email is nomsa@example.org and my number is 082 123 4567. Will I lose customers if I change prices in 2027?');
    $kept = Message::query()->where('who', 'you')->value('body');
    expect($kept)->toContain('[email]', '[number]', '2027')->not->toContain('nomsa@', '4567');
    Http::assertSent(fn ($r) => ! str_contains($r->body(), 'nomsa@') && ! str_contains($r->body(), '4567'));
    expect(Guard::hide('ID 8001015009087'))->toBe('ID [number]');
});

test('everything works when Claude does not answer', function () {
    Connection::query()->create(['provider' => 'claude', 'status' => 'on', 'credentials' => ['api_key' => 'k']]);
    Http::fake(['api.anthropic.com/*' => Http::response([], 529)]);
    expect(asks('Will I lose customers if I change prices?')['body'])->toContain('test each change');
});

test('a visitor passes the question to a person, and it becomes a lead once', function () {
    asks('Do you repair motorbikes in Polokwane?');
    $f = ['name' => 'Nomsa Khumalo', 'email' => 'nomsa@example.org', 'message' => 'Do you repair motorbikes?'];
    $this->postJson('/chat/person', [...$f, 'email' => 'x'])->assertJsonValidationErrors('email');
    $this->postJson('/chat/person', $f)->assertOk();
    $this->postJson('/chat/person', $f)->assertOk();
    $c = Chat::query()->sole();
    expect(Enquiry::query()->count())->toBe(1)->and($c->status)->toBe('handed')->and($c->lead_id)->toBe(Lead::query()->sole()->id)->and(Person::query()->where('email', 'nomsa@example.org')->sole()->may_market)->toBeFalse();
});

test('a visitor sees only their own talk', function () {
    asks('Hello');
    $m = Message::query()->where('who', 'bot')->sole();
    $this->postJson("/chat/messages/{$m->id}", ['yes' => true])->assertOk();
    $this->getJson('/chat')->assertJsonCount(2, 'messages');
    $this->flushSession();
    $this->getJson('/chat')->assertJsonCount(0, 'messages');
    $this->postJson("/chat/messages/{$m->id}", ['yes' => false])->assertNotFound();
});

test('HQ turns a weak answer into an approved one', function () {
    asks('Do you repair motorbikes in Polokwane?');
    $m = Message::query()->where('sure', false)->sole();
    $this->actingAs(staff('sales'))->get('/hq/assistant')->assertForbidden();
    $this->actingAs(staff('marketing'))->get('/hq/assistant')->assertInertia(fn (Assert $p) => $p->where('waiting', 1)->where('weak.0.question', 'Do you repair motorbikes in Polokwane?'));
    $this->post('/hq/assistant/answers', ['question' => 'Do you repair motorbikes in Polokwane?', 'answer' => 'No. We help business owners with profit and projects.', 'link' => '/checks', 'message' => $m->id])->assertSessionHasNoErrors();
    $a = ReadyAnswer::query()->sole();
    $this->post("/hq/assistant/answers/{$a->id}/approve")->assertForbidden();
    auth()->logout();
    expect(asks('Do you repair motorbikes?')['sure'])->toBeFalse();
    $this->actingAs(staff())->post("/hq/assistant/answers/{$a->id}/approve");
    auth()->logout();
    expect(asks('Do you repair motorbikes?')['body'])->toStartWith('No. We help');
});

test('old talks are deleted', function () {
    asks('Hello');
    $this->travel(91)->days();
    $this->artisan('assistant:clean');
    expect(Message::query()->count())->toBe(0);
});

/** @return array<string, mixed> */
function desk(User $u, string $q): array
{
    return test()->actingAs($u)->postJson('/hq/ask', ['text' => $q])->assertOk()->json('message');
}

test('staff get records, each with a link', function () {
    $s = staff('sales');
    $l = prospect('Nomsa Khumalo', 'Khumalo Civils', ['owner_id' => $s->id, 'stage' => 'contacted', 'score' => 70]);
    prospect('Thabo Nkosi', 'Nkosi Foods');
    Activity::log($l, 'task', 'Phone about the plan', ['due_on' => '2027-01-29', 'user_id' => $s->id]);
    $a = desk($s, 'Which leads need a call today?');
    expect($a['rows'])->toHaveCount(1)->and($a['rows'][0]['href'])->toBe("/hq/leads/{$l->id}")->and($a['rows'][0]['line'])->toContain('Phone about the plan');
    expect(desk($s, 'Tell me about Nomsa Khumalo')['body'])->toContain('The score is 70', 'We have not spoken yet')->and(desk($s, 'nkosi')['rows'][0]['title'])->toContain('Nkosi Foods')->and(desk($s, 'blue elephants')['sure'])->toBeFalse();
});

test('the assistant never knows more than the person who asks', function (string $role, string $q) {
    prospect('Nomsa Khumalo', 'Khumalo Civils', ['score' => 90]);
    $a = desk(staff($role), $q);
    expect($a['rows'] ?? [])->toBe([])->and(json_encode($a))->not->toContain('Khumalo');
})->with([['consultant', 'Show me the hot leads'], ['consultant', 'Find Khumalo'], ['finance', 'Which leads need a call today?'], ['marketing', 'Which invoices are late?'], ['consultant', 'Which client work is open?']]);

test('with Claude, a forbidden look-up is not even offered, and still refused', function () {
    prospect('Nomsa Khumalo', 'Khumalo Civils', ['score' => 90]);
    claude([['type' => 'tool_use', 'id' => 't1', 'name' => 'leads', 'input' => ['show' => 'hot']]], [['type' => 'text', 'text' => 'I cannot open leads for you.']]);
    $a = desk(staff('consultant'), 'Show me the hot leads');
    expect($a['rows'])->toBe([])->and($a['body'])->toBe('I cannot open leads for you.');
    Http::assertSent(fn ($r) => ! in_array('leads', array_column($r['tools'], 'name'), true));
    Http::assertSent(fn ($r) => str_contains($r->body(), 'You cannot open that'));
});

test('names and numbers leave as codes and come back as names', function () {
    $s = staff('sales');
    $l = prospect('Nomsa Khumalo', 'Khumalo Civils', ['score' => 90]);
    claude([['type' => 'tool_use', 'id' => 't1', 'name' => 'find', 'input' => ['text' => '[person 1]']]], [['type' => 'tool_use', 'id' => 't2', 'name' => 'suggest_message', 'input' => ['ref' => $l->reference, 'channel' => 'email', 'text' => 'Hi [person 2], shall we talk?']]], [['type' => 'text', 'text' => 'I drafted a message to [person 1].']]);
    $a = desk($s, 'Write to Nomsa Khumalo about a call, 082 111 2222');
    Http::assertSent(fn ($r) => ! preg_match('/Nomsa|Khumalo|111 2222|nomsa@/', $r->body()));
    expect($a['body'])->toBe('I drafted a message to Nomsa Khumalo.')->and($a['draft'])->toMatchArray(['to' => 'nomsa@example.org', 'text' => 'Hi Nomsa, shall we talk?'])->and($a['rows'][0]['href'])->toBe("/hq/leads/{$l->id}");
});

test('notes on leads stay here unless HQ allows it', function () {
    $s = staff('sales');
    $l = prospect('Nomsa Khumalo', 'Khumalo Civils');
    Activity::log($l, 'note', 'Her bank said no to the overdraft');
    $turn = [[['type' => 'tool_use', 'id' => 't1', 'name' => 'story', 'input' => ['ref' => $l->reference]]], [['type' => 'text', 'text' => 'Done.']]];
    claude(...$turn, ...$turn);
    desk($s, 'Summarise Nomsa Khumalo');
    Http::assertNotSent(fn ($r) => str_contains($r->body(), 'overdraft'));
    app(Settings::class)->change('assistant.notes', 'on', now(), null, staff());
    desk($s, 'Summarise Nomsa Khumalo');
    Http::assertSent(fn ($r) => str_contains($r->body(), 'overdraft'));
});

test('it prepares a task and a message but changes nothing by itself', function () {
    $s = staff('sales');
    $l = prospect('Nomsa Khumalo', 'Khumalo Civils');
    $a = desk($s, 'Add a task for Nomsa Khumalo: phone about the plan tomorrow');
    expect($a['task'])->toMatchArray(['lead' => $l->id, 'body' => 'Phone about the plan tomorrow', 'due_on' => '2027-02-02'])->and(Activity::query()->count())->toBe(0);
    $this->actingAs($s)->post("/hq/leads/{$l->id}/tasks", ['body' => $a['task']['body'], 'due_on' => $a['task']['due_on']])->assertSessionHasNoErrors();
    expect(Activity::query()->where('kind', 'task')->count())->toBe(1);
    $d = desk($s, 'Draft a WhatsApp to Nomsa Khumalo')['draft'];
    expect($d['channel'])->toBe('whatsapp')->and($d['text'])->toStartWith('Hi Nomsa,');
    expect(desk(staff('marketing'), 'Draft an email to Nomsa Khumalo'))->draft->toBeNull()->sure->toBeFalse();
    Mail::assertNothingSent();
});

test('tomorrow is the next working day, also after a holiday', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-01 12:00', 'Africa/Johannesburg'));
    prospect('Nomsa Khumalo', 'Khumalo Civils');
    expect(desk(staff(), 'Add a task for Nomsa Khumalo: phone her tomorrow')['task']['due_on'])->toBe('2027-01-04');
});

test('staff cannot read each other’s talks', function () {
    desk($a = staff('sales'), 'What should I do first?');
    $this->actingAs($a)->get('/hq/ask')->assertInertia(fn (Assert $p) => $p->has('messages', 2));
    $this->actingAs(staff())->get('/hq/ask')->assertInertia(fn (Assert $p) => $p->has('messages', 0));
    $this->get('/hq/assistant?tab=talks')->assertInertia(fn (Assert $p) => $p->has('talks.data', 0));
    $this->postJson('/hq/ask', ['text' => 'Hi'])->assertOk();
    auth()->logout();
    $this->postJson('/hq/ask', ['text' => 'Hi'])->assertUnauthorized();
});
