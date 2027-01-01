<?php

use App\Modules\Audit\AuditEntry;
use App\Modules\Billing\BillingMail;
use App\Modules\Billing\Events\MoneyCleared;
use App\Modules\Billing\Events\MoneyReturned;
use App\Modules\Billing\Ledger;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Billing\Models\ProposalTemplate;
use App\Modules\Billing\Paystack;
use App\Modules\Billing\StaffNotice;
use App\Modules\Billing\Sums;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Crm\Models\Lead;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Integrations\Connection;
use App\Modules\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 09:00', 'Africa/Johannesburg'));
    Mail::fake();
    Storage::fake('local');
    Http::preventStrayRequests();
    $this->artisan('site:install');
});

function ours(array $more = []): void
{
    $by = staff();
    foreach (['billing.legal_name' => 'Example Advice (Pty) Ltd', 'billing.address' => "1 Example Road\nPretoria", 'billing.bank' => "Example Bank\nAccount 000 000 000", ...$more] as $k => $v) {
        app(Settings::class)->change($k, $v, now()->subDay(), null, $by);
    }
}

function bid(array $content = [], array $more = []): Proposal
{
    $e = Enquiry::create(['reference' => 'E-'.fake()->unique()->numerify('######'), 'name' => 'Nomsa Khumalo', 'email' => 'nomsa@khumalocivils.co.za', 'company' => 'Khumalo Civils', 'message' => 'Cash is short.', 'source' => [], 'may_market' => false, 'consent_text' => '']);
    $lead = Lead::query()->findOrFail($e->lead_id);
    $lead->update(['service_id' => Service::query()->firstOrFail()->id]);
    test()->actingAs(staff())->post("/hq/leads/{$lead->id}/proposals")->assertRedirect();
    $p = Proposal::query()->latest('id')->firstOrFail();
    test()->put("/hq/proposals/{$p->id}", form($p, $content, $more))->assertSessionHasNoErrors();

    return $p->refresh();
}

function form(Proposal $p, array $content = [], array $more = []): array
{
    return ['title' => $p->title, 'revision' => $p->revision, 'discount' => 0, 'valid_days' => 14, 'terms' => $p->terms, 'content' => [...$p->content, 'lines' => [['text' => 'The work', 'qty' => 1, 'each' => 100000]], ...$content], ...$more];
}

/** Approves, sends and returns the proposal. */
function out(Proposal $p): Proposal
{
    test()->post("/hq/proposals/{$p->id}/send")->assertSessionHasNoErrors();
    if ($p->refresh()->status === 'review') {
        test()->post("/hq/proposals/{$p->id}/decide", ['yes' => true, 'revision' => $p->revision])->assertSessionHasNoErrors();
        test()->post("/hq/proposals/{$p->id}/send")->assertSessionHasNoErrors();
    }

    return $p->refresh();
}

function sign(Proposal $p, array $more = [])
{
    return test()->post("/proposals/{$p->token}/accept", ['name' => 'Nomsa Khumalo', 'role' => 'Owner', 'agree' => true, 'hash' => $p->fingerprint(), ...$more]);
}

function bill(array $more = []): Invoice
{
    ours($more);
    $p = out(bid());
    sign($p)->assertSessionHasNoErrors();

    return Invoice::query()->whereNotNull('number')->firstOrFail();
}

function paystack(): void
{
    Connection::query()->updateOrCreate(['provider' => 'paystack'], ['status' => 'on', 'credentials' => ['secret_key' => 'sk_test_x', 'public_key' => 'pk_test_x', 'webhook_secret' => 'whsec_abc']]);
}

test('sums are right to the cent', function () {
    // 2 × R25,000 = 50,000. Less 10% = 45,000. VAT 15% = 6,750. Total 51,750.
    expect(Sums::total([['text' => '', 'qty' => 2, 'each' => 2500000]], 10, 15))->toBe(['subtotal' => 5000000, 'discount' => 500000, 'net' => 4500000, 'vat' => 675000, 'total' => 5175000]);
    expect(Sums::split(10000, [33.33, 33.33, 33.34]))->toBe([3333, 3333, 3334])->and(array_sum(Sums::split(9999999, array_fill(0, 7, 100 / 7))))->toBe(9999999)->and(Sums::exact(-2000))->toBe('-R20.00');
});

