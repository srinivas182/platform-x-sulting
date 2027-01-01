<?php

use App\Modules\Api\Deliver;
use App\Modules\Api\Models\ApiKey;
use App\Modules\Api\Models\Delivery;
use App\Modules\Api\Models\Hook;
use App\Modules\Api\Tell;
use App\Modules\Billing\Invoicing;
use App\Modules\Billing\Ledger;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Health\Health;
use App\Modules\Privacy\Eraser;
use App\Modules\Privacy\Found;
use App\Support\PublicAddress;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 09:00', 'Africa/Johannesburg'));
    Mail::fake();
    Http::preventStrayRequests();
});

/** @param list<string> $rights */
function api(array $rights = ['leads.read', 'leads.write', 'clients.read', 'invoices.read'], int $days = 30): array
{
    return ['Authorization' => 'Bearer '.ApiKey::issue('Trade fair app', $rights, $days, 'X')[1]];
}

function newLead(string $name = 'Nomsa Example', array $more = []): Lead
{
    $c = Company::create(['name' => "{$name} Ltd"]);

    return Lead::create(['reference' => 'L-'.strtoupper(substr(md5($name), 0, 6)), 'person_id' => Person::create(['name' => $name, 'email' => md5($name).'@example.org', 'company_id' => $c->id])->id, 'company_id' => $c->id, 'stage_at' => now(), ...$more]);
}

function sentInvoice(Lead $l): Invoice
{
    $i = app(Invoicing::class)->draft($l, 'extra', 'Work', [['text' => 'Work', 'qty' => 1, 'each' => 100000]], 15, 100000, 15000, null);
    $i->update(['number' => 'INV-00001', 'state' => 'issued', 'issued_on' => '2027-02-01', 'due_on' => '2027-02-08', 'bill_to' => ['name' => 'Nomsa', 'company' => 'Example Ltd']]);

    return $i;
}

/** @param list<string> $events */
function listens(array $events): Hook
{
    // A plain public number, so no test has to look up a name.
    return Hook::create(['name' => 'Books', 'url' => 'https://8.8.8.8/in', 'events' => $events, 'secret' => 'whsec_'.base64_encode(str_repeat('k', 32))]);
}

test('nobody gets in without a working key', function () {
    $l = newLead();
    foreach ([[], ['Authorization' => 'Bearer nonsense'], ['Authorization' => 'Bearer xs_'.str_repeat('a', 40)]] as $h) {
        $this->flushHeaders()->getJson('/api/v1/leads', $h)->assertUnauthorized()->assertJsonPath('error.code', 'wrong_key')->assertJsonMissing(['reference' => $l->reference]);
    }
    $key = api(days: 30);
    $this->getJson('/api/v1', $key)->assertOk()->assertJsonPath('data.name', 'Trade fair app');
    $this->travel(31)->days();
    $this->getJson('/api/v1', $key)->assertUnauthorized();
    // Being signed in to HQ is not a key.
    $this->flushHeaders()->actingAs(staff())->getJson('/api/v1/leads')->assertUnauthorized();
});

test('a key is stored only in a form that cannot be used', function () {
    $key = substr(api()['Authorization'], 7);
    expect(json_encode(DB::table('api_keys')->get()))->not->toContain($key)->and(json_encode(ApiKey::query()->get()))->not->toContain(hash('sha256', $key));
});

test('each right opens only its own addresses', function () {
    $l = newLead();
    sentInvoice($l);
    $need = ['leads' => 'leads.read', "leads/{$l->reference}" => 'leads.read', 'people' => 'clients.read', 'companies' => 'clients.read', 'invoices' => 'invoices.read', 'invoices/INV-00001' => 'invoices.read'];
    foreach (array_keys(ApiKey::RIGHTS) as $right) {
        $h = api([$right]);
        foreach ($need as $path => $n) {
            $this->getJson("/api/v1/{$path}", $h)->assertStatus($n === $right ? 200 : 403);
        }
        $this->postJson('/api/v1/leads', [], $h)->assertStatus($right === 'leads.write' ? 422 : 403);
    }
    $this->getJson("/api/v1/leads/{$l->reference}", api(['leads.read']))->assertJsonPath('data.person', null);
    $this->getJson("/api/v1/leads/{$l->reference}", api(['leads.read', 'clients.read']))->assertJsonPath('data.person.name', 'Nomsa Example');
});

