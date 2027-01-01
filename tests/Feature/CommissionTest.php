<?php

use App\Models\User;
use App\Modules\Agents\Models\Agent;
use App\Modules\Agents\Models\Claim;
use App\Modules\Audit\AuditEntry;
use App\Modules\Billing\Invoicing;
use App\Modules\Billing\Ledger;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Sums;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Commissions\Models\Commission;
use App\Modules\Commissions\Models\Payee;
use App\Modules\Commissions\Models\Payout;
use App\Modules\Commissions\Models\PayoutItem;
use App\Modules\Commissions\WorkPayment;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Engagements\PortalMail;
use App\Modules\Identity\InvitationMail;
use App\Modules\Settings\Settings;
use App\Modules\Sharing\Models\Link;
use App\Modules\Sharing\Models\Referral;
use App\Modules\Sharing\Models\Terms;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Every rate here is invented for the tests: sharer 8% up to R9,000 for one engagement, agent 12% or 4%,
 * 10 days of waiting, R300 as the smallest payout and 6 months for more work from the same client.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 09:00', 'Africa/Johannesburg'));
    Mail::fake();
    Storage::fake('local');
    $this->artisan('site:install');
    $s = app(Settings::class);
    $by = staff();
    foreach (['affiliate.rate' => 8, 'affiliate.cap' => 9000, 'agent.full_rate' => 12, 'agent.close_rate' => 4, 'referral.days' => 90, 'referral.repeat_months' => 6, 'commission.hold_days' => 10, 'payout.minimum' => 300] as $k => $v) {
        $s->change($k, $v, now()->subYear(), null, $by);
    }
    Terms::create(['version' => 1, 'body' => str_repeat('Plain terms. ', 30), 'checked_by' => 'A Lawyer', 'published_by' => 'x', 'published_at' => now()->subMonth()]);
});

function ally(string $name = 'Nomsa Khumalo', string $mail = 'nomsa@khumalo.example'): Person
{
    $p = Person::create(['name' => $name, 'email' => $mail]);
    Link::query()->where('person_id', $p->id)->update(['terms_id' => Terms::query()->value('id'), 'accepted_at' => now()->subWeek()]);

    return $p;
}

function client(string $name = 'Nkosi Foods', array $lead = []): Lead
{
    $c = Company::create(['name' => $name]);
    $p = Person::create(['name' => 'Thabo Nkosi', 'email' => fake()->unique()->safeEmail(), 'company_id' => $c->id]);

    return Lead::create(['reference' => 'L-'.fake()->unique()->numerify('######'), 'person_id' => $p->id, 'company_id' => $c->id, 'service_id' => Service::query()->where('earns_commission', true)->value('id'), 'stage_at' => now(), ...$lead]);
}

function referred(Person $by, Lead $l, array $more = []): Referral
{
    return Referral::create(['reference' => 'R-'.fake()->unique()->numerify('######'), 'link_id' => Link::query()->where('person_id', $by->id)->value('id'), 'lead_id' => $l->id, 'channel' => 'link', 'first_visit_at' => now()->subDays(5), 'review' => 'clear', 'flags' => [], 'declaration' => ['works_there' => false, 'public_sector' => false], ...$more]);
}

function seller(string $name = 'Sipho Dube', string $mail = 'sipho@dube.example'): Agent
{
    $u = User::factory()->role('agent')->create(['name' => $name, 'email' => $mail]);
    $p = ally($name, $mail);

    return Agent::create(['person_id' => $p->id, 'user_id' => $u->id, 'status' => 'active', 'checked_at' => now(), 'contract_on' => now(), 'approved_at' => now(), 'training' => array_fill_keys(array_column(Agent::lessons(), 'id'), 'x')]);
}

/** Money in rand, excluding VAT. */
function owed(Lead $l, int $net, int $vat = 0, int $passed = 0, ?int $proposal = null): Invoice
{
    $i = app(Invoicing::class)->draft($l, 'extra', 'Work', [['text' => 'Work', 'qty' => 1, 'each' => $net * 100]], $vat, $net * 100, (int) round($net * $vat), null, $proposal, $passed * 100);
    $i->update(['number' => 'INV-'.fake()->unique()->numerify('#####'), 'issued_on' => now(), 'due_on' => now()->addWeek()]);

    return $i->refresh();
}