test('a proposal starts from the lead and adds up', function () {
    ours(['billing.vat_number' => '4000000000']);
    $p = bid([], ['discount' => 10]);
    expect($p->subtotal_cents)->toBe(10000000)->and($p->discount_cents)->toBe(1000000)->and($p->vat_cents)->toBe(1350000)->and($p->total_cents)->toBe(10350000)->and($p->content['scope'])->not->toBeEmpty();
    $this->get("/hq/proposals/{$p->id}")->assertOk()->assertInertia(fn (Assert $a) => $a->where('proposal.cleared', false)->where('proposal.sums.total', 103500)->where('missing', null));
    // Old copies of the page cannot overwrite newer work, and payments must add up.
    $this->put("/hq/proposals/{$p->id}", [...form($p), 'revision' => 1])->assertSessionHasErrors('title');
    $this->put("/hq/proposals/{$p->id}", form($p, ['stages' => [['label' => 'Half', 'percent' => 50, 'when' => 'accept', 'on' => null, 'months' => 1]]]))->assertSessionHasErrors('stages');
});

test('nothing goes out above the limits without approval', function () {
    ours();
    $p = bid();
    $this->actingAs(staff('sales'))->post("/hq/proposals/{$p->id}/send");
    expect($p->refresh()->status)->toBe('review');
    Mail::assertQueued(StaffNotice::class);
    Mail::assertNotQueued(BillingMail::class);
    $this->post("/hq/proposals/{$p->id}/decide", ['yes' => true, 'revision' => $p->revision])->assertForbidden();
    $this->actingAs(staff())->post("/hq/proposals/{$p->id}/decide", ['yes' => false, 'revision' => $p->revision])->assertSessionHasErrors('note');
    $this->post("/hq/proposals/{$p->id}/decide", ['yes' => true, 'revision' => $p->revision]);
    // A change after approval needs approval again.
    $this->put("/hq/proposals/{$p->id}", form($p->refresh(), ['lines' => [['text' => 'Less', 'qty' => 1, 'each' => 10]]]));
    $this->post("/hq/proposals/{$p->id}/send");
    expect($p->refresh()->status)->toBe('review');
});

test('a small proposal on checked terms goes straight out', function () {
    ours(['billing.max_value' => 20000000]);
    ProposalTemplate::query()->update(['terms_checked_by' => 'A Lawyer', 'terms_checked_at' => now()]);
    Service::query()->update(['price_approved_at' => null]);
    $p = bid();
    $this->actingAs(staff('sales'))->post("/hq/proposals/{$p->id}/send")->assertSessionHasNoErrors();
    expect($p->refresh()->status)->toBe('sent')->and($p->lead->stage)->toBe('proposal')->and($p->valid_until?->format('Y-m-d'))->toBe('2027-02-15');
    Mail::assertQueued(BillingMail::class, fn ($m) => $m->kind === 'proposal' && $m->hasTo('nomsa@khumalocivils.co.za'));
});

test('nothing can be sent before our own details are filled in', function () {
    $p = bid();
    $this->post("/hq/proposals/{$p->id}/send")->assertSessionHasErrors('send');
});

test('the client reads, asks and signs exactly what they saw', function () {
    ours();
    $p = out(bid());
    auth()->logout();
    $this->get("/proposals/{$p->token}")->assertOk()->assertInertia(fn (Assert $a) => $a->where('proposal.status', 'sent')->where('meta.index', false)->has('proposal.hash')->missing('proposal.why'));
    expect($p->refresh()->opens)->toBe(1);
    $this->post("/proposals/{$p->token}/comment", ['body' => 'Can we start in March?'])->assertSessionHasNoErrors();
    Mail::assertQueued(StaffNotice::class, fn ($m) => ! str_contains($m->line, 'Nomsa'));
    sign($p, ['agree' => false])->assertSessionHasErrors('agree');
    sign($p, ['hash' => str_repeat('0', 64)])->assertSessionHasErrors('sign');
    expect($p->refresh()->status)->toBe('sent');
    sign($p)->assertSessionHasNoErrors();
    sign($p);
    $p->refresh();
    expect($p->status)->toBe('accepted')->and($p->signature['name'])->toBe('Nomsa Khumalo')->and($p->signed_hash)->toBe($p->fingerprint())->and($p->lead->stage)->toBe('won')->and(Invoice::query()->count())->toBe(2);
    Storage::disk('local')->assertExists($p->signed_path);
    $copy = $this->get("/proposals/{$p->token}/copy.pdf")->assertOk()->getContent();
    expect($copy)->toBe(Storage::disk('local')->get($p->signed_path))->and(substr($copy, 0, 4))->toBe('%PDF');
    // The deposit went out. The final part waits.
    $deposit = Invoice::query()->where('kind', 'deposit')->firstOrFail();
    expect($deposit->number)->toBe('INV-00001')->and($deposit->total_cents)->toBe(5000000)->and($deposit->due_on?->format('Y-m-d'))->toBe('2027-02-08')->and(Invoice::query()->where('kind', 'final')->value('number'))->toBeNull();
    Mail::assertQueued(BillingMail::class, fn ($m) => $m->kind === 'signed');
    Mail::assertQueued(BillingMail::class, fn ($m) => $m->kind === 'invoice');
});