test('the written description and the real addresses are the same, and every answer fits it', function () {
    $doc = json_decode((string) file_get_contents(base_path('docs/api/openapi.json')), true);
    $real = collect(Route::getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1') && ! str_contains($r->uri(), 'openapi'))->flatMap(fn ($r) => array_map(fn ($m) => "{$m} /".trim(substr($r->uri(), 6), '/'), array_diff($r->methods(), ['HEAD'])))->sort()->values()->all();
    $written = collect($doc['paths'])->flatMap(fn ($ops, $p) => array_map(fn ($m) => strtoupper($m)." {$p}", array_keys($ops)))->sort()->values()->all();
    expect($written)->toBe($real);

    sentInvoice(newLead());
    $h = api();
    $fits = function (array $schema, mixed $v, string $at) use (&$fits, $doc): void {
        if (isset($schema['$ref'])) {
            $schema = $doc['components']['schemas'][basename($schema['$ref'])];
        }
        $type = match (true) {
            $v === null => 'null', is_bool($v) => 'boolean', is_int($v) => 'integer', is_float($v) => 'number', is_string($v) => 'string', array_is_list($v) && ($schema['type'] ?? '') === 'array' => 'array', default => 'object'
        };
        expect(in_array($type, (array) $schema['type'], true) || $type === 'integer' && in_array('number', (array) $schema['type'], true))->toBeTrue("{$at} is {$type}");
        if (isset($schema['enum'])) {
            expect($schema['enum'])->toContain($v);
        }
        if ($type === 'object' && isset($schema['required'])) {
            expect(array_keys($v))->toEqualCanonicalizing(array_keys($schema['properties']), $at);
            foreach ($v as $k => $x) {
                $fits($schema['properties'][$k], $x, "{$at}.{$k}");
            }
        }
        foreach ($type === 'array' ? $v : [] as $x) {
            $fits($schema['items'], $x, "{$at}[]");
        }
    };
    foreach ($doc['paths'] as $p => $ops) {
        $url = '/api/v1'.str_replace(['{reference}', '{number}'], [Lead::query()->value('reference'), 'INV-00001'], $p);
        $fits($ops['get']['responses']['200']['content']['application/json']['schema'] ?? throw new RuntimeException($p), $this->getJson($url, $h)->assertOk()->json(), $p);
    }
    $this->flushHeaders()->getJson('/api/v1/openapi.json')->assertOk();
    expect(array_diff(array_keys(Hook::EVENTS), $doc['components']['schemas']['Event']['properties']['type']['enum']))->toBe([]);
});

test('private things are never in an answer', function () {
    $l = newLead('Nomsa', ['lost_reason' => 'secret reason']);
    $i = sentInvoice($l);
    $h = api();
    $all = '';
    foreach (['leads', 'people', 'companies', 'invoices'] as $p) {
        $all .= $this->getJson("/api/v1/{$p}", $h)->getContent();
    }
    expect($all)->not->toContain($i->token)->not->toContain('secret reason')->not->toContain('score_why')->not->toContain('note');
    app(Invoicing::class)->draft($l, 'extra', 'Not sent', [['text' => 'x', 'qty' => 1, 'each' => 1]], 0, 1, 0, null);
    $this->getJson('/api/v1/invoices', $h)->assertJsonCount(1, 'data');
});

test('a system reads every change once, page by page', function () {
    foreach (range(1, 25) as $n) {
        $this->travel($n % 3)->seconds();
        newLead("Person {$n}");
    }
    $h = api();
    $seen = [];
    $url = '/api/v1/leads?limit=10';
    for ($n = 0, $c = null; $n < 5; $n++) {
        $r = $this->getJson($url.($c ? '&cursor='.$c : ''), $h)->assertOk()->json();
        $seen = [...$seen, ...array_column($r['data'], 'reference')];
        if (($c = $r['next_cursor']) === null) {
            break;
        }
    }
    expect($seen)->toHaveCount(25)->and(array_unique($seen))->toHaveCount(25);
    $this->travel(1)->hours();
    $from = now()->toIso8601ZuluString();
    Lead::query()->firstOrFail()->update(['stage' => 'contacted', 'stage_at' => now()]);
    $this->getJson("/api/v1/leads?changed_since={$from}", $h)->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/leads?changed_since=yesterdayish', $h)->assertStatus(422)->assertJsonPath('error.code', 'not_valid');
    $this->getJson('/api/v1/leads?stage=won', $h)->assertJsonCount(0, 'data');
});

test('a lead from outside takes the same road as one from the website', function () {
    $h = api(['leads.write']);
    $d = ['name' => 'Nomsa', 'email' => 'Nomsa@Example.org', 'message' => 'We lose money.', 'source' => 'Trade fair'];
    $r = $this->postJson('/api/v1/leads', $d, $h)->assertCreated();
    $p = Person::query()->sole();
    expect($p->email)->toBe('nomsa@example.org')->and($p->may_market)->toBeFalse()->and(Lead::query()->sole()->source['channel'])->toBe('trade fair');
    $this->postJson('/api/v1/leads', $d, $h)->assertOk()->assertJsonPath('data.reference', $r->json('data.reference'));
    $this->postJson('/api/v1/leads', [...$d, 'may_email_marketing' => true], $h)->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['permission_text']]]);
    $this->postJson('/api/v1/leads', [...$d, 'may_email_marketing' => true, 'permission_text' => 'Yes, send me the newsletter.'], $h)->assertOk();
    expect($p->refresh()->permission_note)->toContain('Agreed through Trade fair app', 'Yes, send me the newsletter.');
    $this->assertDatabaseHas('audit_entries', ['area' => 'Clients', 'action' => 'added']);
});

