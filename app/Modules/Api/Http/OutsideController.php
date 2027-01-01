<?php

namespace App\Modules\Api\Http;

use App\Modules\Api\Deliver;
use App\Modules\Api\Models\ApiKey;
use App\Modules\Api\Models\Delivery;
use App\Modules\Api\Models\Hook;
use App\Modules\Api\Tell;
use App\Modules\Audit\Audit;
use App\Support\PublicAddress;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** HQ decides here which other systems may read from us, and which ones hear from us. */
class OutsideController
{
    private const array PASSWORD = ['password.required' => 'Type your password.', 'password.current_password' => 'That is not your password.'];

    public function index(): Response
    {
        return Inertia::render('hq/outside', [
            'rights' => ApiKey::RIGHTS, 'events' => Hook::EVENTS, 'address' => url('/api/v1'), 'made' => session('made'),
            'keys' => ApiKey::query()->whereNull('ended_at')->latest('id')->get()->map(fn (ApiKey $k): array => ['id' => $k->id, 'name' => $k->name, 'start' => $k->start, 'rights' => $k->rights, 'expires' => $k->expires_on->toDateString(), 'works' => $k->works(), 'soon' => $k->works() && $k->expires_on->lt(now()->addDays(14)), 'used' => $k->last_used_at?->toIso8601String(), 'by' => $k->made_by]),
            'hooks' => Hook::query()->latest('id')->get()->map(fn (Hook $h): array => ['id' => $h->id, 'name' => $h->name, 'url' => $h->url, 'events' => $h->events, 'paused' => $h->paused_at !== null, 'why' => $h->paused_why,
                'recent' => $h->deliveries()->latest('id')->limit(5)->get()->map(fn (Delivery $d): array => ['id' => $d->id, 'event' => $d->event, 'status' => $d->status, 'answer' => $d->answer, 'tries' => $d->tries, 'next' => $d->status === 'waiting' ? $d->next_at?->toIso8601String() : null, 'when' => $d->created_at->toIso8601String()])]),
        ]);
    }

    public function addKey(Request $request): RedirectResponse
    {
        $d = $request->validate(['name' => 'required|string|max:80', 'rights' => 'required|array|min:1', 'rights.*' => Rule::in(array_keys(ApiKey::RIGHTS)), 'days' => 'required|in:30,90,365', 'password' => 'required|current_password'], ['name.required' => 'Name the system that uses it.', 'rights.required' => 'Choose at least one thing it may do.', ...self::PASSWORD]);
        [$k, $key] = ApiKey::issue($d['name'], array_values(array_unique($d['rights'])), (int) $d['days'], $request->user()->name ?? '');
        Audit::record('Integrations', 'key made', "Made a key for {$k->name}, which may: ".mb_strtolower(implode(', ', array_map(fn (string $r): string => ApiKey::RIGHTS[$r], $k->rights))));

        return back()->with('made', ['what' => 'key', 'name' => $k->name, 'secret' => $key]);
    }

    public function endKey(ApiKey $key): RedirectResponse
    {
        $key->update(['ended_at' => $key->ended_at ?? now()]);
        Audit::record('Integrations', 'key ended', "Ended the key of {$key->name}");

        return back()->with('success', "The key of {$key->name} stopped working.");
    }

    public function addHook(Request $request): RedirectResponse
    {
        $d = $request->validate(['name' => 'required|string|max:80', 'url' => ['required', 'string', 'max:500', 'url:https', function (string $a, mixed $v, Closure $fail): void {
            if (parse_url((string) $v, PHP_URL_USER) !== null || PublicAddress::of((string) parse_url((string) $v, PHP_URL_HOST)) === null) {
                $fail('We cannot reach this address from the internet. Check it with the other system.');
            }
        }], 'events' => 'required|array|min:1', 'events.*' => Rule::in(array_keys(Hook::EVENTS)), 'password' => 'required|current_password'], ['name.required' => 'Name the system that gets the messages.', 'url.url' => 'The address must start with https.', 'events.required' => 'Choose at least one event.', ...self::PASSWORD]);
        $secret = 'whsec_'.base64_encode(random_bytes(32));
        $h = Hook::create(['name' => $d['name'], 'url' => $d['url'], 'events' => array_values(array_unique($d['events'])), 'secret' => $secret]);
        Audit::record('Integrations', 'messages on', "Started messages to {$h->name}");

        return back()->with('made', ['what' => 'hook', 'name' => $h->name, 'secret' => $secret]);
    }

    public function tryHook(Hook $hook): RedirectResponse
    {
        Tell::one($hook, 'test', ['note' => 'A test from HQ. Nothing happened.']);

        return back()->with('success', 'We sent a test. Reload this page to see the answer.');
    }

    public function pauseHook(Hook $hook): RedirectResponse
    {
        $on = $hook->paused_at !== null;
        $hook->update(['paused_at' => $on ? null : now(), 'paused_why' => $on ? null : 'Paused by HQ']);
        Audit::record('Integrations', $on ? 'messages on' : 'messages paused', ($on ? 'Started' : 'Paused')." messages to {$hook->name}");

        return back()->with('success', $on ? 'Messages go out again.' : 'Paused. What happens from now on is not sent.');
    }

    public function deleteHook(Hook $hook): RedirectResponse
    {
        $hook->delete();
        Audit::record('Integrations', 'messages off', "Stopped messages to {$hook->name} and deleted its secret");

        return back()->with('success', "{$hook->name} gets no more messages.");
    }

    public function again(Delivery $delivery): RedirectResponse
    {
        abort_if($delivery->status === 'sent', 409);
        $delivery->update(['status' => 'waiting', 'tries' => 0, 'next_at' => null]);
        Deliver::dispatch($delivery->id);

        return back()->with('success', 'We are trying again. Reload this page to see the answer.');
    }

    public function guide(): Response
    {
        // Wide parts scroll sideways, also with a keyboard.
        return Inertia::render('hq/outside-guide', ['html' => str_replace(['<h2>', '</h2>', '<h1>', '</h1>', '<pre>', '<table>'], ['<h3>', '</h3>', '<h2>', '</h2>', '<pre tabindex="0">', '<table tabindex="0">'], Str::markdown(str_replace('https://www.example.com', rtrim(url('/'), '/'), (string) file_get_contents(base_path('docs/api/guide.md'))), ['html_input' => 'strip', 'allow_unsafe_links' => false]))]);
    }
}