test('a proposal that changed, ran out or was declined cannot be signed', function () {
    ours();
    $p = out(bid());
    $this->post("/hq/proposals/{$p->id}/reopen");
    sign($p)->assertSessionHasErrors('sign');
    $this->get("/proposals/{$p->token}")->assertInertia(fn (Assert $a) => $a->where('proposal.status', 'changing')->missing('proposal.sums')->missing('proposal.content'));
    $this->get("/proposals/{$p->token}/copy.pdf")->assertNotFound();
    $p = out($p->refresh());
    $this->travel(20)->days();
    sign($p)->assertSessionHasErrors('sign');
    $this->artisan('billing:daily');
    expect($p->refresh()->status)->toBe('expired');
    $p = out(bid());
    $this->post("/proposals/{$p->token}/decline", ['reason' => 'Too soon']);
    sign($p)->assertSessionHasErrors('sign');
    expect($p->refresh()->declined_reason)->toBe('Too soon');
});

test('signed papers, sent invoices and received money cannot be changed, even in the database', function () {
    $i = bill();
    $p = app(Ledger::class)->record($i, 'bank', 1000, now(), null);
    app(Ledger::class)->credit($i, 'credit', 100, 'Small error');
    foreach (["update proposals set terms = 'x'", 'delete from proposals', "update invoices set total_cents = 1 where id = {$i->id}", "delete from invoices where id = {$i->id}", "update payments set amount_cents = 1 where id = {$p->id}", "delete from payments where id = {$p->id}", 'update credit_notes set amount_cents = 1', 'delete from credit_notes'] as $sql) {
        expect(fn () => DB::transaction(fn () => DB::statement($sql)))->toThrow(QueryException::class);
    }
});

test('invoices carry the right name, VAT and number, and keep old details', function () {
    $i = bill(['billing.vat_number' => '4000000000']);
    expect($i->net_cents)->toBe(5000000)->and($i->vat_cents)->toBe(750000)->and($i->seller['vat'])->toBe('4000000000');
    $html = view('pdf.invoice', ['i' => $i->load(['payments', 'credits'])])->render();
    expect($html)->toContain('Tax invoice', 'VAT number 4000000000', 'Example Advice (Pty) Ltd', 'INV-00001', 'R57,500.00');
    app(Settings::class)->change('billing.legal_name', 'New Name (Pty) Ltd', now(), null, staff());
    expect($i->refresh()->seller['legal'])->toBe('Example Advice (Pty) Ltd');
    $last = Invoice::query()->whereNull('number')->firstOrFail();
    $this->post("/hq/invoices/{$last->id}/issue");
    $this->post("/hq/invoices/{$last->id}/issue");
    expect($last->refresh()->number)->toBe('INV-00002')->and($last->seller['legal'])->toBe('New Name (Pty) Ltd');
    $this->get("/hq/invoices/{$last->id}/copy")->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

test('without a VAT number there is no VAT and no tax invoice', function () {
    $i = bill();
    expect($i->vat_cents)->toBe(0)->and(view('pdf.invoice', ['i' => $i->load(['payments', 'credits'])])->render())->not->toContain('Tax invoice')->not->toContain('VAT');
});

test('monthly payments add up and go out on their day', function () {
    ours();
    $p = out(bid(['lines' => [['text' => 'Retainer', 'qty' => 1, 'each' => 1000]], 'stages' => [['label' => 'Retainer', 'percent' => 100, 'when' => 'monthly', 'on' => null, 'months' => 3]]]));
    sign($p);
    expect((int) Invoice::query()->sum('total_cents'))->toBe(100000)->and(Invoice::query()->whereNotNull('number')->count())->toBe(1);
    $this->travelTo(CarbonImmutable::parse('2027-03-01 06:10', 'Africa/Johannesburg'));
    $this->artisan('billing:daily');
    expect(Invoice::query()->whereNotNull('number')->count())->toBe(2);
});

test('online money counts once, and only when Paystack confirms it', function () {
    Event::fake([MoneyCleared::class]);
    $i = bill();
    paystack();
    Http::fake(['api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/abc']])]);
    $this->post("/invoices/{$i->token}/pay")->assertRedirect('https://checkout.paystack.com/abc');
    $p = Payment::query()->firstOrFail();
    Http::assertSent(fn ($r) => $r['amount'] === 5000000 && $r['currency'] === 'ZAR' && $r['reference'] === $p->reference);
    Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => ['status' => 'success', 'reference' => $p->reference, 'amount' => 5000000, 'currency' => 'ZAR']])]);
    $body = json_encode(['event' => 'charge.success', 'data' => ['reference' => $p->reference]]);
    $send = fn (array $h) => $this->call('POST', '/webhooks/paystack', server: ['CONTENT_TYPE' => 'application/json', ...$h], content: $body);
    $send(['HTTP_X_PAYSTACK_SIGNATURE' => 'wrong'])->assertUnauthorized();
    expect($i->refresh()->state)->toBe('issued');
    $send(['HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, 'sk_test_x')])->assertOk();
    $t = now()->getTimestamp();
    $send(['HTTP_PAYSTACK_SIGNATURE' => "t={$t},v1=whk_1:".hash_hmac('sha512', "{$t}.{$body}", 'whsec_abc')])->assertOk();
    $this->get("/invoices/{$i->token}/back?reference={$p->reference}")->assertRedirect("/invoices/{$i->token}");
    expect($i->refresh()->state)->toBe('paid')->and($i->balance_cents)->toBe(0)->and(app(Ledger::class)->received($i))->toBe(5000000)->and(DB::table('accounting_entries')->where('type', 'payment')->count())->toBe(1);
    Event::assertDispatchedTimes(MoneyCleared::class, 1);
    $this->post("/invoices/{$i->token}/pay")->assertSessionHasErrors('pay');
});

