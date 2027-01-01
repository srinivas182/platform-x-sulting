<?php

use App\Modules\Audit\AuditEntry;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Models\Host;
use App\Modules\Catalogue\Models\Sector;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Crm\Keys;
use App\Modules\Crm\LeadAlertMail;
use App\Modules\Crm\LeadScore;
use App\Modules\Crm\Merge;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Crm\WorkingTime;
use App\Modules\Enquiries\Models\Enquiry;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Monday 1 February 2027, 09:00 in South Africa.
    $this->travelTo(CarbonImmutable::parse('2027-02-01 09:00', 'Africa/Johannesburg'));
    Mail::fake();
});

function wrote(array $more = []): Lead
{
    $e = Enquiry::create(['reference' => 'E-'.fake()->unique()->numerify('######'), 'name' => 'Nomsa Khumalo', 'email' => 'nomsa@khumalocivils.co.za', 'company' => 'Khumalo Civils (Pty) Ltd', 'message' => 'Cash is short.', 'source' => ['from' => 'www.linkedin.com'], 'may_market' => false, 'consent_text' => 'Send me tips.', ...$more]);

    return Lead::query()->findOrFail($e->lead_id);
}

test('names and numbers match however they are typed', function () {
    expect(Keys::company('Khumalo Civils (Pty) Ltd'))->toBe('khumalo civils')->and(Keys::company('KHUMALO  CIVILS'))->toBe('khumalo civils')->and(Keys::company('Ltd'))->toBe('ltd')
        ->and(Keys::phone('+27 82 123 4567'))->toBe('0821234567')->and(Keys::phone('082-123-4567'))->toBe('0821234567')->and(Keys::phone('123'))->toBeNull()
        ->and(Keys::domain('a@gmail.com'))->toBeNull()->and(Keys::domain('A@Firm.co.za'))->toBe('firm.co.za');
});

test('a website message becomes one person, one company and one lead', function () {
    $lead = wrote();
    expect($lead->person->name)->toBe('Nomsa Khumalo')->and($lead->company?->name)->toBe('Khumalo Civils (Pty) Ltd')->and($lead->company?->domain)->toBe('khumalocivils.co.za')->and($lead->stage)->toBe('new');
    $again = wrote(['message' => 'Any news?', 'phone' => '082 123 4567']);
    expect($again->id)->toBe($lead->id)->and(Person::query()->count())->toBe(1)->and($lead->person->fresh()->phone)->toBe('082 123 4567')->and(collect($again->score_why)->pluck('label'))->toContain('They came back to us');
});

test('a colleague joins the same company, and a new need is a new lead', function () {
    $this->artisan('site:install');
    $a = wrote(['service_id' => Service::query()->min('id')]);
    $b = wrote(['name' => 'Thabo', 'email' => 'thabo@khumalocivils.co.za', 'company' => null]);
    expect($b->company_id)->toBe($a->company_id)->and($b->id)->not->toBe($a->id);
    expect(wrote(['service_id' => Service::query()->max('id')])->id)->not->toBe($a->id);
});

test('a form never replaces what staff typed', function () {
    $lead = wrote(['phone' => '0821111111']);
    $lead->person->update(['name' => 'Ms N. Khumalo']);
    wrote(['name' => 'nomsa', 'phone' => '0999999999']);
    expect($lead->person->fresh()->only('name', 'phone'))->toBe(['name' => 'Ms N. Khumalo', 'phone' => '0821111111']);
});

test('the score adds up and says why', function () {
    $this->artisan('site:install');
    $lead = wrote(['sector_id' => Sector::query()->min('id'), 'message' => 'Asked us to get in touch.']);
    $lead->company?->update(['size' => '20-99']);
    $u = staff('sales');
    $h = Host::create(['user_id' => $u->id, 'active' => true]);
    Booking::create(['reference' => 'B-1', 'token' => 't', 'host_id' => $h->id, 'enquiry_id' => $lead->enquiries()->value('id'), 'mode' => 'phone', 'language' => 'English', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30)]);
    $lead->refresh();
    // Booked 20 + right size 20 + sector 5 + asked for contact 10 = 55.
    expect($lead->score)->toBe(55)->and(array_sum(array_column($lead->score_why, 'points')))->toBe(55)->and($lead->stage)->toBe('meeting')->and($lead->owner_id)->toBe($u->id);
});

