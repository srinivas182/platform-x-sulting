<?php

namespace App\Modules\Messaging\Http;

use App\Modules\Billing\StaffNotice;
use App\Modules\Crm\Keys;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Messaging\Models\Outbox;
use App\Modules\Messaging\SendMessage;
use App\Modules\Messaging\Stop;
use App\Modules\Messaging\WhatsApp;
use App\Modules\Website\SiteData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;

/** What a person meets after they get a message: the link, the stop page, and WhatsApp's own notices. */
class MessageController
{
    private const string ROBOTS = '/bot|crawl|spider|preview|slurp|headless|curl|python|scan|proofpoint|barracuda|mimecast/i';

    /** Follows the link in a message and remembers which campaign it was. */
    public function go(Request $request, string $token): RedirectResponse
    {
        $o = Outbox::query()->with('campaign')->where('token', $token)->first();
        $link = (string) ($o->content['link'] ?? '');
        if ($o === null || ! str_starts_with($link, '/') || str_starts_with($link, '//')) {
            return redirect('/');
        }
        // Mail filters open every link within seconds. They are not people.
        $person = $request->isMethod('GET') && ! preg_match(self::ROBOTS, (string) $request->userAgent()) && $o->sent_at !== null && $o->sent_at->lte(now()->subSeconds(5));
        if ($person) {
            Outbox::query()->whereKey($o->id)->whereNull('clicked_at')->update(['clicked_at' => now()]);
        }
        if ($o->campaign) {
            $old = (array) $request->session()->get('source', []);
            $request->session()->put('source', [...$old, 'landed' => $link, 'from' => null, 'campaign' => $o->campaign->code, 'channel' => $o->channel]);
        }

        return redirect($link);
    }

    public function stopPage(SiteData $site, string $token): Response
    {
        $p = $this->person(Outbox::query()->with('person')->where('token', $token)->firstOrFail());

        return Inertia::render('site/stop', ['token' => $token, 'stopped' => ! $p->may_market, 'meta' => $site->meta('Stop these emails', 'Choose what we send you.', "/stop/{$token}", false)]);
    }

    /** One press, no sign-in and no questions. Mail programs may also call this by themselves. */
    public function stop(Request $request, string $token): RedirectResponse|HttpResponse
    {
        $o = Outbox::query()->with('person')->where('token', $token)->firstOrFail();
        $p = $this->person($o);
        if ($p->may_market) {
            Stop::now($p, 'email', 'by the link in an email');
            $o->update(['stopped_at' => now()]);
        }

        return $request->has('List-Unsubscribe') ? response('', 200) : back();
    }

    /** The record may have been merged into another one since. */
    private function person(Outbox $o): Person
    {
        $p = $o->person;
        for ($n = 0; $p->merged_into_id !== null && $n < 10; $n++) {
            $p = Person::query()->findOrFail($p->merged_into_id);
        }

        return $p;
    }

    /** Meta checks that this address is ours. */
    public function hello(Request $request, WhatsApp $w): HttpResponse
    {
        $key = $w->keys()['verify_token'] ?? '';
        abort_unless($key !== '' && hash_equals($key, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    public function notice(Request $request, WhatsApp $w): HttpResponse
    {
        $key = $w->keys()['app_secret'] ?? '';
        abort_unless($key !== '' && hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $key), (string) $request->header('X-Hub-Signature-256')), 403);
        foreach ((array) $request->input('entry') as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                foreach ((array) ($change['value']['statuses'] ?? []) as $s) {
                    $this->state((string) ($s['id'] ?? ''), (string) ($s['status'] ?? ''));
                }
                foreach ((array) ($change['value']['messages'] ?? []) as $m) {
                    $this->reply((string) ($m['from'] ?? ''), (string) ($m['text']['body'] ?? $m['button']['text'] ?? ''), (string) ($m['id'] ?? ''));
                }
            }
        }

        return response('', 200);
    }

    private function state(string $id, string $state): void
    {
        $q = Outbox::query()->where('external_id', $id);
        // "Read" can come without "delivered", and both mean it arrived.
        if ($id !== '' && in_array($state, ['delivered', 'read'], true)) {
            $q->whereNull('delivered_at')->update(['delivered_at' => Carbon::now(), 'status' => 'sent', 'reason' => null]);
        } elseif ($id !== '' && $state === 'failed') {
            $q->whereNull('delivered_at')->update(['status' => 'failed', 'reason' => 'WhatsApp could not deliver it']);
        }
    }

    private function reply(string $from, string $text, string $id): void
    {
        $p = Person::query()->current()->where('phone_key', Keys::phone($from))->oldest('id')->first();
        if ($p === null || $id === '' || ! cache()->add("wa:{$id}", true, now()->addDays(3))) {
            return;
        }
        SendMessage::note($p->id, 'reply', $text !== '' ? $text : 'Sent something that is not text. Open WhatsApp to see it.');
        $lead = Lead::query()->open()->with('owner')->where('person_id', $p->id)->latest('id')->first();
        if ($lead?->owner) {
            Mail::to($lead->owner->email)->queue(new StaffNotice("Lead {$lead->reference} replied on WhatsApp", "/hq/leads/{$lead->id}"));
        }
        if (preg_match('/^\W*(stop|unsubscribe|opt out|cancel)\W*$/i', $text) && $p->may_whatsapp) {
            Stop::now($p, 'whatsapp', 'by a WhatsApp reply');
        }
    }
}
