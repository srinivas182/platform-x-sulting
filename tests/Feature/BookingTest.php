<?php

use App\Models\User;
use App\Modules\Booking\BookingMail;
use App\Modules\Booking\CalendarReader;
use App\Modules\Booking\Holidays;
use App\Modules\Booking\Invite;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Models\Host;
use App\Modules\Booking\Slots;
use App\Modules\Checks\Definition;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Models\CheckResult;
use App\Modules\Checks\ReportMail;
use App\Modules\Checks\Scorer;
use App\Modules\Crm\Models\Lead;
use App\Modules\Enquiries\Models\Enquiry;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

// Monday 1 February 2027, 08:00 in South Africa.
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 08:00', 'Africa/Johannesburg'));
    Mail::fake();
});

function host(array $more = [], ?User $user = null): Host
{
    return Host::create(['user_id' => ($user ?? staff('consultant'))->id, 'active' => true, 'hours' => [2 => [['from' => '09:00', 'to' => '11:00']]], 'notice_hours' => 2, 'gap_minutes' => 0, ...$more]);
}
function times(?int $service = null, ?string $mode = null, ?string $language = null): array
{
    $s = app(Slots::class);

    return array_map(fn (string $t): string => CarbonImmutable::parse($t)->setTimezone('Africa/Johannesburg')->format('m-d H:i'), array_keys($s->open($s->hosts($service, null, $language, $mode))));
}
function book(array $more = []): TestResponse
{
    return test()->post('/book', ['start' => '2027-02-02T07:00:00Z', 'mode' => 'phone', 'language' => 'English', 'name' => 'Nomsa Khumalo', 'email' => 'nomsa@example.com', 'phone' => '082 123 4567', ...$more]);
}

test('open times follow working hours in South African time', function () {
    host();
    expect(array_slice(times(), 0, 5))->toBe(['02-02 09:00', '02-02 09:30', '02-02 10:00', '02-02 10:30', '02-09 09:00'])->and(times())->toHaveCount(12);
});

test('notice, breaks, daily limit, days away and holidays all close times', function () {
    $h = host(['notice_hours' => 26]);
    expect(times()[0])->toBe('02-02 10:00');
    $h->update(['notice_hours' => 2, 'away' => [['from' => '2027-02-09', 'to' => '2027-02-10']]]);
    expect(times())->toHaveCount(8);
    $h->update(['away' => [], 'gap_minutes' => 30]);
    book(['start' => '2027-02-02T07:30:00Z'])->assertSessionHasNoErrors();
    expect(array_filter(times(), fn ($t) => str_starts_with($t, '02-02')))->toBe(['02-02 10:30']);
    $h->update(['most_a_day' => 1]);
    expect(times()[0])->toBe('02-09 09:00');
    $this->travelTo(CarbonImmutable::parse('2027-03-15 08:00', 'Africa/Johannesburg'));
    $h->update(['hours' => [1 => [['from' => '09:00', 'to' => '10:00']]], 'notice_hours' => 1]);
    // 22 March is closed because Human Rights Day falls on a Sunday. 29 March is Family Day.
    expect(times())->toBe(['03-15 09:00', '03-15 09:30', '04-05 09:00', '04-05 09:30']);
});

test('public holidays match the published dates', function () {
    expect(Holidays::year(2026))->toHaveKeys(['2026-04-03', '2026-04-06', '2026-08-10'])->and(Holidays::year(2027))->toHaveKeys(['2027-03-22', '2027-03-26', '2027-03-29', '2027-12-27'])->and(Holidays::year(2027))->not->toHaveKey('2027-04-28');
});