test('government addresses are always public sector', function () {
    $lead = wrote(['email' => 'x@treasury.gov.za', 'company' => 'Treasury']);
    expect($lead->company?->is_public_sector)->toBeTrue();
    $this->actingAs(staff('sales'))->put("/hq/clients/companies/{$lead->company_id}", ['name' => 'Treasury', 'domain' => 'treasury.gov.za', 'is_public_sector' => false]);
    expect($lead->company?->fresh()?->is_public_sector)->toBeTrue();
});

test('moving a lead is recorded, and losing one needs a reason', function () {
    $lead = wrote();
    $this->actingAs(staff('sales'));
    $this->put("/hq/leads/{$lead->id}/stage", ['stage' => 'qualified'])->assertSessionHasNoErrors();
    $this->put("/hq/leads/{$lead->id}/stage", ['stage' => 'lost'])->assertSessionHasErrors('reason');
    Activity::log($lead, 'task', 'Call', ['due_on' => '2027-02-02']);
    $this->put("/hq/leads/{$lead->id}/stage", ['stage' => 'lost', 'reason' => 'Chose another firm'])->assertSessionHasNoErrors();
    expect($lead->fresh()->lost_reason)->toBe('Chose another firm')->and(Activity::query()->where('kind', 'task')->whereNull('done_at')->count())->toBe(0)->and(AuditEntry::query()->where('action', 'lost')->exists())->toBeTrue();
    $this->put("/hq/leads/{$lead->id}/stage", ['stage' => 'contacted']);
    expect($lead->fresh()->lost_reason)->toBeNull();
});

test('a call counts as a reply, moves a new lead on and plans the next step', function () {
    $lead = wrote();
    $u = staff('sales');
    $this->actingAs($u)->post("/hq/leads/{$lead->id}/log", ['kind' => 'note', 'body' => 'Looked them up']);
    expect($lead->fresh()->first_reply_at)->toBeNull();
    $this->post("/hq/leads/{$lead->id}/log", ['kind' => 'call', 'body' => 'Spoke for ten minutes', 'next' => 'Send review outline'])->assertSessionHasErrors('next_on');
    $this->post("/hq/leads/{$lead->id}/log", ['kind' => 'call', 'body' => 'Spoke for ten minutes', 'next' => 'Send review outline', 'next_on' => '2027-02-03'])->assertSessionHasNoErrors();
    $l = $lead->fresh(['next']);
    expect($l?->first_reply_at)->not->toBeNull()->and($l?->stage)->toBe('contacted')->and($l?->owner_id)->toBe($u->id)->and($l?->next?->body)->toBe('Send review outline');
});

test('working time skips nights, weekends and holidays', function () {
    $t = fn (string $x) => CarbonImmutable::parse($x, 'Africa/Johannesburg');
    expect(WorkingTime::minutes($t('2027-02-01 09:00'), $t('2027-02-01 10:30')))->toBe(90)
        ->and(WorkingTime::minutes($t('2027-02-05 16:30'), $t('2027-02-08 08:30')))->toBe(60)
        ->and(WorkingTime::minutes($t('2027-03-25 16:00'), $t('2027-03-30 09:00')))->toBe(120);
});

test('a hot lead alerts the owner after one working hour and administrators after four, once each', function () {
    $boss = staff();
    $seller = staff('sales');
    $lead = wrote();
    $lead->update(['score' => 80, 'owner_id' => $seller->id]);
    $sent = fn (bool $late): int => Mail::queued(LeadAlertMail::class, fn (LeadAlertMail $m): bool => $m->late === $late)->count();
    $this->travel(50)->minutes();
    $this->artisan('leads:alert');
    expect($sent(false))->toBe(0);
    $this->travel(15)->minutes();
    $this->artisan('leads:alert');
    $this->artisan('leads:alert');
    expect($sent(false))->toBe(1);
    Mail::assertQueued(LeadAlertMail::class, fn (LeadAlertMail $m): bool => $m->hasTo($seller->email) && ! str_contains($m->render(), 'Nomsa'));
    $this->travel(3)->hours();
    $this->artisan('leads:alert');
    $this->artisan('leads:alert');
    expect($sent(true))->toBe(1);
    Mail::assertQueued(LeadAlertMail::class, fn (LeadAlertMail $m): bool => $m->late && $m->hasTo($boss->email));
    $other = wrote(['email' => 'z@z.co.za', 'company' => 'Z']);
    $other->update(['score' => 90, 'first_reply_at' => now()]);
    $this->travel(5)->hours();
    $this->artisan('leads:alert');
    expect($sent(false))->toBe(1);
});

