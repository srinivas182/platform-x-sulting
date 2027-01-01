<?php

use App\Models\User;
use App\Modules\Audit\AuditEntry;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Models\CheckResult;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Engagements\PortalMail;
use App\Modules\Identity\InvitationMail;
use App\Modules\Settings\Settings;
use App\Modules\Sharing\CardImage;
use App\Modules\Sharing\Models\Card;
use App\Modules\Sharing\Models\Link;
use App\Modules\Sharing\Models\Referral;
use App\Modules\Sharing\Models\Terms;
use App\Modules\Sharing\Programme;
use App\Modules\Sharing\Referrals;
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

/** Puts the first service, its check and its first card live. */
function liveCard(): Card
{
    $check = Check::query()->whereRelation('service', 'code', 'S01')->firstOrFail();
    $check->versions()->create(['number' => 1, 'definition' => $check->definition, 'approved_by' => staff()->id, 'approver_name' => 'A', 'approver_role' => 'Specialist', 'created_at' => now()]);
    $check->service->update(['live_at' => now(), 'scoring_approved_at' => now()]);
    $c = Card::query()->where('service_id', $check->service_id)->firstOrFail();
    $c->update(['status' => 'live']);

    return $c;
}

function sharer(array $more = []): Person
{
    return Person::create(['name' => 'Nomsa Khumalo', 'email' => 'nomsa@khumalo.example', ...$more]);
}

function codeOf(Person $p): string
{
    return Link::query()->where('person_id', $p->id)->value('code');
}

/** Opens a shared link like a person with a browser, and then writes to us. */
function friend(string $url, array $more = []): ?Lead
{
    test()->withHeader('User-Agent', 'Mozilla/5.0 (iPhone) Safari')->get($url)->assertOk();
    $mail = $more['email'] ?? 'thabo@nkosi.example';
    test()->post('/enquiry', ['name' => 'Thabo Nkosi', 'email' => $mail, 'company' => 'Nkosi Foods', 'message' => 'Please help us.', 'service' => 'S01', ...$more])->assertSessionHasNoErrors();

    return Lead::query()->whereHas('person', fn ($q) => $q->where('email', $mail))->latest('id')->first();
}

function openProgramme(): Terms
{
    $by = staff();
    $s = app(Settings::class);
    foreach ($s->samples() as $d) {
        $s->change($d->key, $d->key === 'referral.days' ? 90 : 1, now()->subYear(), null, $by);
    }

    return Terms::create(['version' => (int) Terms::query()->max('version') + 1, 'body' => str_repeat('Plain terms. ', 30), 'checked_by' => 'A Lawyer', 'published_by' => 'x', 'published_at' => now()]);
}

test('every lead and customer gets a link by default', function () {
    $p = sharer();
    expect(codeOf($p))->toMatch('/^[a-z2-9]{8}$/');
    $this->post('/enquiry', ['name' => 'New Person', 'email' => 'new@example.com', 'message' => 'Hello there']);
    expect(Link::query()->whereRelation('person', 'email', 'new@example.com')->exists())->toBeTrue();
});

test('a shared card opens the free check, with the card as its preview', function () {
    $c = liveCard();
    $code = codeOf(sharer());
    $r = $this->get("/s/{$code}/{$c->id}?v=wa")->assertOk()->assertInertia(fn (Assert $p) => $p->component('site/check')->where('from.name', 'Nomsa')->where('from.pays', false)->where('meta.index', false));
    $r->assertSee("/cards/{$c->id}.png", false)->assertDontSee('Khumalo');
    expect(DB::table('share_opens')->value('channel'))->toBe('wa');
    $this->get("/s/{$code}/{$c->id}?v=wa");
    expect((int) DB::table('share_opens')->sum('opens'))->toBe(1);
    $this->get('/s/nosuch/1')->assertRedirect('/');
});

test('robots and staff are not counted', function () {
    $c = liveCard();
    $url = '/s/'.codeOf(sharer())."/{$c->id}";
    foreach (['WhatsApp/2.23', 'facebookexternalhit/1.1', 'LinkedInBot/1.0', 'Twitterbot/1.0'] as $ua) {
        $this->withHeader('User-Agent', $ua)->get($url)->assertOk();
    }
    $this->actingAs(staff())->withHeader('User-Agent', 'Mozilla/5.0')->get($url)->assertOk();
    expect(DB::table('share_opens')->count())->toBe(0);
});

