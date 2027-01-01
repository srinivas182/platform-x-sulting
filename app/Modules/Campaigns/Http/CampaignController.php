<?php

namespace App\Modules\Campaigns\Http;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Campaigns\Audience;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Places;
use App\Modules\Campaigns\Results;
use App\Modules\Campaigns\Sender;
use App\Modules\Catalogue\Models\Sector;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Checks\Models\Check;
use App\Modules\Crm\Models\Person;
use App\Modules\Identity\Permission;
use App\Modules\Integrations\Connection;
use App\Modules\Messaging\Gate;
use App\Modules\Messaging\Hours;
use App\Modules\Messaging\Models\WhatsAppTemplate;
use App\Modules\Messaging\PersonMail;
use App\Modules\Messaging\WhatsApp;
use App\Modules\Messaging\Words;
use App\Modules\Settings\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class CampaignController
{
    public function __construct(private Sender $sender, private Audience $audience) {}

    public function index(Results $results): Response
    {
        $list = Campaign::query()->latest('id')->limit(100)->get();

        return Inertia::render('hq/campaigns', [
            'campaigns' => $list->map(function (Campaign $c) use ($results): array {
                $r = in_array($c->status, ['sending', 'sent', 'stopped'], true) ? $results->for($c) : null;

                return ['id' => $c->id, 'name' => $c->name, 'channel' => $c->channel, 'status' => $c->status, 'when' => ($c->started_at ?? $c->send_at ?? $c->updated_at)->toIso8601String(), 'people' => $c->counted, 'sent' => $r['steps'][0]['n'] ?? null, 'acted' => $r['steps'][1]['n'] ?? null, 'money' => $r['money'] ?? null];
            }),
            'statuses' => Campaign::STATUSES, 'ready' => $this->ready(), 'reach' => ['email' => Person::query()->current()->whereNotNull('email')->where('may_market', true)->count(), 'whatsapp' => Person::query()->current()->whereNotNull('phone_key')->where('may_whatsapp', true)->count()],
        ]);
    }

    public function create(Request $request): RedirectResponse
    {
        $d = $request->validate(['ready' => 'nullable|string', 'channel' => 'in:email,whatsapp']);
        $r = collect($this->ready())->firstWhere('id', $d['ready'] ?? '');
        $c = Campaign::create(['code' => Str::lower(Str::random(10)), 'name' => $r['name'] ?? 'New campaign', 'channel' => $d['channel'] ?? 'email', 'goal' => $r['goal'] ?? 'check', 'audience' => $r['audience'] ?? ['who' => 'all'], 'subject' => $r['subject'] ?? null, 'subject_b' => $r['subject_b'] ?? null, 'body' => $r['body'] ?? null, 'button' => $r['button'] ?? null, 'link' => $r['link'] ?? null, 'created_by' => $this->user($request)->id]);

        return to_route('hq.campaigns.show', $c);
    }

    public function show(Request $request, Campaign $campaign, Results $results, Settings $settings, Gate $gate): Response
    {
        $c = $campaign->load('template');
        $count = in_array($c->status, ['draft', 'review', 'approved'], true) ? $this->audience->count($c) : null;

        return Inertia::render('hq/campaign', [
            'campaign' => [...$c->only(['id', 'name', 'channel', 'goal', 'subject', 'subject_b', 'body', 'button', 'link', 'template_id', 'status', 'asked_by', 'approved_by', 'note']), 'audience' => ['who' => $c->audience['who'] ?? 'all', 'services' => $c->audience['services'] ?? [], 'sectors' => $c->audience['sectors'] ?? []], 'sendAt' => $c->send_at?->timezone('Africa/Johannesburg')->format('Y-m-d\TH:i'), 'tested' => $c->tested_revision === $c->revision, 'startedAt' => $c->started_at?->toIso8601String()],
            'count' => $count, 'missing' => $count ? $this->sender->missing($c) : [], 'alone' => $count !== null && $this->sender->free($count['in']), 'limit' => $gate->limit(),
            'results' => $count === null ? $results->for($c) : null, 'preview' => $c->channel === 'email' ? $this->html($c, $this->user($request)) : null, 'template' => $c->template?->text('Nomsa'),
            'options' => ['who' => Campaign::WHO, 'goals' => Campaign::GOALS, 'statuses' => Campaign::STATUSES, 'services' => Service::query()->orderBy('position')->get(['id', 'name']), 'sectors' => Sector::query()->orderBy('position')->get(['id', 'name']), 'places' => Places::all(), 'blanks' => Words::BLANKS,
                'templates' => WhatsAppTemplate::query()->usable()->orderBy('name')->get()->map(fn (WhatsAppTemplate $t): array => ['id' => $t->id, 'name' => $t->name, 'language' => $t->language, 'body' => $t->body])],
            'next' => Hours::open(now()) ? null : Hours::next(now())->toIso8601String(), 'whatsapp' => Connection::query()->where('provider', 'whatsapp')->where('status', 'on')->exists(), 'mayApprove' => $this->user($request)->allows(Permission::CampaignsApprove),
        ]);
    }

    public function save(Request $request, Campaign $campaign): RedirectResponse
    {
        $this->open($campaign);
        $d = $request->validate([
            'name' => 'required|string|max:120', 'goal' => ['required', Rule::in(array_keys(Campaign::GOALS))], 'audience.who' => ['required', Rule::in(array_keys(Campaign::WHO))], 'audience.services' => 'array', 'audience.services.*' => 'integer|exists:services,id', 'audience.sectors' => 'array', 'audience.sectors.*' => 'integer|exists:sectors,id',
            'subject' => 'nullable|string|max:120', 'subject_b' => 'nullable|string|max:120', 'body' => 'nullable|string|max:5000', 'button' => 'nullable|string|max:60', 'link' => ['nullable', Rule::in(array_column(Places::all(), 'href'))], 'template_id' => ['nullable', Rule::exists('whatsapp_templates', 'id')], 'send_at' => 'nullable|date_format:Y-m-d\TH:i',
        ], ['link.in' => 'Choose a page from the list.']);
        $at = isset($d['send_at']) ? Carbon::createFromFormat('Y-m-d\TH:i', $d['send_at'], 'Africa/Johannesburg') : null;
        if ($at && ! Hours::open($at)) {
            throw ValidationException::withMessages(['send_at' => 'Choose a time from Monday to Friday between 08:00 and 20:00, or Saturday between 09:00 and 13:00. Not on a public holiday.']);
        }
        $campaign->fill([...collect($d)->except(['audience', 'send_at'])->all(), 'audience' => ['who' => $d['audience']['who'], 'services' => array_map(intval(...), $d['audience']['services'] ?? []), 'sectors' => array_map(intval(...), $d['audience']['sectors'] ?? [])], 'send_at' => $at?->utc()]);
        if ($campaign->isDirty(['subject', 'subject_b', 'body', 'button', 'link', 'template_id'])) {
            $campaign->revision++;
        }
        $campaign->save();

        return back()->with('success', 'Saved.');
    }

    /** Sends the message to the person who is signed in, and to nobody else. */
    public function test(Request $request, Campaign $campaign): RedirectResponse
    {
        $this->open($campaign);
        if ($campaign->channel !== 'email' || ! $campaign->subject || ! $campaign->body) {
            throw ValidationException::withMessages(['send' => 'Write a subject and a message first.']);
        }
        $u = $this->user($request);
        foreach (array_filter(['a' => $campaign->subject, 'b' => $campaign->subject_b]) as $subject) {
            $mail = $this->mail($campaign, $u, "Test: {$subject}");
            dispatch(fn () => Mail::to($u->email)->send($mail));
        }
        $campaign->update(['tested_revision' => $campaign->revision]);

        return back()->with('success', "A test is on its way to {$u->email}. Read it on your phone too.");
    }

    public function ask(Request $request, Campaign $campaign): RedirectResponse
    {
        $u = $this->user($request);
        $now = $this->sender->ask($campaign, $u, $u->allows(Permission::CampaignsApprove));

        return back()->with('success', $now === 'approved' ? 'Approved. It goes out at the time you chose.' : 'Sent for approval. An administrator sees it on Today.');
    }

    public function back(Request $request, Campaign $campaign): RedirectResponse
    {
        $u = $this->user($request);
        $own = $campaign->created_by === $u->id;
        abort_unless($own || $u->allows(Permission::CampaignsApprove), 403);
        $d = $request->validate(['note' => $own ? 'nullable|string|max:300' : 'required|string|max:300'], ['note.required' => 'Say what to change.']);
        $this->sender->back($campaign, $d['note'] ?? 'Taken back to change it.');

        return back()->with('success', 'It is a draft again. Nothing was sent.');
    }

    public function stop(Campaign $campaign): RedirectResponse
    {
        $n = $this->sender->stop($campaign);

        return back()->with('success', $n === 1 ? 'Stopped. One message did not go out.' : "Stopped. {$n} messages did not go out.");
    }

    public function copy(Request $request, Campaign $campaign): RedirectResponse
    {
        $c = Campaign::create([...$campaign->only(['channel', 'goal', 'audience', 'subject', 'subject_b', 'body', 'button', 'link', 'template_id']), 'name' => Str::limit("{$campaign->name}, copy", 120, ''), 'code' => Str::lower(Str::random(10)), 'created_by' => $this->user($request)->id]);

        return to_route('hq.campaigns.show', $c)->with('success', 'Copied. Change what you need.');
    }

    public function remove(Campaign $campaign): RedirectResponse
    {
        $this->open($campaign);
        Audit::record('Campaigns', 'deleted', "Deleted the draft campaign {$campaign->name}");
        $campaign->delete();

        return to_route('hq.campaigns')->with('success', 'The draft is deleted.');
    }

    public function templates(WhatsApp $whatsapp): RedirectResponse
    {
        try {
            $n = $whatsapp->refresh();
        } catch (RuntimeException|ConnectionException $e) {
            throw ValidationException::withMessages(['template_id' => $e instanceof ConnectionException ? 'WhatsApp did not answer. Try again later.' : $e->getMessage()]);
        }

        return back()->with('success', $n === 1 ? 'One template can be used.' : "{$n} templates can be used.");
    }

    private function open(Campaign $c): void
    {
        if ($c->status !== 'draft') {
            throw ValidationException::withMessages(['send' => 'Take it back to draft first. What was approved cannot be changed.']);
        }
    }

    private function mail(Campaign $c, User $u, string $subject): PersonMail
    {
        $words = app(Words::class);
        $p = (new Person(['name' => $u->name, 'email' => $u->email]))->setRelation('company', null);

        return new PersonMail(['subject' => $words->fill($subject, $p), 'paragraphs' => $words->paragraphs((string) $c->body, $p), 'button' => $c->button, 'url' => $c->link ? url($c->link) : null, 'why' => 'You get this because you agreed to tips and news by email.', 'stop' => url('/')]);
    }

    private function html(Campaign $c, User $u): string
    {
        $m = $this->mail($c, $u, (string) $c->subject);

        return view('mail.person', $m->data())->render();
    }

    /** @return list<array<string, mixed>> */
    private function ready(): array
    {
        $checks = Check::query()->with('service')->get()->keyBy('service.code');
        $words = require database_path('content/campaigns.php');
        $out = $words['general'];
        foreach ($words['services'] as $code => $w) {
            $k = $checks->get($code);
            if ($k) {
                $out[] = ['id' => "s-{$code}", 'group' => 'For one service', 'name' => $k->service->name, 'goal' => 'check', 'audience' => ['who' => 'all'], 'button' => 'Start the free check', 'link' => "/checks/{$k->slug}", ...$w];
            }
        }
        foreach (Sector::query()->orderBy('position')->get() as $x) {
            $out[] = ['id' => "x-{$x->slug}", 'group' => 'For one sector', 'name' => $x->name, 'goal' => 'check', 'audience' => ['who' => 'all', 'sectors' => [$x->id]], 'subject' => "A question for {$x->name} owners", 'subject_b' => null, 'body' => str_replace('{sector}', $x->name, $words['sector']), 'button' => 'Choose a free check', 'link' => '/checks'];
        }

        return $out;
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