test('an old notice is refused', function () {
    paystack();
    $t = now()->subMinutes(10)->getTimestamp();
    expect(app(Paystack::class)->genuine('{}', "t={$t},v1=whk_1:".hash_hmac('sha512', "{$t}.{}", 'whsec_abc'), null))->toBeFalse()->and(app(Paystack::class)->genuine('{}', null, null))->toBeFalse();
});

test('a different amount is never counted by itself', function () {
    $i = bill();
    paystack();
    $p = Payment::create(['invoice_id' => $i->id, 'method' => 'card', 'amount_cents' => 5000000, 'reference' => 'INV-00001-X']);
    Http::fake(['*' => Http::response(['data' => ['status' => 'success', 'reference' => 'INV-00001-X', 'amount' => 100, 'currency' => 'ZAR']])]);
    expect(app(Paystack::class)->confirm('INV-00001-X', app(Ledger::class)))->toBe('check')->and($i->refresh()->state)->toBe('issued')->and($p->refresh()->status)->toBe('check');
    $this->get('/hq')->assertInertia(fn (Assert $a) => $a->where('needs.0.href', "/hq/invoices/{$i->id}"));
});

test('a page that is not Paystack is never opened', function () {
    $i = bill();
    paystack();
    Http::fake(['*' => Http::response(['data' => ['authorization_url' => 'https://evil.example/pay']])]);
    $this->post("/invoices/{$i->token}/pay")->assertSessionHasErrors('pay');
});

test('a proof waits for a person to check the bank', function () {
    Event::fake([MoneyCleared::class]);
    $i = bill();
    auth()->logout();
    $this->post("/invoices/{$i->token}/proof", ['file' => UploadedFile::fake()->create('x.exe', 10), 'amount' => 50000])->assertSessionHasErrors('file');
    $this->post("/invoices/{$i->token}/proof", ['file' => UploadedFile::fake()->createWithContent('proof.pdf', "%PDF-1.4\n%%EOF"), 'amount' => '20000.50'])->assertSessionHasNoErrors();
    $p = Payment::query()->firstOrFail();
    expect($i->refresh()->state)->toBe('issued')->and($p->status)->toBe('proof');
    Event::assertNotDispatched(MoneyCleared::class);
    $this->get("/hq/payments/{$p->id}/proof")->assertRedirect();
    $this->actingAs(staff('sales'))->put("/hq/payments/{$p->id}", ['yes' => true, 'amount' => 20000, 'on' => '2027-02-01'])->assertForbidden();
    $this->actingAs(staff('finance'))->get("/hq/payments/{$p->id}/proof")->assertOk();
    $this->put("/hq/payments/{$p->id}", ['yes' => true, 'amount' => 20000, 'on' => '2027-02-01'])->assertSessionHasNoErrors();
    $this->put("/hq/payments/{$p->id}", ['yes' => true, 'amount' => 20000, 'on' => '2027-02-01'])->assertSessionHasErrors('amount');
    expect($i->refresh()->state)->toBe('part')->and($i->balance_cents)->toBe(3000000);
    Event::assertDispatchedTimes(MoneyCleared::class, 1);
    Mail::assertQueued(BillingMail::class, fn ($m) => $m->kind === 'receipt');
});