test('a lead shows the card and the person who shared it', function () {
    $c = liveCard();
    $p = sharer();
    $lead = friend('/s/'.codeOf($p)."/{$c->id}?v=li");
    $r = Referral::query()->sole();
    expect($r->lead_id)->toBe($lead?->id)->and($r->card_id)->toBe($c->id)->and($r->channel)->toBe('li')->and($r->review)->toBe('clear')->and($r->state())->toBe('contact');
    $this->actingAs(staff())->get("/hq/leads/{$lead?->id}")->assertInertia(fn (Assert $a) => $a->where('lead.referral.by', 'Nomsa Khumalo')->where('lead.referral.card', $c->name)->missing('lead.source.ref'));
});

test('a finished check and the later message are one referral', function () {
    $c = liveCard();
    $code = codeOf(sharer());
    $this->get("/s/{$code}/{$c->id}");
    $source = session('source');
    $r = CheckResult::create(['token' => str_repeat('a', 40), 'check_version_id' => Check::query()->where('service_id', $c->service_id)->firstOrFail()->versions()->value('id'), 'answers' => [], 'result' => ['score' => 40], 'source' => $source, 'created_at' => now()]);
    expect(Referral::query()->sole()->state())->toBe('check')->and(Referral::query()->sole()->check_result_id)->toBe($r->id);
    $this->post("/results/{$r->token}", ['name' => 'Thabo', 'email' => 'thabo@nkosi.example'])->assertSessionHasNoErrors();
    expect(Referral::query()->sole()->lead_id)->not->toBeNull();
});

test('the first person to share is the one who counts', function () {
    $a = codeOf(sharer());
    $b = codeOf(sharer(['name' => 'Second', 'email' => 'second@example.com']));
    $this->get("/s/{$a}");
    $lead = friend("/s/{$b}");
    expect(Referral::query()->sole()->link->code)->toBe($a);
    // Later, someone else refers the same company.
    $this->travel(2)->hours();
    $this->flushSession();
    friend("/s/{$b}", ['email' => 'other@nkosi.example', 'name' => 'Other']);
    expect(Referral::query()->latest('id')->first()?->flags)->toContain('first', 'known')->and($lead?->company?->name)->toBe('Nkosi Foods');
});

test('people cannot quietly refer themselves or their own company', function () {
    $co = Company::create(['name' => 'Khumalo Civils', 'domain' => 'khumalo.example']);
    $p = sharer(['company_id' => $co->id, 'phone' => '082 123 4567']);
    friend('/s/'.codeOf($p), ['email' => 'someone@else.example', 'company' => '', 'phone' => '+27 82 123 4567']);
    expect(Referral::query()->sole()->flags)->toContain('self')->and(Referral::query()->sole()->review)->toBe('review');
    $this->flushSession();
    friend('/s/'.codeOf($p), ['email' => 'colleague@khumalo.example', 'company' => 'Khumalo Civils']);
    expect(Referral::query()->latest('id')->first()?->flags)->toContain('company');
});

test('nothing can earn before every rate is approved and the person agrees to published terms', function () {
    $p = sharer();
    $u = User::factory()->role('affiliate')->create(['email' => $p->email]);
    $link = Link::forPerson($p);
    expect(app(Programme::class)->open())->toBeFalse();
    $this->actingAs($u)->get('/portal/share')->assertInertia(fn (Assert $a) => $a->where('open', false)->where('rates', [])->where('terms', null)->where('link.disclosure', null));
    $t = openProgramme();
    $this->get('/portal/share')->assertInertia(fn (Assert $a) => $a->where('open', true)->where('earns', false)->has('rates', 6));
    $this->post('/portal/share/terms', ['terms' => $t->id])->assertSessionHasErrors('agree');
    $this->post('/portal/share/terms', ['terms' => $t->id, 'agree' => true])->assertSessionHasNoErrors();
    expect(app(Programme::class)->earns($link->refresh()))->toBeTrue();
    $this->get('/portal/share')->assertInertia(fn (Assert $a) => $a->where('link.disclosure', fn ($x) => str_contains($x, 'may earn')));
    auth()->logout();
    $this->get("/s/{$link->code}")->assertInertia(fn (Assert $a) => $a->where('from.pays', true));
    // New terms must be agreed to again.
    openProgramme();
    expect(app(Programme::class)->earns($link->refresh()))->toBeFalse();
    expect(fn () => DB::transaction(fn () => DB::statement("update share_terms set body = 'x'")))->toThrow(QueryException::class);
});