function paid(Invoice $i, ?int $rand = null): Payment
{
    return app(Ledger::class)->record($i->refresh(), 'bank', $rand === null ? $i->balance_cents : $rand * 100, now(), null);
}

function giveBack(int $cents, string $why): void
{
    app(Ledger::class)->refund(Invoice::query()->firstOrFail(), $cents, now(), 'bank', $why);
}

/** @return list<float|int> */
function amounts(?string $role = null): array
{
    return Commission::query()->when($role, fn ($q) => $q->where('role', $role))->orderBy('id')->pluck('amount_cents')->map(fn (int $c) => $c / 100)->all();
}

function ready(): void
{
    test()->travel(11)->days();
    test()->artisan('commissions:daily');
}

function bank(Person $p, array $more = []): Payee
{
    $d = ['person_id' => $p->id, 'kind' => 'person', 'legal_name' => $p->name, 'bank' => 'Example Bank', 'branch' => '250655', 'account' => fake()->unique()->numerify('6#########'), 'account_type' => 'Savings', 'status' => 'ok', 'withhold' => 0, ...$more];

    return Payee::create([...$d, 'last4' => substr($d['account'], -4), 'account_key' => Payee::key($d['branch'], $d['account'])]);
}

/** Someone with R800 approved and checked bank details. */
function approved(array $payee = []): Person
{
    $p = ally();
    $l = client();
    referred($p, $l);
    paid(owed($l, 10000));
    ready();
    test()->actingAs(staff('finance'))->post('/hq/commissions/approve', ['ids' => Commission::query()->where('status', 'ready')->pluck('id')->all()])->assertSessionHasNoErrors();
    bank($p, $payee);

    return $p;
}

test('nothing is earned before the client has paid', function () {
    referred(ally(), $l = client());
    owed($l, 10000);
    expect(Commission::query()->count())->toBe(0);
});

test('commission is worked out without VAT and without costs we pass on', function () {
    referred(ally(), $l = client());
    // R10,000 of work and R2,000 of passed-on costs, plus 15% VAT = R13,800. Only R10,000 earns: 8% = R800.
    paid(owed($l, 12000, 15, 2000));
    expect(amounts())->toBe([800]);
    $c = Commission::query()->firstOrFail();
    expect($c->base_cents)->toBe(1000000)->and($c->formula())->toBe('R10,000.00 × 8% = R800.00')->and($c->status)->toBe('waiting')->and($c->available_on->format('Y-m-d'))->toBe('2027-02-11');
});

test('payments in parts add up to exactly the same as one payment', function () {
    referred(ally(), $l = client());
    $i = owed($l, 9999, 15);
    foreach ([3333, 3333, 3333] as $part) {
        paid($i, $part);
    }
    paid($i);
    expect((int) Commission::query()->sum('base_cents'))->toBe(999900)->and(abs((int) Commission::query()->sum('amount_cents') - 79992))->toBeLessThanOrEqual(2);
});

test('the same payment never counts twice', function () {
    referred(ally(), $l = client());
    $p = paid(owed($l, 10000));
    WorkPayment::dispatchSync($p->id);
    WorkPayment::dispatchSync($p->id);
    expect(amounts())->toBe([800]);
});

test('a sharer and an agent each earn their own share, and an agent who found the client earns the full rate', function () {
    $a = seller();
    referred(ally(), $l = client(lead: ['agent_id' => $a->id, 'agent_how' => 'found']));
    paid(owed($l, 10000));
    expect(amounts('affiliate'))->toBe([800])->and(amounts('agent'))->toBe([400]);
    paid(owed(client('Second Ltd', ['agent_id' => $a->id, 'agent_how' => 'found']), 10000));
    paid(owed(client('Third Ltd', ['agent_id' => $a->id, 'agent_how' => 'given']), 10000));
    expect(amounts('agent'))->toBe([400, 1200, 400]);
});

test('an agent who shared the link is paid once, as an agent', function () {
    $a = seller();
    referred($a->person, $l = client(lead: ['agent_id' => $a->id, 'agent_how' => 'found']));
    paid(owed($l, 10000));
    expect(amounts())->toBe([1200])->and(Commission::query()->value('role'))->toBe('agent');
});