test('a visitor books, and both people get a calendar file without private details', function () {
    host();
    $to = book()->assertSessionHasNoErrors()->headers->get('Location');
    $b = Booking::query()->firstOrFail();
    expect($to)->toEndWith("/bookings/{$b->token}")->and($b->whenText())->toBe('Tuesday 2 February 2027, 09:00')->and(Enquiry::query()->value('message'))->toBe('Booked a call.');
    Mail::assertQueued(BookingMail::class, 2);
    $ics = app(Invite::class)->file($b->load('host.user'), true);
    expect($ics)->toContain('DTSTART:20270202T070000Z')->not->toContain('Nomsa')->not->toContain('082');
    $this->get($to)->assertOk()->assertDontSee('nomsa@example.com')->assertInertia(fn (Assert $p) => $p->where('booking.canChange', true)->where('meta.index', false));
    expect((new BookingMail($b->id, 'host'))->render())->not->toContain('Nomsa');
});

test('the same time cannot be booked twice', function () {
    $h = host();
    book()->assertSessionHasNoErrors();
    book(['email' => 'b@example.com'])->assertSessionHasErrors('start');
    expect(Booking::query()->count())->toBe(1)->and(Enquiry::query()->count())->toBe(1);
    $b = Booking::query()->firstOrFail();
    expect(fn () => DB::transaction(fn () => Booking::create([...$b->only('enquiry_id', 'mode', 'language', 'starts_at', 'ends_at'), 'host_id' => $h->id, 'reference' => 'B-X', 'token' => 'x'])))->toThrow(QueryException::class);
});

test('made-up times are refused', function () {
    host();
    book(['start' => '2027-02-02T07:10:00Z'])->assertSessionHasErrors('start');
    book(['start' => '2027-02-06T07:00:00Z'])->assertSessionHasErrors('start');
});

test('meetings are shared fairly between free people', function () {
    $a = host();
    $b = host();
    foreach (['07:00', '07:00', '07:30', '07:30'] as $n => $t) {
        book(['start' => "2027-02-02T{$t}:00Z", 'email' => "p{$n}@example.com"])->assertSessionHasNoErrors();
    }
    expect($a->bookings()->count())->toBe(2)->and($b->bookings()->count())->toBe(2);
});

test('people are matched by service, language and way to meet', function () {
    $this->artisan('site:install');
    $id = Check::query()->where('slug', 'profit-leak-finder')->value('service_id');
    host(['service_ids' => [$id], 'languages' => ['English', 'isiZulu']]);
    expect(times($id))->not->toBe([])->and(times($id + 1))->toBe([])->and(times($id, null, 'isiZulu'))->not->toBe([])->and(times($id, null, 'Afrikaans'))->toBe([])->and(times($id, 'video'))->toBe([]);
});

test('a phone call needs a number', function () {
    host();
    book(['phone' => ''])->assertSessionHasErrors('phone');
});

test('someone who finished a check never repeats themselves, and their details are not shown', function () {
    $this->artisan('site:install');
    $c = Check::query()->with('service')->where('slug', 'profit-leak-finder')->firstOrFail();
    $this->actingAs(staff())->post("/hq/checks/{$c->id}/approve", ['role' => 'Specialist', 'sure' => true, 'revision' => 1]);
    auth()->logout();
    $c->service->update(['live_at' => now()]);
    host();
    $this->post("/checks/{$c->slug}", ['answers' => ['raised' => 'b', 'discount' => 'b', 'basis' => 'a', 'known' => 'c', 'biggest' => 'b', 'double' => 'c']])->assertSessionHasNoErrors();
    $r = CheckResult::query()->firstOrFail();
    $this->post("/results/{$r->token}", ['name' => 'Nomsa', 'email' => 'nomsa@example.com', 'phone' => '0821234567']);
    $this->get("/book?r={$r->token}")->assertOk()->assertDontSee('nomsa@example.com')->assertDontSee('0821234567')->assertInertia(fn (Assert $p) => $p->where('result.known', true)->where('result.phone', true));
    $this->post('/book', ['start' => '2027-02-02T07:00:00Z', 'mode' => 'phone', 'language' => 'English', 'r' => $r->token])->assertSessionHasNoErrors();
    expect(Enquiry::query()->count())->toBe(1)->and(Booking::query()->firstOrFail()->enquiry_id)->toBe($r->fresh()->enquiry_id);
    Mail::assertQueued(ReportMail::class, 1);
});