test('refunds, credit notes and write-offs stay inside what is possible', function () {
    Event::fake([MoneyReturned::class]);
    $i = bill();
    $this->actingAs(staff('finance'))->post("/hq/invoices/{$i->id}/pay", ['amount' => 30000, 'on' => '2027-02-01', 'method' => 'bank']);
    $back = ['on' => '2027-02-01', 'method' => 'bank', 'reason' => 'Agreed'];
    $this->post("/hq/invoices/{$i->id}/refund", [...$back, 'amount' => 30001])->assertSessionHasErrors('amount');
    $this->post("/hq/invoices/{$i->id}/refund", [...$back, 'amount' => 10000])->assertSessionHasNoErrors();
    expect($i->refresh()->balance_cents)->toBe(3000000);
    $this->post("/hq/invoices/{$i->id}/credit", ['kind' => 'writeoff', 'amount' => 30001, 'reason' => 'Closed'])->assertSessionHasErrors('amount');
    $this->post("/hq/invoices/{$i->id}/credit", ['kind' => 'writeoff', 'amount' => 30000, 'reason' => 'Closed'])->assertSessionHasNoErrors();
    expect($i->refresh()->state)->toBe('paid')->and($i->credits()->value('number'))->toBe('CN-00001')->and(AuditEntry::query()->where('action', 'refunded')->where('is_money', true)->exists())->toBeTrue();
    Event::assertDispatchedTimes(MoneyReturned::class, 1);
    $this->delete("/hq/invoices/{$i->id}")->assertSessionHasErrors('invoice');
});

test('overdue invoices show and get one reminder', function () {
    $i = bill();
    $this->post("/hq/invoices/{$i->id}/remind")->assertSessionHasErrors('invoice');
    $this->travel(10)->days();
    $this->get('/hq/invoices?show=overdue')->assertInertia(fn (Assert $a) => $a->where('sums.overdue', 50000)->where('invoices.data.0.state', 'overdue'));
    $this->post("/hq/invoices/{$i->id}/remind")->assertSessionHasNoErrors();
    $this->post("/hq/invoices/{$i->id}/remind")->assertSessionHasErrors('invoice');
    Mail::assertQueued(BillingMail::class, fn ($m) => $m->kind === 'reminder');
});

test('accounting gets every entry once', function () {
    $i = bill(['billing.vat_number' => '4000000000']);
    $this->post("/hq/invoices/{$i->id}/pay", ['amount' => 57500, 'on' => '2027-02-01', 'method' => 'bank']);
    $csv = $this->post('/hq/accounting')->assertOk()->streamedContent();
    expect($csv)->toContain('Invoice,INV-00001', '50000.00,7500.00,57500.00', 'Payment received');
    expect(substr_count($this->post('/hq/accounting')->streamedContent(), "\n"))->toBe(1);
});

test('private pages keep quiet and unsent invoices have no page', function () {
    $i = bill();
    $draft = Invoice::query()->whereNull('number')->firstOrFail();
    $this->get("/invoices/{$draft->token}")->assertNotFound();
    $this->get('/invoices/guess')->assertNotFound();
    $this->get("/invoices/{$i->token}")->assertOk()->assertInertia(fn (Assert $a) => $a->missing('invoice.id')->missing('invoice.billTo.id')->where('online', false));
    $this->actingAs(staff('consultant'))->get('/hq/invoices')->assertForbidden();
    $this->get("/hq/proposals/{$i->proposal_id}")->assertForbidden();
});

test('mails render for every kind', function () {
    $i = bill(['billing.vat_number' => '4000000000']);
    $pay = app(Ledger::class)->record($i, 'bank', 100000, now(), null);
    foreach (['proposal', 'reply', 'signed'] as $k) {
        expect((new BillingMail($k, $i->proposal_id))->render())->toContain('Hi Nomsa');
    }
    foreach (['invoice', 'receipt', 'reminder'] as $k) {
        expect((new BillingMail($k, $i->id, $pay->id))->render())->toContain('INV-00001');
    }
    expect((new BillingMail('receipt', $i->id, $pay->id))->render())->toContain('R1,000.00', 'R56,500.00');
});