test('the limit counts across every payment of one engagement', function () {
    referred(ally(), $l = client());
    paid(owed($l, 100000));
    paid(owed($l, 100000));
    // 8% is R8,000, then R8,000 again, but the most for one engagement is R9,000.
    expect(amounts())->toBe([8000, 1000])->and(Commission::query()->latest('id')->firstOrFail()->formula())->toContain('The most for one engagement is R9,000.00');
});

test('services that do not earn, public bodies and refused referrals give nothing', function (string $how) {
    $a = seller();
    $l = client(lead: ['agent_id' => $a->id, 'agent_how' => 'found']);
    referred(ally(), $l, $how === 'refused' ? ['review' => 'refused'] : []);
    if ($how === 'service') {
        $l->update(['service_id' => Service::query()->where('earns_commission', false)->firstOrFail()->id]);
    }
    if ($how === 'public') {
        $l->company?->update(['is_public_sector' => true]);
    }
    paid(owed($l, 10000));
    expect(amounts())->toBe($how === 'refused' ? [1200] : []);
})->with(['service', 'public', 'refused']);

test('someone who never agreed to the terms earns nothing', function () {
    $p = Person::create(['name' => 'No Terms', 'email' => 'no@terms.example']);
    referred($p, $l = client());
    paid(owed($l, 10000));
    expect(amounts())->toBe([]);
});

test('a refund takes the same share back while it waits', function () {
    referred(ally(), $l = client());
    $i = owed($l, 10000, 15);
    $p = paid($i);
    // R4,600 of R11,500 goes back, so R6,000 of work stays paid: 8% = R480.
    giveBack(460000, 'Smaller scope');
    expect(amounts())->toBe([800, -320])->and(Commission::query()->pluck('status')->unique()->all())->toBe(['waiting']);
    ready();
    $this->actingAs(staff('finance'))->post('/hq/commissions/approve', ['ids' => [Commission::query()->min('id')]])->assertSessionHasNoErrors();
    expect(Commission::query()->pluck('status')->unique()->all())->toBe(['approved']);
});

test('a refund above the limit takes back only what the limit allows', function () {
    referred(ally(), $l = client());
    $p = paid(owed($l, 200000));
    expect(amounts())->toBe([9000]);
    // R150,000 stays. 8% is R12,000, still above R9,000, so nothing changes.
    giveBack(5000000, 'Part back');
    // R50,000 stays. 8% is R4,000, so R5,000 comes back.
    giveBack(10000000, 'More back');
    expect(array_sum(amounts()))->toBe(4000);
});

test('a refund after payout comes off the next earnings and never rewrites the past', function () {
    $p = approved();
    $finance = staff('finance');
    $this->actingAs($finance)->post('/hq/payouts')->assertRedirect();
    $out = Payout::query()->firstOrFail();
    $this->actingAs(staff())->post("/hq/payouts/{$out->id}/approve")->assertSessionHasNoErrors();
    $this->actingAs($finance)->put("/hq/payouts/{$out->id}/paid", ['on' => now()->toDateString()])->assertSessionHasNoErrors();
    giveBack(1000000, 'All back');
    $last = Commission::query()->latest('id')->firstOrFail();
    expect($last->amount_cents)->toBe(-80000)->and($last->status)->toBe('approved')->and(Commission::query()->oldest('id')->value('status'))->toBe('paid');
    $this->get('/hq/payouts')->assertInertia(fn (Assert $a) => $a->where('people.0.amount', -800)->where('people.0.stop', 'A refund is being taken off first.'));
    expect(PayoutItem::query()->value('status'))->toBe('paid')->and($p->refresh()->name)->toBe('Nomsa Khumalo');
});

test('a new rate never touches money that already came in', function () {
    referred(ally(), $l = client());
    $i = owed($l, 20000);
    paid($i, 10000);
    $this->travel(2)->days();
    app(Settings::class)->change('affiliate.rate', 5, now(), 'New year', staff());
    $this->travel(1)->days();
    paid($i, 10000);
    expect(amounts())->toBe([800, 500]);
});