test('only paid work of the right kind may earn, after two honest answers', function () {
    $t = openProgramme();
    $p = sharer();
    $u = User::factory()->role('affiliate')->create(['email' => $p->email]);
    Link::forPerson($p)->update(['terms_id' => $t->id, 'accepted_at' => now()]);
    $lead = friend('/s/'.codeOf($p));
    $r = Referral::query()->sole();
    $rules = app(Referrals::class);
    $may = fn (): bool => $rules->mayEarn($r->refresh()->load(['lead.company', 'lead.service', 'link']), app(Programme::class));
    expect($may())->toBeFalse();
    $this->actingAs($u)->post("/portal/share/referrals/{$r->id}", ['works_there' => false, 'public_sector' => false, 'true' => true])->assertStatus(409);
    $lead?->update(['stage' => 'won']);
    expect($may())->toBeFalse();
    $this->post("/portal/share/referrals/{$r->id}", ['works_there' => false, 'public_sector' => false, 'true' => true])->assertSessionHasNoErrors();
    expect($may())->toBeTrue();
    Service::query()->where('code', 'S01')->update(['earns_commission' => false]);
    expect($may())->toBeFalse()->and($rules->never($r->refresh()))->toBe(['service']);
    Service::query()->where('code', 'S01')->update(['earns_commission' => true]);
    $lead?->company?->update(['is_public_sector' => true]);
    expect($may())->toBeFalse();
});

test('a yes to either question sends the referral to HQ', function () {
    $p = sharer();
    $u = User::factory()->role('affiliate')->create(['email' => $p->email]);
    friend('/s/'.codeOf($p))?->update(['stage' => 'won']);
    $r = Referral::query()->sole();
    $this->actingAs($u)->post("/portal/share/referrals/{$r->id}", ['works_there' => true, 'public_sector' => false, 'true' => true]);
    expect($r->refresh()->review)->toBe('review');
    $this->actingAs(staff('sales'))->get('/hq/referrals')->assertOk();
    $this->put("/hq/referrals/{$r->id}", ['yes' => true, 'note' => 'x'])->assertForbidden();
    $this->actingAs(staff('finance'))->put("/hq/referrals/{$r->id}", ['yes' => false])->assertSessionHasErrors('note');
    $this->put("/hq/referrals/{$r->id}", ['yes' => false, 'note' => 'You work there.'])->assertSessionHasNoErrors();
    expect($r->refresh()->review)->toBe('refused')->and(AuditEntry::query()->where('action', 'refused')->exists())->toBeTrue();
});

test('a sharer never sees who a referral is, or another person’s referrals', function () {
    $p = sharer();
    $u = User::factory()->role('affiliate')->create(['email' => $p->email]);
    friend('/s/'.codeOf($p));
    $r = Referral::query()->sole();
    $this->actingAs($u)->get('/portal/share?tab=referrals')->assertInertia(fn (Assert $a) => $a->has('referrals', 1)->where('referrals.0.reference', $r->reference)->where('referrals.0.state', 'contact'))->assertDontSee('Thabo')->assertDontSee('Nkosi');
    $other = User::factory()->role('affiliate')->create();
    $this->actingAs($other)->post("/portal/share/referrals/{$r->id}", ['works_there' => false, 'public_sector' => false, 'true' => true])->assertNotFound();
    $this->get('/hq')->assertForbidden();
    $this->actingAs(User::factory()->role('partner')->create())->get('/portal/share')->assertForbidden();
});

test('a visitor is remembered for longer only when they ask', function () {
    openProgramme();
    $code = codeOf(sharer());
    $this->get("/s/{$code}")->assertCookieMissing('ref');
    $this->post('/s/keep')->assertCookie('ref');
    $kept = json_encode(['ref' => $code, 'card' => null, 'via' => 'wa', 'ref_at' => now()->subDays(20)->toIso8601String()]);
    $this->flushSession();
    $this->withCookie('ref', $kept)->get('/checks');
    expect(session('source.ref'))->toBe($code);
});

test('a referral that comes too late cannot earn', function () {
    openProgramme();
    $code = codeOf(sharer());
    $this->withCookie('ref', json_encode(['ref' => $code, 'card' => null, 'via' => 'wa', 'ref_at' => now()->subDays(95)->toIso8601String()]));
    friend('/contact');
    expect(app(Referrals::class)->never(Referral::query()->sole()))->toBe(['late']);
});