test('the same request sent twice makes one lead', function () {
    $h = [...api(['leads.write']), 'Idempotency-Key' => 'fair-00001'];
    $d = ['name' => 'Nomsa', 'email' => 'n@example.org', 'message' => 'We lose money.'];
    $a = $this->postJson('/api/v1/leads', $d, $h)->assertCreated()->json('data.reference');
    expect($this->postJson('/api/v1/leads', $d, $h)->assertOk()->json('data.reference'))->toBe($a)->and(Enquiry::query()->count())->toBe(1);
    $this->postJson('/api/v1/leads', [...$d, 'name' => 'Thabo'], $h)->assertStatus(409);
    // Another system may use the same number.
    $this->postJson('/api/v1/leads', $d, [...api(['leads.write']), 'Idempotency-Key' => 'fair-00001'])->assertOk();
    expect(Enquiry::query()->count())->toBe(2);
    // A refused request does not use up its number.
    DB::table('erased_contacts')->insert(['hash' => Eraser::hash('gone@example.org')]);
    $x = [...$h, 'Idempotency-Key' => 'fair-00002'];
    $this->postJson('/api/v1/leads', [...$d, 'email' => 'gone@example.org'], $x)->assertStatus(422);
    $this->postJson('/api/v1/leads', $d, $x)->assertOk();
});

test('too many requests and wrong keys are slowed down', function () {
    $h = api();
    foreach (range(1, 120) as $n) {
        $this->getJson('/api/v1', $h);
    }
    $this->getJson('/api/v1', $h)->assertStatus(429)->assertHeader('Retry-After');
    foreach (range(1, 20) as $n) {
        $this->getJson('/api/v1', ['Authorization' => "Bearer xs_{$n}"])->assertUnauthorized();
    }
    $this->getJson('/api/v1', ['Authorization' => 'Bearer xs_x'])->assertStatus(429);
});

