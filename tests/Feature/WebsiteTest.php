<?php

use App\Modules\Audit\AuditEntry;
use App\Modules\Catalogue\Models\Partner;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Enquiries\EnquiryMail;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Settings\Settings;
use App\Modules\Website\Models\Article;
use App\Modules\Website\Models\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->artisan('site:install')->assertOk());

function page(string $slug): Page
{
    return Page::query()->where('slug', $slug)->firstOrFail();
}
function publish(string $slug, array $data = []): TestResponse
{
    return test()->actingAs(staff())->post('/hq/website/'.page($slug)->id.'/publish', ['revision' => page($slug)->revision, ...$data]);
}
function readyService(): Service
{
    $s = Service::query()->where('delivery', 'us')->firstOrFail();
    $s->update(['lead_name' => 'A Lead', 'duration' => '2 weeks', 'price_cents' => 3_500_000, 'price_approved_at' => now(), 'scoring_approved_at' => now()]);

    return $s;
}

test('visitors never see a draft page, service or article', function () {
    $s = Service::query()->firstOrFail();
    Article::create(['slug' => 'draft', 'kind' => 'article', 'title' => 'Draft', 'summary' => 'x', 'body' => 'x']);
    $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p->component('site/soon'));
    $this->get('/about')->assertNotFound();
    $this->get("/services/{$s->slug}")->assertNotFound();
    $this->get('/insights/draft')->assertNotFound();
    $this->get('/services')->assertInertia(fn (Assert $p) => $p->has('problems', 0));
    $this->get('/insights')->assertInertia(fn (Assert $p) => $p->has('articles', 0));
});

test('staff can read drafts, marked as not for search engines', function () {
    $s = Service::query()->firstOrFail();
    $this->actingAs(staff('marketing'))->get("/services/{$s->slug}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('service.live', false)->where('meta.index', false));
});

test('publishing shows the page, with its words for search and sharing', function () {
    publish('home')->assertSessionHasNoErrors();
    auth()->logout();
    $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p->component('site/page')->where('blocks.0.title', 'Where is your profit leaking?'))->assertSee('og:image', false)->assertSee('<meta name="description"', false);
    expect(AuditEntry::query()->where('summary', 'Published Home')->exists())->toBeTrue();
});