test('more work from the same client counts for the agreed months only', function () {
    referred(ally(), $l = client());
    paid(owed($l, 10000, proposal: null));
    $more = Lead::create(['reference' => 'L-900001', 'person_id' => $l->person_id, 'company_id' => $l->company_id, 'service_id' => $l->service_id, 'stage_at' => now()]);
    $this->travel(5)->months();
    paid(owed($more, 10000));
    $this->travel(2)->months();
    paid(owed($more, 10000));
    // The first engagement keeps earning, however late its last payment is.
    paid(owed($l, 1000));
    expect(amounts())->toBe([800, 800, 80]);
});

test('approval waits for the time, the check and the two answers', function () {
    $r = referred(ally(), $l = client(), ['review' => 'review', 'flags' => ['Same phone number'], 'declaration' => null]);
    paid(owed($l, 10000));
    $id = Commission::query()->value('id');
    $this->actingAs($finance = staff('finance'))->post('/hq/commissions/approve', ['ids' => [$id]]);
    expect(Commission::query()->value('status'))->toBe('waiting');
    ready();
    $this->post('/hq/commissions/approve', ['ids' => [$id]])->assertSessionHasErrors('approve');
    $r->update(['review' => 'allowed']);
    $this->post('/hq/commissions/approve', ['ids' => [$id]])->assertSessionHasErrors('approve');
    $r->update(['declaration' => ['works_there' => false, 'public_sector' => false]]);
    $this->put("/hq/commissions/{$id}", ['hold' => true])->assertSessionHasErrors('reason');
    $this->put("/hq/commissions/{$id}", ['hold' => true, 'reason' => 'Checking']);
    $this->post('/hq/commissions/approve', ['ids' => [$id]])->assertSessionHasErrors('approve');
    $this->put("/hq/commissions/{$id}", ['hold' => false]);
    $this->post('/hq/commissions/approve', ['ids' => [$id]])->assertSessionHasNoErrors();
    expect(Commission::query()->firstOrFail()->approved_by)->toBe($finance->name);
});

test('refusing a referral cancels what is not paid yet', function () {
    $r = referred(ally(), $l = client(), ['review' => 'review', 'flags' => ['Same company']]);
    paid(owed($l, 10000));
    $this->actingAs(staff())->put("/hq/referrals/{$r->id}", ['yes' => false, 'note' => 'Same owner'])->assertSessionHasNoErrors();
    expect(Commission::query()->value('status'))->toBe('cancelled');
});

test('a missed payment notice is found again', function () {
    referred(ally(), $l = client());
    paid(owed($l, 10000));
    DB::statement('alter table commissions disable trigger commissions_locked');
    DB::table('commissions')->delete();
    DB::table('commission_runs')->delete();
    DB::statement('alter table commissions enable trigger commissions_locked');
    $this->artisan('commissions:daily');
    expect(amounts())->toBe([800]);
});

test('the person who prepared a payout can never approve it', function () {
    approved();
    $admin = staff();
    $this->actingAs($admin)->post('/hq/payouts')->assertRedirect();
    $p = Payout::query()->firstOrFail();
    $this->post("/hq/payouts/{$p->id}/approve")->assertSessionHasErrors('payout');
    expect(fn () => DB::transaction(fn () => DB::table('payouts')->update(['approved_by' => $admin->id])))->toThrow(QueryException::class);
    $this->actingAs(staff('finance'))->post("/hq/payouts/{$p->id}/approve")->assertForbidden();
    $this->actingAs(staff())->post("/hq/payouts/{$p->id}/approve")->assertSessionHasNoErrors();
    expect($p->refresh()->status)->toBe('approved');
});