test('cards need approval, and a changed card needs it again', function () {
    $c = Card::query()->firstOrFail();
    $body = ['name' => 'New', 'headline' => 'A new question?', 'line' => 'x', 'look' => 'gold', 'texts' => ['social' => 'a', 'whatsapp' => 'b {link}', 'subject' => 'c', 'email' => 'd {link}']];
    $this->actingAs(staff('marketing'))->put("/hq/share/{$c->id}", $body)->assertSessionHasNoErrors();
    $this->post("/hq/share/{$c->id}/step", ['step' => 'approve'])->assertForbidden();
    $this->post("/hq/share/{$c->id}/step", ['step' => 'ask'])->assertSessionHasNoErrors();
    $this->actingAs(staff())->post("/hq/share/{$c->id}/step", ['step' => 'return'])->assertSessionHasErrors('note');
    $this->post("/hq/share/{$c->id}/step", ['step' => 'approve'])->assertSessionHasNoErrors();
    expect($c->refresh()->shown())->toBe('service');
    $c->service?->update(['live_at' => now()]);
    expect($c->refresh()->shown())->toBe('live');
    $this->put("/hq/share/{$c->id}", [...$body, 'live_until' => '2027-02-10'])->assertSessionHasNoErrors();
    expect($c->refresh()->status)->toBe('draft')->and($c->approved_by)->toBeNull();
    $c->update(['status' => 'live']);
    $this->travel(12)->days();
    expect($c->refresh()->shown())->toBe('expired')->and(Card::query()->live()->whereKey($c->id)->exists())->toBeFalse();
    $this->actingAs(staff('sales'))->put("/hq/share/{$c->id}", $body)->assertForbidden();
});

test('a card that is not live has no public picture', function () {
    $c = Card::query()->firstOrFail();
    $code = codeOf(sharer());
    $this->get("/cards/{$c->id}.png")->assertNotFound();
    $this->get("/s/{$code}/{$c->id}/post.png")->assertNotFound();
    $c = liveCard();
    $this->get("/cards/{$c->id}.png")->assertOk()->assertHeader('Content-Type', 'image/png');
    foreach (CardImage::SIZES as $size => [$w, $h]) {
        $i = getimagesizefromstring($this->get("/s/{$code}/{$c->id}/{$size}.png")->assertOk()->getContent());
        expect([$i[0] ?? 0, $i[1] ?? 0])->toBe([$w, $h]);
    }
});

test('asking for a page never shows who we know', function () {
    staff();
    sharer();
    foreach (['nomsa@khumalo.example', 'nobody@example.com'] as $email) {
        $this->post('/refer/join', ['email' => $email])->assertSessionHas('success', 'Thank you. If we know this address, your link is on its way.');
    }
    Mail::assertQueued(InvitationMail::class, 1);
    Mail::assertQueued(InvitationMail::class, fn ($m) => $m->hasTo('nomsa@khumalo.example') && str_contains($m->render(), 'sharing page'));
});

test('staff invite someone only with permission or when they asked', function () {
    $p = sharer();
    $this->actingAs(staff('sales'))->post("/hq/clients/people/{$p->id}/share")->assertSessionHasErrors('invite');
    $this->post("/hq/clients/people/{$p->id}/share", ['asked' => true])->assertSessionHasNoErrors();
    Mail::assertQueued(InvitationMail::class, 1);
    $u = User::factory()->role('client')->create(['email' => $p->email]);
    $this->post("/hq/clients/people/{$p->id}/share", ['asked' => true]);
    Mail::assertQueued(PortalMail::class, 1);
    expect($u->refresh()->roles)->toBe(['client', 'affiliate']);
});

test('a paused link still works for visitors but counts nothing', function () {
    $p = sharer();
    $link = Link::forPerson($p);
    $this->actingAs(staff('finance'))->put("/hq/share-links/{$link->id}", ['pause' => true])->assertSessionHasErrors('reason');
    $this->put("/hq/share-links/{$link->id}", ['pause' => true, 'reason' => 'Bulk messages']);
    auth()->logout();
    friend("/s/{$link->code}");
    expect(Referral::query()->count())->toBe(0)->and(DB::table('share_opens')->count())->toBe(0);
});

test('terms need a lawyer’s name before they are published', function () {
    $this->actingAs(staff())->post('/hq/share-terms', ['body' => str_repeat('Words. ', 50), 'sure' => true])->assertSessionHasErrors('checked_by');
    $this->post('/hq/share-terms', ['body' => str_repeat('Words. ', 50), 'checked_by' => 'A Lawyer', 'sure' => true])->assertSessionHasNoErrors();
    expect(Terms::now()?->version)->toBe(1)->and(app(Programme::class)->open())->toBeFalse();
    $this->actingAs(staff('marketing'))->get('/hq/share-terms')->assertForbidden();
});