test('a scheduled page waits for its time and then shows without anyone doing anything', function () {
    publish('about', ['at' => now('Africa/Johannesburg')->addDay()->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
    auth()->logout();
    $this->get('/about')->assertNotFound();
    $this->travel(25)->hours();
    $this->get('/about')->assertOk();
});

test('a time in the past is refused', function () {
    publish('about', ['at' => '2020-01-01T10:00'])->assertSessionHasErrors('at');
});

test('editing after publishing leaves the live page alone', function () {
    publish('about');
    $p = page('about');
    $blocks = $p->blocks;
    $blocks[0]['title'] = 'A new draft heading';
    $this->actingAs(staff('marketing'))->putJson("/hq/website/{$p->id}", ['title' => $p->title, 'description' => $p->description, 'blocks' => $blocks, 'revision' => $p->revision])->assertOk()->assertJson(['revision' => $p->revision + 1]);
    $this->get('/about')->assertInertia(fn (Assert $a) => $a->where('blocks.0.title', 'Your problem becomes our problem'));
    $this->get('/hq/website')->assertInertia(fn (Assert $a) => $a->where('pages.2.changed', true));
});

test('two people cannot overwrite each other', function () {
    $p = page('about');
    $send = fn (string $title) => $this->actingAs(staff('marketing'))->putJson("/hq/website/{$p->id}", ['title' => $title, 'description' => 'x', 'blocks' => $p->blocks, 'revision' => $p->revision]);
    $send('First')->assertOk();
    $send('Second')->assertStatus(409);
    expect(page('about')->title)->toBe('First');
});

test('someone publishing an older copy is stopped', function () {
    publish('about', ['revision' => 99])->assertSessionHasErrors('page');
});

test('marketing can ask for a review but cannot publish', function () {
    $p = page('about');
    $this->actingAs(staff('marketing'))->post("/hq/website/{$p->id}/publish", ['revision' => $p->revision])->assertForbidden();
    $this->post("/hq/website/{$p->id}/review")->assertSessionHasNoErrors();
    $this->actingAs(staff())->get('/hq')->assertInertia(fn (Assert $a) => $a->where('steps.0.id', 'pages')->where('steps.0.detail', 'About us is waiting for your review.'));
});

test('unsafe links and unknown parts are refused', function (array $block) {
    $p = page('about');
    $this->actingAs(staff())->putJson("/hq/website/{$p->id}", ['title' => 'x', 'description' => 'x', 'blocks' => [$block], 'revision' => $p->revision])->assertUnprocessable();
})->with([
    'script link' => [['id' => 'a', 'type' => 'action', 'title' => 'x', 'button' => 'Go', 'link' => 'javascript:alert(1)']],
    'other host' => [['id' => 'a', 'type' => 'action', 'title' => 'x', 'button' => 'Go', 'link' => '//evil.example']],
    'unknown type' => [['id' => 'a', 'type' => 'html', 'title' => 'x']],
]);

test('an empty heading stops publishing and says where', function () {
    $p = page('about');
    $blocks = $p->blocks;
    $blocks[0]['title'] = '';
    $p->update(['blocks' => $blocks]);
    publish('about')->assertSessionHasErrors('blocks.0.title');
});

test('an earlier version comes back as a draft', function () {
    publish('about');
    $version = page('about')->versions()->firstOrFail();
    page('about')->update(['title' => 'Changed', 'revision' => 5]);
    $this->actingAs(staff('marketing'))->post('/hq/website/'.page('about')->id."/restore/{$version->id}")->assertRedirect();
    expect(page('about')->title)->toBe('About us');
    $this->post('/hq/website/'.page('home')->id."/restore/{$version->id}")->assertNotFound();
});

test('a new page cannot take an address the platform uses, and core pages stay', function () {
    $this->actingAs(staff());
    foreach (['Services', 'Login', 'HQ', 'About'] as $name) {
        $this->post('/hq/website', ['name' => $name])->assertSessionHasErrors('name');
    }
    $this->post('/hq/website', ['name' => 'Year end offer'])->assertSessionHasNoErrors();
    $this->delete('/hq/website/'.page('home')->id)->assertSessionHasErrors('page');
    $this->delete('/hq/website/'.page('year-end-offer')->id)->assertSessionHasNoErrors();
});

test('a service goes live only when every check passes, and comes down if one fails', function () {
    $this->actingAs(staff());
    $s = Service::query()->where('delivery', 'us')->firstOrFail();
    $this->post("/hq/services/{$s->id}/live")->assertSessionHasErrors('live');
    $s = readyService();
    $this->post("/hq/services/{$s->id}/live")->assertSessionHasNoErrors();
    auth()->logout();
    $this->get("/services/{$s->slug}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('service.price', 'From R35,000'));
    $this->actingAs(staff())->put("/hq/services/{$s->id}", ['lead' => '', 'duration' => '2 weeks', 'price' => 35000]);
    expect($s->fresh()->live_at)->toBeNull();
});

test('a changed price must be approved again and is never shown before', function () {
    $s = readyService();
    $this->actingAs(staff())->put("/hq/services/{$s->id}", ['lead' => 'A Lead', 'duration' => '2 weeks', 'price' => 50000])->assertSessionHasNoErrors();
    expect($s->fresh()->priceText())->toBeNull();
});

test('a partner is named only with a signed agreement and permission', function () {
    $this->actingAs(staff());
    $base = ['name' => 'Legal Co', 'field' => 'Law', 'summary' => 'Construction law.'];
    $this->post('/hq/partners', [...$base, 'may_name' => true])->assertSessionHasErrors('may_name');
    $this->post('/hq/partners', $base)->assertSessionHasNoErrors();
    publish('partners');
    $this->get('/partners')->assertInertia(fn (Assert $p) => $p->has('data.partners', 0));
    $this->put('/hq/partners/'.Partner::query()->value('id'), [...$base, 'may_name' => true, 'signed' => now()->subDay()->format('Y-m-d')])->assertSessionHasNoErrors();
    $this->get('/partners')->assertInertia(fn (Assert $p) => $p->has('data.partners', 1));
});

test('an article needs an author and sources, and a client story needs approval', function () {
    $a = Article::create(['slug' => 'a', 'kind' => 'article', 'title' => 'A', 'summary' => 'Short', 'body' => str_repeat('word ', 200)]);
    $this->actingAs(staff())->post("/hq/library/{$a->id}/publish")->assertSessionHasErrors('publish');
    $a->update(['author_name' => 'A Writer', 'sources' => [['title' => 'Stats SA', 'url' => 'https://www.statssa.gov.za']]]);
    $this->post("/hq/library/{$a->id}/publish")->assertSessionHasNoErrors();
    $a->update(['kind' => 'case_study', 'published_at' => null]);
    $this->post("/hq/library/{$a->id}/publish")->assertSessionHasErrors('publish');
});

test('article text cannot carry scripts', function () {
    Article::create(['slug' => 'x', 'kind' => 'guide', 'title' => 'X', 'summary' => 'x', 'body' => "<script>alert(1)</script>\n\n[go](javascript:alert(1))\n\n## Fine", 'published_at' => now()]);
    $this->get('/insights/x')->assertInertia(fn (Assert $p) => $p->where('article.html', fn (string $h): bool => ! str_contains($h, '<script') && ! str_contains($h, 'javascript:') && str_contains($h, '<h2>Fine</h2>')));
});

test('an enquiry is saved with its source and consent, and the email carries no personal details', function () {
    Mail::fake();
    $this->withHeader('referer', 'https://www.linkedin.com/feed')->get('/contact?utm_campaign=june');
    $this->post('/enquiry', ['name' => 'Nomsa', 'email' => 'Nomsa@Example.com', 'message' => 'Our margins are falling.', 'page' => '/contact'])->assertSessionHasNoErrors();
    $e = Enquiry::query()->firstOrFail();
    expect($e->email)->toBe('nomsa@example.com')->and($e->may_market)->toBeFalse()->and($e->source['campaign'])->toBe('june')->and($e->source['from'])->toBe('www.linkedin.com');
    Mail::assertQueued(EnquiryMail::class, fn (EnquiryMail $m): bool => ! str_contains($m->render(), 'Nomsa'));
});

test('robots are dropped quietly and people are limited', function () {
    Mail::fake();
    $send = fn (array $more = []) => $this->post('/enquiry', ['name' => 'N', 'email' => 'n@example.com', 'message' => 'Hello there', ...$more]);
    $send(['website' => 'http://spam'])->assertSessionHasNoErrors();
    expect(Enquiry::query()->count())->toBe(0);
    foreach (range(1, 4) as $_) {
        $send();
    }
    expect($send()->getStatusCode())->not->toBe(200)->and(Enquiry::query()->count())->toBe(4);
});

test('the site map lists only what is live, and test sites stay out of Google', function () {
    publish('about');
    $s = Service::query()->firstOrFail();
    $this->get('/sitemap.xml')->assertOk()->assertSee('/about')->assertDontSee('/partners')->assertDontSee("/services/{$s->slug}");
    $this->get('/robots.txt')->assertSee('Disallow: /');
});

test('the website screens open for the right people only', function (string $url, string $role, int $status) {
    $this->actingAs(staff($role))->get($url)->assertStatus($status);
})->with([
    ['/hq/website', 'marketing', 200], ['/hq/library', 'marketing', 200], ['/hq/services', 'finance', 200], ['/hq/leads', 'sales', 200],
    ['/hq/website', 'finance', 403], ['/hq/leads', 'finance', 200], ['/hq/clients', 'finance', 200], ['/hq/duplicates', 'finance', 403], ['/hq/leads', 'consultant', 403],
]);

test('the editor, preview and every public screen open', function () {
    $this->actingAs(staff());
    $a = Article::create(['slug' => 'a', 'kind' => 'article', 'title' => 'A', 'summary' => '', 'body' => '']);
    foreach (['/hq/website/'.page('home')->id, '/hq/website/'.page('home')->id.'/preview', "/hq/library/{$a->id}", '/sectors', '/sectors/construction', '/contact', '/insights/a'] as $url) {
        $this->get($url)->assertOk();
    }
});

test('a kept page is quick, and never shows one visitor something of another', function () {
    $this->artisan('site:install');
    $ask = fn () => $this->get('/contact')->assertOk();
    $a = $ask();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $b = $ask();
    expect(collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'services'))->count())->toBe(0);
    // The one-time code for scripts is new, and fits its own page.
    foreach ([$a, $b] as $r) {
        preg_match("/'nonce-([^']+)'/", (string) $r->headers->get('Content-Security-Policy'), $m);
        expect($r->getContent())->toContain("nonce=\"{$m[1]}\"");
        $codes[] = $m[1];
    }
    expect($codes[0])->not->toBe($codes[1]);
    // A signed-in person gets their own page, and does not leave it behind for others.
    $u = staff('sales');
    $this->actingAs($u)->get('/contact')->assertSee($u->email);
    auth()->logout();
    $ask()->assertDontSee($u->email);
    // The thank-you after a form is for that visitor only.
    $this->from('/contact')->post('/enquiry', ['name' => 'N', 'email' => 'n@example.org', 'message' => 'Hello there']);
    $ask()->assertSee('Thank you. We have your message');
    $this->flushSession();
    $ask()->assertDontSee('Thank you. We have your message');
});

test('a change in HQ shows on a kept page at once', function () {
    $this->artisan('site:install');
    $this->get('/contact')->assertOk();
    app(Settings::class)->change('brand.email', 'new@example.org', now()->subMinute(), null, staff());
    $this->get('/contact')->assertSee('new@example.org');
    $s = Service::query()->firstOrFail();
    $s->update(['live_at' => now()]);
    $this->get("/services/{$s->slug}")->assertOk();
    $s->update(['live_at' => null]);
    // On a server every visit starts fresh. Here the visits share one program, so start it fresh by hand.
    collect(Route::getRoutes()->getRoutes())->each->flushController();
    $this->get("/services/{$s->slug}")->assertNotFound();
});
