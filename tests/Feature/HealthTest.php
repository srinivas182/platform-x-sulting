<?php

use App\Modules\Billing\Invoicing;
use App\Modules\Billing\Ledger;
use App\Modules\Commissions\Models\Payee;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Enquiries\EnquiryMail;
use App\Modules\Files\Scanner;
use App\Modules\Health\Export;
use App\Modules\Health\Health;
use App\Modules\Health\HealthMail;
use App\Modules\Health\Trouble;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 09:00', 'Africa/Johannesburg'));
    Storage::fake('local');
});

function state(string $id): string
{
    return collect(app(Health::class)->all())->firstWhere('id', $id)['state'];
}

/** Starts the stand-in scanner and points the platform at it. */
function scanner(): void
{
    $p = proc_open([PHP_BINARY, base_path('tests/Support/clamd.php')], [1 => ['pipe', 'w']], $pipes);
    [$host, $port] = explode(':', trim((string) fgets($pipes[1])));
    config(['services.clamav.host' => $host, 'services.clamav.port' => (int) $port]);
    test()->beforeApplicationDestroyed(function () use ($p): void {
        proc_terminate($p);
        proc_close($p);
    });
}

test('health turns red when the clock or the worker stops', function () {
    expect(state('clock'))->toBe('bad')->and(state('queue'))->toBe('bad');
    $this->artisan('schedule:run');
    expect(state('clock'))->toBe('good')->and(state('queue'))->toBe('good');
    $this->travel(11)->minutes();
    expect(state('clock'))->toBe('bad')->and(state('queue'))->toBe('bad');
});

test('administrators hear about a problem once, and again after twelve hours', function () {
    Mail::fake();
    $a = staff();
    staff('sales');
    $this->artisan('health:watch');
    $this->artisan('health:watch');
    Mail::assertSent(HealthMail::class, 1);
    Mail::assertSent(HealthMail::class, fn ($m) => $m->hasTo($a->email) && str_contains($m->render(), 'Reminders, invoices and workflows do not start'));
    $this->travel(13)->hours();
    $this->artisan('health:watch');
    Mail::assertSent(HealthMail::class, 2);
});

test('stuck work is named in plain words and can start again', function () {
    $id = (string) Str::uuid();
    DB::table('failed_jobs')->insert(['uuid' => $id, 'connection' => 'sync', 'queue' => 'default', 'payload' => json_encode(['displayName' => EnquiryMail::class, 'data' => []]), 'exception' => 'x', 'failed_at' => now()]);
    $this->actingAs(staff('sales'))->get('/hq/health')->assertForbidden();
    $this->actingAs(staff())->get('/hq/health')->assertInertia(fn (Assert $p) => $p->where('failed.0.name', 'Email about a new website message')->missing('failed.0.payload'));
    $this->delete("/hq/health/failed/{$id}");
    expect(DB::table('failed_jobs')->count())->toBe(0);
    $this->post('/hq/health/failed/'.Str::uuid())->assertNotFound();
});

test('errors and slow pages are counted by place, never by person', function () {
    Route::middleware('web')->get('boom/{email}', fn () => throw new RuntimeException('secret nomsa@example.org'));
    $this->withoutExceptionHandling([RuntimeException::class])->withExceptionHandling()->get('/boom/nomsa@example.org')->assertStatus(500);
    Trouble::note('slow', 'GET /hq/leads');
    Trouble::note('slow', 'GET /hq/leads');
    expect(state('errors'))->toBe('warn')->and(json_encode(DB::table('troubles')->get()))->toContain('RuntimeException')->not->toContain('nomsa');
    $this->actingAs(staff())->get('/hq/health')->assertInertia(fn (Assert $p) => $p->has('troubles', 2)->where('troubles.0.times', fn ($n) => (int) $n === 2));
});

test('a payment from someone without an email address causes no error', function () {
    $this->artisan('site:install');
    $l = Lead::create(['reference' => 'L-1', 'person_id' => Person::create(['name' => 'N', 'phone' => '082 111 2222'])->id, 'stage_at' => now()]);
    $i = app(Invoicing::class)->draft($l, 'extra', 'Work', [['text' => 'Work', 'qty' => 1, 'each' => 1000]], 15, 1000, 150, null);
    $i->update(['number' => 'INV-1', 'state' => 'issued', 'issued_on' => '2027-02-01', 'due_on' => '2027-02-08', 'bill_to' => ['name' => 'N', 'email' => null]]);
    app(Ledger::class)->record($i, 'bank', 1150, now(), null);
    expect(DB::table('troubles')->count())->toBe(0);
});

test('many wrong passwords raise an alert', function () {
    $u = staff('sales');
    for ($n = 0; $n < 10; $n++) {
        $this->travel(61)->seconds();
        $this->post('/login', ['email' => $u->email, 'password' => 'wrong']);
    }
    expect(state('signin'))->toBe('warn');
    $this->assertDatabaseHas('audit_entries', ['area' => 'Sign-in', 'action' => 'many tries']);
});