test('a visitor moves and cancels by link', function () {
    host();
    book();
    $b = Booking::query()->firstOrFail();
    $this->post("/bookings/{$b->token}/move", ['start' => '2027-02-09T08:00:00Z'])->assertSessionHasNoErrors();
    expect($b->fresh()->whenText())->toBe('Tuesday 9 February 2027, 10:00')->and($b->fresh()->moves)->toBe(1);
    Mail::assertQueued(BookingMail::class, fn (BookingMail $m): bool => $m->kind === 'moved');
    $this->post("/bookings/{$b->token}/cancel", ['reason' => 'Travelling']);
    expect($b->fresh()->status)->toBe('cancelled')->and(times())->toContain('02-09 10:00')->and(app(Invite::class)->file($b->fresh()))->toContain('METHOD:CANCEL')->toContain('SEQUENCE:2');
    $this->post("/bookings/{$b->token}/move", ['start' => '2027-02-09T08:30:00Z'])->assertStatus(422);
});

test('each reminder is sent once, and never for a cancelled call', function () {
    host();
    book();
    $sent = fn (): int => Mail::queued(BookingMail::class, fn (BookingMail $m): bool => $m->kind === 'reminder')->count();
    $this->artisan('bookings:remind');
    expect($sent())->toBe(0);
    $this->travelTo(CarbonImmutable::parse('2027-02-01 09:05', 'Africa/Johannesburg'));
    $this->artisan('bookings:remind');
    $this->artisan('bookings:remind');
    expect($sent())->toBe(1);
    $this->travelTo(CarbonImmutable::parse('2027-02-02 08:10', 'Africa/Johannesburg'));
    $this->artisan('bookings:remind');
    expect($sent())->toBe(2);
    book(['start' => '2027-02-09T07:00:00Z', 'email' => 'z@example.com']);
    Booking::query()->latest('id')->firstOrFail()->update(['status' => 'cancelled']);
    $this->travelTo(CarbonImmutable::parse('2027-02-08 12:00', 'Africa/Johannesburg'));
    $this->artisan('bookings:remind');
    expect($sent())->toBe(2);
});

function ics(string ...$events): string
{
    return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:x\r\n".implode('', array_map(fn (string $e): string => "BEGIN:VEVENT\r\nUID:".md5($e)."\r\nDTSTAMP:20270101T000000Z\r\n{$e}\r\nEND:VEVENT\r\n", $events))."END:VCALENDAR\r\n";
}

test('a linked calendar hides busy times, including repeats, and keeps no titles', function () {
    Http::fake(['calendar.google.com/*' => Http::response(ics(
        "SUMMARY:Secret client\r\nDTSTART;TZID=Africa/Johannesburg:20270202T090000\r\nDTEND;TZID=Africa/Johannesburg:20270202T100000\r\nRRULE:FREQ=WEEKLY",
        "SUMMARY:Birthday\r\nTRANSP:TRANSPARENT\r\nDTSTART;VALUE=DATE:20270202",
        "SUMMARY:Gone\r\nSTATUS:CANCELLED\r\nDTSTART:20270202T080000Z\r\nDTEND:20270202T090000Z",
        "SUMMARY:Leave\r\nDTSTART;VALUE=DATE:20270216\r\nDTEND;VALUE=DATE:20270217",
    ))]);
    $h = host(['calendar_url' => 'https://calendar.google.com/calendar/ical/x/basic.ics']);
    expect(times())->toBe([]);
    expect(app(CalendarReader::class)->read($h))->toBeTrue();
    expect(times())->toBe(['02-02 10:00', '02-02 10:30', '02-09 10:00', '02-09 10:30'])->and(DB::table('booking_hosts')->value('calendar_busy'))->not->toContain('Secret')->and(DB::table('booking_hosts')->value('calendar_url'))->not->toContain('google');
});