test('problems have one shape and tell nothing about the inside', function () {
    $this->get('/api/v1/nothing')->assertNotFound()->assertJsonPath('error.code', 'not_found');
    $this->getJson('/api/v1/leads/L-NONE', api())->assertNotFound()->assertJsonPath('error.code', 'not_found');
    $this->deleteJson('/api/v1/leads', [], api())->assertStatus(405)->assertJsonPath('error.code', 'wrong_method');
    Route::middleware('api')->get('api/v1/zz/boom', fn () => throw new RuntimeException('database password'));
    expect($this->getJson('/api/v1/zz/boom')->assertStatus(500)->getContent())->not->toContain('password');
    expect($this->getJson('/api/v1', [...api(), 'Origin' => 'https://evil.example'])->headers->has('Access-Control-Allow-Origin'))->toBeFalse();
});

test('a message is signed by the open rules and holds nothing personal', function () {
    Http::fake(['8.8.8.8/*' => Http::response('', 204)]);
    listens(array_keys(Hook::EVENTS));
    $l = newLead('Nomsa Secret');
    $l->update(['stage' => 'contacted', 'stage_at' => now()]);
    $i = sentInvoice($l);
    app(Ledger::class)->record($i, 'bank', 115000, now(), null);
    expect(Delivery::query()->orderBy('id')->pluck('event')->all())->toBe(['lead.created', 'lead.moved', 'invoice.sent', 'payment.received'])->and(Delivery::query()->where('status', 'sent')->count())->toBe(4);
    Http::assertSent(function ($r): bool {
        $want = base64_encode(hash_hmac('sha256', $r->header('webhook-id')[0].'.'.$r->header('webhook-timestamp')[0].'.'.$r->body(), str_repeat('k', 32), true));

        return $r->header('webhook-signature')[0] === "v1,{$want}" && ! preg_match('/Nomsa|Secret|@|115000/', $r->body());
    });
});

test('our signature matches the example in the open rules', function () {
    // The published example of the Standard Webhooks libraries.
    expect(Deliver::sign('whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw', 'msg_p5jXN8AQM9LWM0D4loKWxJek', '1614265330', '{"test": 2432232314}'))->toBe('v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=');
});

test('a system that is down gets its messages later, and HQ hears when it never answers', function () {
    Http::fake(['8.8.8.8/*' => Http::sequence()->push('', 500)->push('', 500)->push('', 200)->whenEmpty(Http::response('', 503))]);
    $h = listens(['lead.created']);
    newLead();
    $d = Delivery::query()->sole();
    expect($d->status)->toBe('waiting')->and($d->tries)->toBe(1);
    $this->artisan('api:retry');
    expect($d->refresh()->tries)->toBe(1);
    foreach ([2, 6] as $m) {
        $this->travel($m)->minutes();
        $this->artisan('api:retry');
    }
    expect($d->refresh()->status)->toBe('sent')->and($d->tries)->toBe(3);

    newLead('Second');
    foreach (Deliver::WAITS as $m) {
        $this->travel($m + 1)->minutes();
        $this->artisan('api:retry');
    }
    $x = Delivery::query()->latest('id')->firstOrFail();
    expect($x->status)->toBe('failed')->and($x->tries)->toBe(7)->and($h->refresh()->paused_at)->not->toBeNull()->and(collect(app(Health::class)->all())->firstWhere('id', 'outside')['state'])->toBe('bad');
    newLead('Third');
    expect(Delivery::query()->count())->toBe(2);
});