test('a refused page is written down once', function () {
    $u = staff('sales');
    $this->actingAs($u)->get('/hq/settings')->assertForbidden();
    $this->get('/hq/settings')->assertForbidden();
    expect(DB::table('audit_entries')->where('area', 'Access')->count())->toBe(1);
});

test('a file with a virus is refused, and without an answer nothing is accepted', function () {
    $l = Lead::create(['reference' => 'L-1', 'person_id' => Person::create(['name' => 'N'])->id, 'stage_at' => now()]);
    $send = fn (string $text) => $this->actingAs(staff())->post("/hq/leads/{$l->id}/files", ['file' => UploadedFile::fake()->createWithContent('plan.txt', $text)]);
    scanner();
    expect(app(Scanner::class)->answers())->toBeTrue()->and(state('virus'))->toBe('good');
    $send('A normal plan')->assertSessionHasNoErrors();
    $send('BADFILE')->assertSessionHasErrors(['file' => 'This file holds a virus, so we did not keep it. Please check your device.']);
    $send(str_repeat('a', 200000).'BADFILE')->assertSessionHasErrors('file');
    config(['services.clamav.port' => 1]);
    $send('A normal plan')->assertSessionHasErrors('file');
    expect(state('virus'))->toBe('bad')->and(Storage::disk('local')->allFiles('leads'))->toHaveCount(1);
});

test('uploads stay closed on a live copy without a scanner', function () {
    $l = Lead::create(['reference' => 'L-1', 'person_id' => Person::create(['name' => 'N'])->id, 'stage_at' => now()]);
    $a = staff();
    app()->detectEnvironment(fn () => 'production');
    $this->actingAs($a)->withoutMiddleware(PreventRequestForgery::class)->post("/hq/leads/{$l->id}/files", ['file' => UploadedFile::fake()->createWithContent('plan.txt', 'x')])->assertSessionHasErrors('file');
});

test('a full copy of the data holds the records and no secrets', function () {
    $p = Person::create(['name' => '=Evil', 'email' => 'nomsa@example.org']);
    $u = staff();
    $this->actingAs($u)->post('/hq/health/export', ['password' => 'wrong'])->assertSessionHasErrors('password');
    $this->post('/hq/health/export', ['password' => 'password'])->assertSessionHasNoErrors();
    $file = Export::ready();
    $zip = new ZipArchive;
    $zip->open(Storage::disk('local')->path((string) $file));
    expect($zip->getFromName('customers/people.csv'))->toContain('nomsa@example.org', "'=Evil")->and($zip->getFromName('money/invoices.csv'))->not->toContain('token')->and($zip->numFiles)->toBe(array_sum(array_map(count(...), Export::GROUPS)) + 1);
    $all = '';
    for ($n = 0; $n < $zip->numFiles; $n++) {
        $all .= $zip->getFromIndex($n);
    }
    expect($all)->not->toContain($u->password);
    $this->get('/hq/health/export')->assertOk();
    $this->actingAs(staff('finance'))->get('/hq/health/export')->assertForbidden();
});

test('a changed bank account waits before it is paid', function () {
    $p = Person::create(['name' => 'N']);
    $x = Payee::create(['person_id' => $p->id, 'kind' => 'person', 'legal_name' => 'N', 'bank' => 'B', 'branch' => '123456', 'account' => '1234567', 'account_type' => 'cheque', 'last4' => '4567', 'account_key' => 'k', 'status' => 'ok']);
    expect($x->waits())->toBeNull();
    $x->update(['changed_at' => now()]);
    expect($x->waits())->toBe('4 February 2027');
    $this->travel(73)->hours();
    expect($x->waits())->toBeNull();
});

test('visitors behind our front server keep their own limits', function () {
    config(['app.trusted_proxies' => '10.0.0.0/8']);
    TrustProxies::at(['10.0.0.0/8']);
    Route::middleware('web')->get('zz/who', fn () => request()->ip());
    $ip = fn (string $from) => $this->withServerVariables(['REMOTE_ADDR' => $from, 'HTTP_X_FORWARDED_FOR' => '41.1.2.3'])->get('/zz/who')->getContent();
    expect($ip('10.1.1.1'))->toBe('41.1.2.3')->and($ip('196.1.1.1'))->toBe('196.1.1.1');
    TrustProxies::flushState();
});

test('every role has a guide, and sees its own', function () {
    $this->actingAs(staff('sales'))->get('/hq/guide')->assertInertia(fn (Assert $p) => $p->has('guides', 1)->where('guides.0.id', 'sales')->where('guides.0.html', fn ($h) => str_contains($h, '<h2>Sales</h2>')));
    $this->actingAs(staff())->get('/hq/guide')->assertInertia(fn (Assert $p) => $p->has('guides', 9));
});

test('the settings screen shows every group of settings', function () {
    // The screen once listed three groups by name, and newer ones could not be reached.
    expect(file_get_contents(resource_path('js/pages/hq/settings.tsx')))->toContain('new Set(settings.map((s) => s.group))');
});