test('a calendar that stops working closes that person instead of double booking them', function () {
    Http::fake(['*' => Http::response('no', 404)]);
    $h = host(['calendar_url' => 'https://calendar.google.com/x.ics', 'calendar_read_at' => now()]);
    expect(app(CalendarReader::class)->read($h))->toBeFalse()->and(times())->not->toBe([]);
    $this->travel(25)->hours();
    expect(times())->toBe([]);
    $this->actingAs(staff())->get('/hq')->assertInertia(fn (Assert $p) => $p->where('steps', fn ($s): bool => collect($s)->contains('title', 'A linked calendar stopped working')));
});

test('a calendar link can only point at Google or Outlook', function (string $url) {
    expect(CalendarReader::allowed($url))->toBeFalse();
})->with(['http://calendar.google.com/x', 'https://169.254.169.254/latest', 'https://calendar.google.com.evil.example/x', 'https://calendar.google.com:8443/x', 'https://a@calendar.google.com/x', 'file:///etc/passwd']);

test('people set their own times, and only an administrator sets someone else’s', function () {
    $me = staff('consultant');
    $other = staff('consultant');
    $data = ['active' => true, 'hours' => [1 => [['from' => '09:00', 'to' => '12:00']]], 'service_ids' => [], 'sector_ids' => [], 'languages' => ['English'], 'notice_hours' => 24, 'gap_minutes' => 15, 'most_a_day' => 4, 'away' => [], 'meet_url' => ''];
    $this->actingAs($me)->put("/hq/meeting-times/{$me->id}", $data)->assertSessionHasNoErrors();
    $this->put("/hq/meeting-times/{$other->id}", $data)->assertForbidden();
    $this->get("/hq/meeting-times/{$other->id}")->assertForbidden();
    $this->put("/hq/meeting-times/{$me->id}", [...$data, 'hours' => [1 => [['from' => '12:00', 'to' => '09:00']]]])->assertSessionHasErrors('hours');
    $this->put("/hq/meeting-times/{$me->id}", [...$data, 'calendar_url' => 'https://evil.example/a.ics'])->assertSessionHasErrors('calendar_url');
    $this->actingAs(staff())->put("/hq/meeting-times/{$other->id}", $data)->assertSessionHasNoErrors();
    $this->actingAs(staff('finance'))->get('/hq/meeting-times')->assertForbidden();
    $this->actingAs(staff('marketing'))->get('/hq/meetings')->assertForbidden();
});

test('a consultant sees only their own clients', function () {
    $me = staff('consultant');
    host([], $me);
    book();
    $b = Booking::query()->firstOrFail();
    $this->actingAs(staff('consultant'))->get('/hq/meetings')->assertInertia(fn (Assert $p) => $p->has('coming', 0));
    $this->post("/hq/meetings/{$b->id}/cancel")->assertForbidden();
    $this->actingAs($me)->get('/hq/meetings')->assertInertia(fn (Assert $p) => $p->has('coming', 1));
    $this->actingAs(staff('sales'))->get('/hq/meetings')->assertInertia(fn (Assert $p) => $p->has('coming', 1));
});

test('the result of a call is recorded, and a missed one invites them back once', function () {
    host();
    book();
    $b = Booking::query()->firstOrFail();
    $this->actingAs(staff('sales'))->put("/hq/meetings/{$b->id}", ['status' => 'attended', 'next_step' => 'Send proposal'])->assertSessionHasErrors('status');
    $this->travel(2)->days();
    $this->get('/hq/meetings')->assertInertia(fn (Assert $p) => $p->has('waiting', 1));
    $this->put("/hq/meetings/{$b->id}", ['status' => 'attended'])->assertSessionHasErrors('next_step');
    $this->put("/hq/meetings/{$b->id}", ['status' => 'missed'])->assertSessionHasNoErrors();
    $this->put("/hq/meetings/{$b->id}", ['status' => 'missed']);
    expect(Mail::queued(BookingMail::class, fn (BookingMail $m): bool => $m->kind === 'missed'))->toHaveCount(1);
    $this->put("/hq/meetings/{$b->id}", ['status' => 'attended', 'next_step' => 'Send proposal', 'next_on' => '2027-02-10'])->assertSessionHasNoErrors();
    $lead = Lead::query()->with('next')->firstOrFail();
    expect($lead->stage)->toBe('meeting')->and($lead->next?->body)->toBe('Send proposal')->and($lead->next?->due_on?->format('Y-m-d'))->toBe('2027-02-10');
});

