<?php

use App\Modules\Audit\Audit;
use App\Modules\Audit\AuditEntry;
use App\Modules\Integrations\Connection;
use App\Modules\Settings\Models\SettingValue;
use App\Modules\Settings\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Page;

test('commission terms are not set until HQ approves them', function () {
    $s = app(Settings::class);
    expect($s->get('affiliate.rate'))->toBe(0.0)->and($s->isSample('affiliate.rate'))->toBeTrue()->and($s->samples())->toHaveCount(8);
});

test('a new rate never changes what applied before', function () {
    $admin = staff();
    $this->actingAs($admin)->put('/hq/settings/affiliate.rate', ['value' => '8', 'reason' => 'Agreed'])->assertSessionHasNoErrors();
    $before = now();
    $this->travel(10)->days();
    $this->actingAs($admin)->put('/hq/settings/affiliate.rate', ['value' => '12.5', 'reason' => 'Growth'])->assertSessionHasNoErrors();
    $s = app(Settings::class);
    expect($s->get('affiliate.rate', $before))->toEqual(8)->and($s->get('affiliate.rate'))->toEqual(12.5)->and($s->isSample('affiliate.rate'))->toBeFalse();
});

test('a change can wait for a date, in South African time', function () {
    $this->travelTo('2027-03-01 10:00:00');
    $this->actingAs(staff())->put('/hq/settings/payout.minimum', ['value' => '750', 'reason' => 'x', 'starts_on' => '2027-03-05']);
    $s = fn () => app()->forgetScopedInstances() ?: app(Settings::class)->get('payout.minimum');
    $this->travelTo('2027-03-04 21:59:00');
    expect($s())->toBe(0);
    $this->travelTo('2027-03-04 22:00:00');
    expect($s())->toBe(75000);
});

test('money changes need a reason and sensible numbers', function () {
    $this->actingAs(staff());
    $this->put('/hq/settings/affiliate.rate', ['value' => '8'])->assertSessionHasErrors('reason');
    $this->put('/hq/settings/affiliate.rate', ['value' => '80', 'reason' => 'x'])->assertSessionHasErrors('value');
    $this->put('/hq/settings/nothing', ['value' => '1'])->assertNotFound();
});

test('finance can see settings but not change them', function () {
    $this->actingAs(staff('finance'))->put('/hq/settings/affiliate.rate', ['value' => '8', 'reason' => 'x'])->assertForbidden();
});

test('the company name is changed once and shows everywhere', function () {
    $this->actingAs(staff())->put('/hq/settings/brand.name', ['value' => 'New Name'])->assertSessionHasNoErrors();
    app()->forgetScopedInstances();
    $this->get('/hq')->assertInertia(fn (Page $p) => $p->where('brand.name', 'New Name'));
});

test('integration keys are encrypted, tested and never sent back', function () {
    Http::fake(['api.paystack.co/*' => Http::sequence()->push([], 200)->push([], 401)]);
    $this->actingAs(staff())->put('/hq/integrations/paystack', ['secret_key' => 'sk_test_hidden'])->assertSessionHas('success');
    expect(DB::table('integration_connections')->value('credentials'))->not->toContain('sk_test_hidden');
    $page = $this->get('/hq/integrations');
    expect($page->getContent())->not->toContain('sk_test_hidden');
    $this->put('/hq/integrations/paystack', ['secret_key' => null])->assertSessionHas('error');
    expect(Connection::query()->sole())->status->toBe('problem')->credentials->toBe(['secret_key' => 'sk_test_hidden']);
    $this->delete('/hq/integrations/paystack');
    expect(Connection::query()->count())->toBe(0);
    expect(json_encode(AuditEntry::all()))->not->toContain('sk_test_hidden');
});

test('the email test cannot be pointed at a private address', function (string $host) {
    $this->actingAs(staff())->put('/hq/integrations/email', ['host' => $host, 'port' => '587', 'username' => 'a', 'password' => 'b', 'from' => 'a@b.co'])->assertSessionHas('error');
})->with(['127.0.0.1', '10.0.0.4', '169.254.169.254', 'localhost']);

test('history cannot be changed or deleted, even in the database', function (string $sql) {
    Audit::record('Test', 'did', 'Something happened');
    expect(fn () => DB::statement($sql))->toThrow(QueryException::class, 'History cannot be changed');
})->with(["UPDATE audit_entries SET summary = 'x'", 'DELETE FROM audit_entries', 'TRUNCATE audit_entries']);

test('finance sees money history only', function () {
    Audit::record('People', 'x', 'Private people change');
    Audit::record('Settings', 'x', 'Rate change', money: true);
    $this->actingAs(staff('finance'))->get('/hq/history')->assertInertia(fn (Page $p) => $p->has('entries.data', 1)->where('entries.data.0.summary', 'Rate change'));
    expect($this->get('/hq/history/export')->streamedContent())->toContain('Rate change')->not->toContain('Private people');
});

test('the download is safe to open in a spreadsheet', function () {
    Audit::record('Test', 'x', '=HYPERLINK("http://bad")');
    expect($this->actingAs(staff())->get('/hq/history/export')->streamedContent())->toContain("'=HYPERLINK");
});

test('pages carry security headers', function () {
    $this->get('/login')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Security-Policy');
});

test('sample terms load once and stay unapproved', function () {
    $file = tempnam(sys_get_temp_dir(), 't');
    file_put_contents($file, '{"affiliate.rate": 7, "payout.minimum": 300}');
    $this->artisan('settings:import', ['file' => $file])->assertSuccessful();
    app()->forgetScopedInstances();
    expect(app(Settings::class)->get('payout.minimum'))->toBe(30000)->and(app(Settings::class)->isSample('payout.minimum'))->toBeTrue();
});

test('approving a sample unchanged needs no reason, and is recorded as approved', function () {
    SettingValue::create(['key' => 'affiliate.rate', 'value' => 10, 'starts_at' => now()->subDay(), 'created_at' => now()]);
    $this->actingAs(staff())->put('/hq/settings/affiliate.rate', ['value' => '10'])->assertSessionHasNoErrors();
    expect(app(Settings::class)->isSample('affiliate.rate'))->toBeFalse();
    expect(AuditEntry::query()->latest('id')->first()->summary)->toBe('Approved Affiliate commission: 10%');
});

test('an unknown address shows our own page, signed in or not', function () {
    $this->get('/nothing-here')->assertNotFound()->assertInertia(fn (Page $p) => $p->component('error')->where('status', 404)->has('brand.onDark'));
    $this->actingAs(staff())->get('/hq/nothing')->assertNotFound()->assertInertia(fn (Page $p) => $p->component('error')->has('brand.name'));
});