test('today shows who is waiting, most urgent first', function () {
    $u = staff('sales');
    $late = wrote(['email' => 'a@a.co.za', 'company' => 'A']);
    $late->update(['owner_id' => $u->id, 'first_reply_at' => now()]);
    Activity::log($late, 'task', 'Send outline', ['due_on' => '2027-01-29']);
    $hot = wrote();
    $hot->update(['score' => 75]);
    $this->actingAs($u)->get('/hq')->assertInertia(fn (Assert $p) => $p->where('needs.0.id', "l{$hot->id}")->where('needs.1.why', 'Late: Send outline')->where('todo', 2));
    $this->actingAs(staff('marketing'))->get('/hq')->assertInertia(fn (Assert $p) => $p->where('needs', [])->where('todo', 0));
});

test('a merge keeps everything, and undoing it puts everything back', function () {
    $a = wrote();
    $b = wrote(['email' => 'nomsa.k@gmail.com', 'phone' => '0821234567', 'company' => null, 'may_market' => true]);
    Activity::log($b, 'note', 'Likes mornings');
    $this->actingAs(staff('sales'))->post('/hq/duplicates/merge', ['type' => 'person', 'keep' => $a->person_id, 'gone' => $b->person_id])->assertSessionHasNoErrors();
    $p = $a->person->fresh();
    expect($p?->leads()->count())->toBe(2)->and($p?->phone)->toBe('0821234567')->and($p?->other_emails)->toBe(['nomsa.k@gmail.com'])->and($p?->may_market)->toBeFalse();
    // The old address still finds the same person.
    expect(wrote(['email' => 'nomsa.k@gmail.com', 'company' => null])->person_id)->toBe($a->person_id);
    $this->get("/hq/clients/people/{$b->person_id}")->assertRedirect("/hq/clients/people/{$a->person_id}");
    $this->get("/hq/clients/people/{$a->person_id}")->assertInertia(fn (Assert $x) => $x->where('timeline', fn ($t): bool => collect($t)->contains('body', 'Likes mornings')));
    $this->post('/hq/duplicates/'.DB::table('crm_merges')->value('id').'/undo')->assertSessionHasNoErrors();
    expect($b->fresh()->person_id)->toBe($b->person_id)->and($a->person->fresh()?->phone)->toBeNull()->and(Person::query()->current()->count())->toBe(2);
    expect(fn () => app(Merge::class)->undo((int) DB::table('crm_merges')->value('id')))->toThrow(ValidationException::class);
});

test('merging companies never loses the public sector flag', function () {
    $a = Company::create(['name' => 'Water Board']);
    $b = Company::create(['name' => 'Water Board Ltd', 'is_public_sector' => true]);
    expect(app(Merge::class)->suspects())->toHaveCount(1);
    app(Merge::class)->join('company', $a->id, $b->id);
    expect($a->fresh()?->is_public_sector)->toBeTrue()->and(app(Merge::class)->suspects())->toBe([]);
});

test('two records marked as different are not asked about again', function () {
    $a = Person::create(['name' => 'A', 'phone' => '0821234567']);
    $b = Person::create(['name' => 'B', 'phone' => '+27821234567']);
    $this->actingAs(staff('sales'));
    expect(app(Merge::class)->suspects()[0]['reason'])->toBe('Same phone number');
    $this->post('/hq/duplicates/different', ['type' => 'person', 'a' => $b->id, 'b' => $a->id]);
    expect(app(Merge::class)->suspects())->toBe([]);
});

test('only the person can agree to marketing', function () {
    $lead = wrote(['may_market' => true]);
    $p = $lead->person->fresh();
    expect($p?->may_market)->toBeTrue()->and($p?->permission_note)->toContain('1 February 2027');
    $this->actingAs(staff('sales'))->put("/hq/clients/people/{$p?->id}", ['name' => 'Nomsa', 'email' => 'new@khumalocivils.co.za']);
    expect($p?->fresh()?->may_market)->toBeFalse();
    $this->put("/hq/clients/people/{$p?->id}", ['name' => 'Nomsa', 'email' => 'new@khumalocivils.co.za', 'may_market' => true]);
    expect($p?->fresh()?->may_market)->toBeFalse();
});