test('a payout goes from file to statement, with tax held back', function () {
    $person = approved(['withhold' => 25, 'legal_name' => '=Nomsa', 'account' => '0612345678']);
    $finance = staff('finance');
    $this->actingAs($finance)->post('/hq/payouts');
    $p = Payout::query()->firstOrFail();
    $i = $p->items()->firstOrFail();
    expect($i->gross_cents)->toBe(80000)->and($i->tax_cents)->toBe(20000)->and($i->net_cents)->toBe(60000);
    $this->get("/hq/payouts/{$p->id}/bank-file")->assertStatus(409);
    $this->actingAs(staff())->post("/hq/payouts/{$p->id}/approve");
    $csv = $this->actingAs($finance)->get("/hq/payouts/{$p->id}/bank-file")->assertOk()->streamedContent();
    expect($csv)->toContain("'=Nomsa", '250655', '0612345678', '600.00', $i->statement)->and(AuditEntry::query()->where('action', 'downloaded')->exists())->toBeTrue();
    $this->post("/hq/payouts/{$p->id}/cancel", ['reason' => 'Oops'])->assertSessionHasErrors('payout');
    $this->put("/hq/payouts/{$p->id}/items/{$i->id}", ['paid' => true, 'on' => now()->toDateString()])->assertSessionHasNoErrors();
    expect($p->refresh()->status)->toBe('done')->and(Commission::query()->value('status'))->toBe('paid');
    $u = User::factory()->role('affiliate')->create(['email' => $person->email]);
    $this->actingAs($u)->get("/portal/statements/{$i->id}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs(User::factory()->role('affiliate')->create())->get("/portal/statements/{$i->id}")->assertNotFound();
    $html = view('pdf.statement', ['i' => $i->refresh(), 'legal' => 'X', 'address' => '', 'email' => '', 'brand' => 'X'])->render();
    expect($html)->toContain('R800.00', '-R200.00', 'R600.00', 'ending 5678')->not->toContain('0612345678');
});

test('a failed payment goes back to the balance', function () {
    approved();
    $this->actingAs($f = staff('finance'))->post('/hq/payouts');
    $p = Payout::query()->firstOrFail();
    $this->actingAs(staff())->post("/hq/payouts/{$p->id}/approve");
    $i = $p->items()->firstOrFail();
    $this->actingAs($f)->put("/hq/payouts/{$p->id}/items/{$i->id}", ['paid' => false])->assertSessionHasErrors('problem');
    $this->put("/hq/payouts/{$p->id}/items/{$i->id}", ['paid' => false, 'problem' => 'Account closed']);
    expect(Commission::query()->firstOrFail()->only(['status', 'payout_item_id']))->toBe(['status' => 'approved', 'payout_item_id' => null])->and($p->refresh()->status)->toBe('done');
    $this->post('/hq/payouts')->assertRedirect();
    expect(Payout::query()->count())->toBe(2);
});

test('a payout is not approved when the bank details changed after it was prepared', function () {
    approved();
    $this->actingAs(staff('finance'))->post('/hq/payouts');
    Payee::query()->firstOrFail()->update(['account' => '999999999']);
    $p = Payout::query()->firstOrFail();
    $this->actingAs(staff())->post("/hq/payouts/{$p->id}/approve")->assertSessionHasErrors('payout');
    $this->post("/hq/payouts/{$p->id}/cancel", ['reason' => 'Changed account'])->assertSessionHasNoErrors();
    expect(Commission::query()->value('payout_item_id'))->toBeNull();
});

test('small amounts carry over and bank details are asked for only when they are needed', function () {
    $p = ally();
    referred($p, $l = client());
    paid(owed($l, 2000));
    ready();
    $this->actingAs(staff('finance'))->post('/hq/commissions/approve', ['ids' => [Commission::query()->value('id')]]);
    $this->post('/hq/payouts')->assertSessionHasErrors('prepare');
    $this->get('/hq/payouts')->assertInertia(fn (Assert $a) => $a->where('people.0.stop', 'Below the smallest payout. It carries over.'));
    $u = User::factory()->role('affiliate')->create(['email' => $p->email]);
    $form = ['password' => 'password', 'kind' => 'person', 'legal_name' => 'Nomsa Khumalo', 'bank' => 'Example Bank', 'branch' => '250 655', 'account' => '62 1234 5678', 'account_type' => 'Savings', 'mine' => true];
    $this->actingAs($u)->get('/portal/earnings')->assertInertia(fn (Assert $a) => $a->where('qualifies', false)->where('sums.approved', 160)->where('lines.0.formula', 'R2,000.00 × 8% = R160.00'));
    $this->post('/portal/earnings/bank', $form)->assertStatus(409);
    paid(owed($l, 2000));
    ready();
    $this->actingAs(staff('finance'))->post('/hq/commissions/approve', ['ids' => [Commission::query()->max('id')]]);
    $this->actingAs($u)->post('/portal/earnings/bank', [...$form, 'password' => 'wrong'])->assertSessionHasErrors('password');
    $this->post('/portal/earnings/bank', $form)->assertSessionHasNoErrors();
    $raw = (array) DB::table('payees')->first();
    expect(json_encode($raw))->not->toContain('6212345678', 'Nomsa')->and(Payee::query()->firstOrFail()->account)->toBe('6212345678');
    $this->get('/portal/earnings')->assertInertia(fn (Assert $a) => $a->where('payee.last4', '5678')->missing('payee.account'));
    $this->actingAs(staff('finance'))->get('/hq/payouts')->assertInertia(fn (Assert $a) => $a->where('people.0.stop', 'Their bank details must be checked.')->missing('details.0.account'));
});

test('bank details need two-step sign-in, and every change is checked again', function () {
    $p = approved();
    $form = ['password' => 'password', 'kind' => 'person', 'legal_name' => 'Nomsa', 'bank' => 'Other Bank', 'branch' => '470010', 'account' => '11112222', 'account_type' => 'Savings', 'mine' => true];
    $u = User::factory()->role('affiliate')->create(['email' => $p->email, 'two_factor_confirmed_at' => null]);
    $this->actingAs($u)->post('/portal/earnings/bank', $form)->assertSessionHasErrors('account');
    $u->forceFill(['two_factor_confirmed_at' => now()])->save();
    $this->actingAs($u->refresh())->post('/portal/earnings/bank', $form)->assertSessionHasNoErrors();
    expect(Payee::query()->value('status'))->toBe('new');
    Mail::assertQueued(PortalMail::class, fn ($m) => str_contains($m->line, 'bank details were changed'));
});

test('two people with the same account are seen', function () {
    bank(ally(), ['account' => '0012345678', 'status' => 'new']);
    $b = bank(ally('Other Person', 'other@example.org'), ['account' => '12345678', 'status' => 'new']);
    $this->actingAs(staff('finance'))->get('/hq/payouts')->assertInertia(fn (Assert $a) => $a->where('details.0.shared', true));
    $this->put("/hq/payees/{$b->id}", ['ok' => true, 'withhold' => 0])->assertSessionHasErrors('note');
    $this->put("/hq/payees/{$b->id}", ['ok' => true])->assertSessionHasErrors('withhold');
    $this->put("/hq/payees/{$b->id}", ['ok' => true, 'withhold' => 0, 'note' => 'Married, one account'])->assertSessionHasNoErrors();
});

test('a question about a line gets an answer, and only from the right people', function () {
    $p = ally();
    referred($p, $l = client());
    paid(owed($l, 10000));
    $id = Commission::query()->value('id');
    $u = User::factory()->role('affiliate')->create(['email' => $p->email]);
    $this->actingAs(User::factory()->role('affiliate')->create())->post("/portal/earnings/{$id}", ['body' => 'Mine?'])->assertNotFound();
    $this->actingAs($u)->post("/portal/earnings/{$id}", ['body' => 'Why not more?'])->assertSessionHasNoErrors();
    $this->actingAs(staff('finance'))->get('/hq/commissions?show=asked')->assertInertia(fn (Assert $a) => $a->where('asked', 1)->has('lines.data', 1));
    $this->post("/hq/commissions/{$id}/notes", ['body' => 'VAT does not count.']);
    $this->get('/hq/commissions?show=asked')->assertInertia(fn (Assert $a) => $a->where('asked', 0));
    $this->actingAs($u)->get('/portal/earnings')->assertInertia(fn (Assert $a) => $a->where('lines.0.notes.1.body', 'VAT does not count.')->where('lines.0.reference', Referral::query()->value('reference')))->assertDontSee('Thabo')->assertDontSee('Nkosi');
});

test('amounts, deletions and paid lines are protected by the database', function () {
    approved();
    foreach (['update commissions set amount_cents = 1', 'update commissions set rate = 50', 'delete from commissions'] as $sql) {
        expect(fn () => DB::transaction(fn () => DB::statement($sql)))->toThrow(QueryException::class);
    }
    DB::statement("update commissions set status = 'paid'");
    expect(fn () => DB::transaction(fn () => DB::statement("update commissions set status = 'approved'")))->toThrow(QueryException::class);
});

test('a passed-on cost in a proposal is shared over its stages', function () {
    expect(Sums::passed([['qty' => 2, 'each' => 50000, 'cost' => true], ['qty' => 1, 'each' => 900000]], 10))->toBe(90000);
});

test('an agent gets in only after checks, contract, training and approval', function () {
    $this->post('/agents/apply', $f = ['name' => 'Lerato Molefe', 'email' => 'lerato@molefe.example', 'phone' => '082 123 4567', 'area' => 'Tshwane', 'about' => 'I know many builders in Tshwane.', 'agree' => true])->assertSessionHasNoErrors();
    $this->post('/agents/apply', $f)->assertSessionHasNoErrors();
    $a = Agent::query()->sole();
    $this->actingAs(staff('sales'))->post("/hq/agents/{$a->id}/train")->assertForbidden();
    $admin = staff();
    $this->actingAs($admin)->post("/hq/agents/{$a->id}/train")->assertSessionHasErrors('step');
    $this->post("/hq/agents/{$a->id}/checks", ['note' => 'Saw the ID card and two references', 'sure' => true])->assertSessionHasNoErrors();
    $this->post("/hq/agents/{$a->id}/contract", ['on' => now()->toDateString(), 'file' => UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer<<>>\n%%EOF")])->assertSessionHasNoErrors();
    $this->post("/hq/agents/{$a->id}/train")->assertSessionHasNoErrors();
    $url = '';
    Mail::assertQueued(InvitationMail::class, function ($m) use (&$url) {
        $url = $m->url;

        return str_contains($m->render(), 'agent training');
    });
    $this->post("/hq/agents/{$a->id}/approve")->assertSessionHasErrors('step');
    auth()->logout();
    $this->post($url, ['name' => 'Lerato Molefe', 'password' => 'four quiet blue doors', 'password_confirmation' => 'four quiet blue doors'])->assertSessionHasNoErrors();
    $u = User::query()->where('email', 'lerato@molefe.example')->firstOrFail();
    expect($a->refresh()->user_id)->toBe($u->id);
    $this->actingAs($u)->get('/portal/agent')->assertRedirect('/two-step');
    $u->forceFill(['two_factor_confirmed_at' => now()])->save();
    $this->actingAs($u->refresh())->get('/portal/agent')->assertInertia(fn (Assert $p) => $p->component('portal/agent-start')->missing('lessons.0.questions.0.answer'));
    $this->post('/portal/agent/leads', [])->assertForbidden();
    foreach (Agent::lessons() as $l) {
        $right = array_column($l['questions'], 'answer');
        $this->post('/portal/agent/lesson', ['lesson' => $l['id'], 'answers' => [($right[0] + 1) % 3, $right[1]]])->assertSessionHasErrors('answers.0');
        $this->post('/portal/agent/lesson', ['lesson' => $l['id'], 'answers' => $right])->assertSessionHasNoErrors();
    }
    $this->actingAs($admin)->post("/hq/agents/{$a->id}/approve")->assertSessionHasNoErrors();
    $this->actingAs($u)->get('/portal/agent')->assertInertia(fn (Assert $p) => $p->component('portal/agent'));
});

test('agents add their own leads with permission, and see nobody else’s', function () {
    $a = seller();
    $b = seller('Other Agent', 'other@agent.example');
    $f = ['name' => 'Anele Zulu', 'company' => 'Zulu Transport', 'phone' => '083 222 3344', 'note' => 'Fuel costs', 'permission' => 'agreed', 'told' => true, 'own' => true];
    $this->actingAs($a->user)->post('/portal/agent/leads', [...$f, 'told' => false])->assertSessionHasErrors('told');
    $this->post('/portal/agent/leads', $f)->assertSessionHasNoErrors()->assertRedirect();
    $l = Lead::query()->where('agent_id', $a->id)->sole();
    expect($l->agent_how)->toBe('found')->and($l->activities()->where('kind', 'note')->value('body'))->toContain('agreed to be contacted');
    $this->post("/portal/agent/leads/{$l->id}/log", ['kind' => 'call', 'body' => 'Spoke for ten minutes', 'next' => 'Send the check', 'next_on' => now()->addDay()->toDateString()])->assertSessionHasNoErrors();
    expect($l->refresh()->stage)->toBe('contacted');
    $this->actingAs(staff('sales'))->post("/hq/leads/{$l->id}/log", ['kind' => 'note', 'body' => 'Private team note']);
    $this->actingAs($a->user)->get("/portal/agent/leads/{$l->id}")->assertOk()->assertSee('Spoke for ten minutes')->assertDontSee('Private team note');
    $this->put("/portal/agent/leads/{$l->id}/stage", ['stage' => 'won'])->assertSessionHasErrors('stage');
    $this->put("/portal/agent/leads/{$l->id}/stage", ['stage' => 'meeting'])->assertSessionHasNoErrors();
    $this->post("/portal/agent/leads/{$l->id}/proposal", ['body' => 'Fuel, R50k, the owner decides'])->assertSessionHasNoErrors();
    $this->get('/portal/agent')->assertInertia(fn (Assert $p) => $p->where('leads.0.next.body', 'Send the check'));
    $this->get('/hq/leads')->assertForbidden();
    foreach (['get' => '', 'post' => '/log', 'put' => '/stage'] as $m => $end) {
        $this->actingAs($b->user)->{$m}("/portal/agent/leads/{$l->id}{$end}", ['kind' => 'call', 'body' => 'x', 'stage' => 'new'])->assertNotFound();
    }
});

test('a company we know goes to HQ, and HQ decides who keeps it', function () {
    $a = seller();
    $l = client('Zulu Transport (Pty) Ltd');
    $f = ['name' => 'Anele Zulu', 'company' => 'zulu transport', 'phone' => '083 222 3344', 'note' => 'Fuel costs', 'permission' => 'agreed', 'told' => true, 'own' => true];
    $this->actingAs($a->user)->post('/portal/agent/leads', $f)->assertSessionHasNoErrors();
    expect(Lead::query()->count())->toBe(1);
    $this->get('/portal/agent')->assertInertia(fn (Assert $p) => $p->where('claims.0.status', 'open'))->assertDontSee('Thabo');
    $c = Claim::query()->sole();
    $this->actingAs(staff('sales'))->put("/hq/agent-claims/{$c->id}", ['yes' => true, 'how' => 'found', 'note' => 'x'])->assertForbidden();
    $this->actingAs(staff())->get('/hq/agents')->assertInertia(fn (Assert $p) => $p->where('claims.0.lead.id', $l->id));
    $this->put("/hq/agent-claims/{$c->id}", ['yes' => true, 'how' => 'given', 'note' => 'We met them first'])->assertSessionHasNoErrors();
    expect($l->refresh()->agent_id)->toBe($a->id)->and($l->agent_how)->toBe('given');
    $this->put("/hq/agent-claims/{$c->id}", ['yes' => false, 'note' => 'again'])->assertSessionHasErrors('note');
});

test('suspending an agent closes access at once and moves the open leads', function () {
    $a = seller();
    $b = seller('Other Agent', 'other@agent.example');
    $l = client(lead: ['agent_id' => $a->id, 'agent_how' => 'found']);
    paid(owed($l, 10000));
    $this->actingAs(staff())->post("/hq/agents/{$a->id}/suspend", ['reason' => 'Contract ended', 'to' => $b->id])->assertSessionHasNoErrors();
    expect($l->refresh()->agent_id)->toBe($b->id)->and($l->agent_how)->toBe('given');
    $this->actingAs($a->user)->get("/portal/agent/leads/{$l->id}")->assertForbidden();
    $this->get('/portal/agent')->assertInertia(fn (Assert $p) => $p->component('portal/agent-start')->where('reason', 'Contract ended'));
    // What was earned stays theirs and stays visible.
    $this->get('/portal/earnings')->assertInertia(fn (Assert $p) => $p->where('sums.waiting', 1200));
    expect(AuditEntry::query()->where('action', 'suspended')->exists())->toBeTrue();
});

test('someone with earnings is never lost in a merge', function () {
    $p = approved();
    $other = Person::create(['name' => 'Nomsa K', 'email' => 'n@khumalo.example']);
    $this->actingAs(staff())->post('/hq/duplicates/merge', ['type' => 'person', 'keep' => $other->id, 'gone' => $p->id]);
    expect($p->refresh()->merged_into_id)->toBeNull();
});
