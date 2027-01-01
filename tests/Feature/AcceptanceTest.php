<?php

/** Acceptance scenarios from the requirements that no other test covers. docs/acceptance.md lists all twenty. */

use App\Models\User;
use App\Modules\Booking\Models\Host;
use App\Modules\Catalogue\Models\Sector;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Models\CheckResult;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Engagements\Models\Engagement;
use App\Modules\Integrations\Connection;
use App\Modules\Sharing\Models\Card;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->artisan('site:install');
});

/** Everything Xsulting still has to approve, approved with invented values. */
function approveAll(): void
{
    $a = staff();
    foreach (Service::query()->get() as $s) {
        $s->update(['lead_name' => 'A Lead', 'duration' => '2 weeks', 'price_cents' => 1_234_500, 'price_approved_at' => now(), 'scoring_approved_at' => now(), 'live_at' => now()]);
    }
    foreach (Check::query()->get() as $c) {
        $c->versions()->create(['number' => 1, 'definition' => $c->definition, 'approved_by' => $a->id, 'approver_name' => 'A', 'approver_role' => 'x', 'created_at' => now()]);
    }
    Card::query()->update(['status' => 'live']);
}

test('A2: an enquiry is safe when the mail service fails', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('mail is down'));
    $this->post('/enquiry', ['name' => 'Nomsa', 'email' => 'nomsa@example.org', 'message' => 'We lose money.'])->assertSessionHasNoErrors();
    expect(Lead::query()->count())->toBe(1);
});

test('A10: an affiliate who opens a client’s work is refused, and it is written down', function () {
    $p = Person::create(['name' => 'Client', 'email' => 'c@example.org']);
    $e = Engagement::create(['reference' => 'X-1', 'lead_id' => Lead::create(['reference' => 'L-1', 'person_id' => $p->id, 'stage_at' => now()])->id, 'title' => 'Secret review', 'stage_at' => now()]);
    $u = User::factory()->role('affiliate')->create();
    foreach (["/portal/{$e->id}", "/portal/{$e->id}/papers/1"] as $url) {
        expect($this->actingAs($u)->get($url)->getStatusCode())->toBeIn([403, 404]);
    }
    $this->assertDatabaseHas('audit_entries', ['area' => 'Access', 'action' => 'refused', 'actor_id' => $u->id]);
});

test('A15: every service has a page, check, sample report, price, next step and share card', function () {
    approveAll();
    expect(Service::query()->count())->toBe(11);
    foreach (Service::query()->get() as $s) {
        $slug = Check::query()->where('service_id', $s->id)->value('slug');
        $this->get("/services/{$s->slug}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('service.price', 'From R12,345')->where('service.checkHref', "/checks/{$slug}")->where('service.content.steps', fn ($x) => count($x) > 2));
        $this->get("/checks/{$slug}")->assertOk();
        $this->travel(7)->seconds();
        expect(substr((string) $this->get("/checks/{$slug}/sample.pdf")->assertOk()->getContent(), 0, 4))->toBe('%PDF')->and(Card::query()->where('service_id', $s->id)->where('status', 'live')->exists())->toBeTrue("{$s->name} has no share card");
    }
    expect(CheckResult::query()->count())->toBe(0);
});

test('A16: everything opens when Claude is off', function () {
    approveAll();
    Connection::query()->where('provider', 'claude')->delete();
    foreach (['/services', '/checks', '/contact', '/insights'] as $url) {
        $this->get($url)->assertOk();
    }
    $this->actingAs(staff());
    foreach (['/hq', '/hq/leads', '/hq/clients', '/hq/invoices', '/hq/proposals', '/hq/ask', '/hq/campaigns', '/hq/workflows', '/hq/engagements'] as $url) {
        $this->get($url)->assertOk();
    }
    Http::assertNothingSent();
});

test('A17: no earning message on service, price, check or booking pages', function () {
    approveAll();
    $s = Service::query()->where('code', 'S01')->firstOrFail();
    foreach (["/services/{$s->slug}", '/services', '/book', '/checks'] as $url) {
        expect(strtolower((string) $this->get($url)->getContent()))->not->toContain('commission')->not->toContain('share and earn')->not->toContain('affiliate');
    }
});

test('A18: a property developer is two taps from a check or a call', function () {
    approveAll();
    $s = Sector::query()->where('slug', 'like', '%construction%')->firstOrFail();
    Host::create(['user_id' => staff()->id, 'active' => true, 'hours' => ['1' => [['09:00', '17:00']]]]);
    $this->get("/sectors/{$s->slug}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('canBook', true)->where('services', fn ($x) => collect($x)->contains(fn ($i) => ! empty($i['checkHref']) || ! empty($i['href']))));
});