test('an import is checked first, adds only good rows and gives nobody marketing', function () {
    wrote();
    $csv = "\xEF\xBB\xBFName;Email;Mobile;Company\nNomsa;nomsa@khumalocivils.co.za;;\nSipho Dube;sipho@dube.co.za;0831234567;Dube Steel\nNo Contact;;;\nBad;not-an-email;;\nSipho Again;sipho@dube.co.za;;\n";
    $this->actingAs(staff())->post('/hq/transfer/preview', ['file' => UploadedFile::fake()->createWithContent('a.csv', $csv)])->assertSessionHas('preview', fn (array $p): bool => $p['good'] === 1 && $p['old'] === 1 && $p['badCount'] === 3);
    expect(Person::query()->count())->toBe(1);
    $this->post('/hq/transfer/import', ['basis' => 'short', 'sure' => true])->assertSessionHasErrors('basis');
    $this->post('/hq/transfer/import', ['basis' => 'Clients of our founder since 2019', 'sure' => true])->assertRedirect('/hq/clients?tab=people');
    $p = Person::query()->with('company')->where('email', 'sipho@dube.co.za')->firstOrFail();
    expect($p->may_market)->toBeFalse()->and($p->company?->name)->toBe('Dube Steel')->and(AuditEntry::query()->where('action', 'imported')->exists())->toBeTrue();
    $this->post('/hq/transfer/preview', ['file' => UploadedFile::fake()->createWithContent('b.csv', "A,B\n1,2\n")])->assertSessionHasErrors('file');
});

test('a download is limited, recorded and safe to open', function () {
    Person::create(['name' => '=HYPERLINK("http://evil")', 'phone' => '0821234567']);
    $this->actingAs(staff('sales'))->get('/hq/transfer/export?what=people')->assertForbidden();
    $csv = $this->actingAs(staff())->get('/hq/transfer/export?what=people')->assertOk()->streamedContent();
    expect($csv)->toContain("'=HYPERLINK")->and(AuditEntry::query()->where('summary', 'Downloaded 1 people')->exists())->toBeTrue();
});

test('files are private and limited to safe types', function () {
    Storage::fake('local');
    $lead = wrote();
    $this->actingAs(staff('sales'))->post("/hq/leads/{$lead->id}/files", ['file' => UploadedFile::fake()->create('run.php', 5, 'text/x-php')])->assertSessionHasErrors('file');
    $this->post("/hq/leads/{$lead->id}/files", ['file' => UploadedFile::fake()->create('big.pdf', 11000, 'application/pdf')])->assertSessionHasErrors('file');
    $this->post("/hq/leads/{$lead->id}/files", ['file' => UploadedFile::fake()->create('plan.pdf', 50, 'application/pdf')])->assertSessionHasNoErrors();
    $id = Activity::query()->where('kind', 'file')->value('id');
    $this->get("/hq/files/{$id}")->assertOk()->assertDownload('plan.pdf');
    $this->actingAs(staff('consultant'))->get("/hq/files/{$id}")->assertForbidden();
    auth()->logout();
    $this->get("/hq/files/{$id}")->assertRedirect();
});

test('marketing reads leads but cannot change them, and consultants see none', function () {
    $lead = wrote();
    $this->actingAs(staff('marketing'))->get("/hq/leads/{$lead->id}")->assertOk();
    $this->put("/hq/leads/{$lead->id}/stage", ['stage' => 'won'])->assertForbidden();
    $this->post("/hq/leads/{$lead->id}/log", ['kind' => 'note', 'body' => 'x'])->assertForbidden();
    $this->actingAs(staff('consultant'))->get('/hq/leads')->assertForbidden();
});

test('filters and search find the right leads', function () {
    $a = wrote();
    $b = wrote(['email' => 'b@b.co.za', 'name' => 'Sipho', 'company' => 'B 100%']);
    $b->update(['score' => 80]);
    Activity::log($a, 'task', 'Late one', ['due_on' => '2027-01-20']);
    $this->actingAs(staff('sales'));
    foreach (['show=hot' => $b->id, 'show=late' => $a->id, 'show=idle' => $b->id, 'q=khumalo' => $a->id, 'q=100%25' => $b->id] as $query => $id) {
        $this->get("/hq/leads?{$query}")->assertOk()->assertInertia(fn (Assert $p) => $p->has('leads', 1)->where('leads.0.id', $id));
    }
});

test('a lead added by hand needs a way to reach them and how we met', function () {
    $this->actingAs(staff('sales'))->post('/hq/leads', ['name' => 'Ayanda', 'how' => 'Breakfast'])->assertSessionHasErrors('email');
    $this->post('/hq/leads', ['name' => 'Ayanda', 'phone' => '0821234567', 'company' => 'Ayanda Foods', 'how' => 'Met at a breakfast'])->assertSessionHasNoErrors();
    expect(Lead::query()->firstOrFail()->source['how'])->toBe('Met at a breakfast');
});

test('staff opening a result does not raise the score', function () {
    $lead = wrote();
    $before = $lead->score;
    LeadScore::refresh($lead);
    expect($lead->score)->toBe($before);
});