test('messages never go to a private network', function () {
    foreach (['127.0.0.1', '10.0.0.5', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '::1', 'localhost'] as $host) {
        expect(PublicAddress::of($host))->toBeNull($host);
    }
    expect(PublicAddress::of('8.8.8.8'))->toBe('8.8.8.8');
    $this->actingAs(staff());
    foreach (['http://8.8.8.8/x', 'https://127.0.0.1/x', 'https://169.254.169.254/latest', 'https://user:pass@8.8.8.8/x'] as $url) {
        $this->post('/hq/outside/hooks', ['name' => 'X', 'url' => $url, 'events' => ['lead.created'], 'password' => 'password'])->assertSessionHasErrors('url');
    }
    // An address can change after it was saved.
    Http::fake();
    $h = listens([]);
    $h->update(['url' => 'https://10.0.0.5/in']);
    Tell::one($h, 'test', []);
    Http::assertNothingSent();
    expect(Delivery::query()->sole()->answer)->toBe('The address is not public');
});

test('deleting a person tells the systems that may hold a copy', function () {
    Http::fake(['8.8.8.8/*' => Http::response()]);
    listens(['person.deleted']);
    $l = newLead();
    app(Eraser::class)->erase(Found::person($l->person_id, null), 'x');
    expect(Delivery::query()->sole()->body)->toContain("\"person_id\":\"{$l->person_id}\"")->not->toContain('Nomsa');
});

test('only an administrator makes keys, with a password, and sees a key once', function () {
    foreach (['finance', 'sales', 'marketing', 'consultant'] as $role) {
        $this->actingAs(staff($role))->get('/hq/outside')->assertForbidden();
    }
    $this->actingAs(staff());
    $d = ['name' => 'Books', 'rights' => ['invoices.read'], 'days' => '90', 'password' => 'password'];
    $this->post('/hq/outside/keys', [...$d, 'password' => 'wrong'])->assertSessionHasErrors('password');
    $this->post('/hq/outside/keys', [...$d, 'rights' => ['everything']])->assertSessionHasErrors('rights.0');
    $this->from('/hq/outside')->post('/hq/outside/keys', $d)->assertSessionHasNoErrors();
    $key = '';
    $this->get('/hq/outside')->assertInertia(function (Assert $p) use (&$key) {
        $key = $p->toArray()['props']['made']['secret'];
        $p->where('keys.0.name', 'Books')->missing('keys.0.hash');
    });
    $this->get('/hq/outside')->assertInertia(fn (Assert $p) => $p->where('made', null));
    $this->getJson('/api/v1/invoices', ['Authorization' => "Bearer {$key}"])->assertOk();
    $this->delete('/hq/outside/keys/'.ApiKey::query()->value('id'));
    $this->getJson('/api/v1/invoices', ['Authorization' => "Bearer {$key}"])->assertUnauthorized();
    expect((string) json_encode(DB::table('audit_entries')->get()))->toContain('Made a key for Books')->not->toContain($key);
    $this->get('/hq/outside/guide')->assertOk();
});

test('finance sees clients but cannot change them', function () {
    $l = newLead();
    $this->actingAs(staff('finance'));
    foreach (['/hq/leads', "/hq/leads/{$l->id}", '/hq/clients', "/hq/clients/people/{$l->person_id}", "/hq/clients/companies/{$l->company_id}"] as $url) {
        $this->get($url)->assertOk();
    }
    $this->put("/hq/leads/{$l->id}", [])->assertForbidden();
    $this->put("/hq/leads/{$l->id}/stage", ['stage' => 'won'])->assertForbidden();
    $this->post("/hq/leads/{$l->id}/log", ['kind' => 'note', 'body' => 'x'])->assertForbidden();
    $this->post("/hq/leads/{$l->id}/tasks", [])->assertForbidden();
    $this->put("/hq/clients/people/{$l->person_id}", [])->assertForbidden();
    $this->put("/hq/clients/companies/{$l->company_id}", [])->assertForbidden();
    $this->get('/hq/transfer')->assertForbidden();
    $this->get('/hq/duplicates')->assertForbidden();
});