test('every message reads properly', function (string $kind) {
    host(['meet_url' => 'https://meet.google.com/abc']);
    book(['mode' => 'video', 'phone' => '']);
    expect((new BookingMail((int) Booking::query()->value('id'), $kind))->render())->toContain($kind === 'host' ? 'Open it in HQ' : 'Hi Nomsa');
})->with(['booked', 'moved', 'cancelled', 'reminder', 'missed', 'host']);

test('the page says so when nobody is open', function () {
    $this->get('/book')->assertOk()->assertInertia(fn (Assert $p) => $p->where('anyone', false)->where('canBook', false));
});

test('all eleven checks are complete, and the best and worst answers score as they should', function () {
    $this->artisan('site:install');
    expect(Check::query()->count())->toBe(11);
    foreach (Check::all() as $c) {
        $d = $c->definition;
        expect(Definition::problems($d))->toBe([], $c->name);
        foreach ([[true, 100, 100], [false, 0, 25]] as [$best, $low, $high]) {
            $a = [];
            foreach ($d['questions'] as $q) {
                if ($q['type'] === 'choice') {
                    $o = collect($q['options'])->sortBy('points', SORT_NUMERIC, $best)->first();
                    $a[$q['id']] = $o['id'];
                }
            }
            expect(Scorer::score($d, $a, null)['score'])->toBeBetween($low, $high, $c->name);
        }
    }
});

test('the hours estimate is a plain multiplication', function () {
    $this->artisan('site:install');
    $d = Check::query()->where('slug', 'automate-first-check')->firstOrFail()->definition;
    // 20 hours x R200 x 48 weeks = R192,000. A quarter is R48,000 and a half is R96,000.
    $v = Scorer::score($d, ['hours' => 20, 'rate' => 200], null)['value'];
    expect($v['low'])->toBe(48_000)->and($v['high'])->toBe(96_000)->and(Scorer::score($d, ['hours' => 0, 'rate' => 200], null)['value'])->toBeNull();
});

test('no screen replaces the signed-in person with its own data', function () {
    $this->artisan('site:install');
    $this->actingAs(staff());
    foreach (['/hq', '/hq/meetings', '/hq/meeting-times', '/hq/leads', '/hq/clients', '/hq/clients?tab=people', '/hq/duplicates', '/hq/transfer', '/hq/proposals', '/hq/proposal-templates', '/hq/invoices', '/hq/engagements', '/hq/work-plans', '/hq/share', '/hq/referrals', '/hq/share-terms', '/hq/agents', '/hq/ask', '/hq/assistant', '/hq/reports', '/hq/reports/cash', '/hq/outside', '/hq/privacy', '/hq/health', '/hq/guide', '/hq/campaigns', '/hq/workflows', '/hq/commissions', '/hq/payouts', '/hq/accounting', '/hq/checks', '/hq/checks/1', '/hq/services', '/hq/library', '/hq/website', '/hq/people', '/hq/settings', '/hq/integrations', '/hq/history'] as $url) {
        $check = str_replace('/1', '/'.Check::query()->value('id'), $url);
        $this->get($check)->assertOk()->assertInertia(fn (Assert $p) => $p->has('me.can')->has('brand.name'));
    }
});

test('the supplier example in the requirements gives the agreed result', function () {
    $this->artisan('site:install');
    $d = Check::query()->where('slug', 'supplier-spend-check')->firstOrFail()->definition;
    // R18 million x 40% = R7.2 million. 3% is R216,000 and 6% is R432,000, shown in two figures.
    $v = Scorer::score($d, ['spend' => 18_000_000, 'open' => 40], null)['value'];
    expect($v['low'])->toBe(220_000)->and($v['high'])->toBe(430_000);
});
