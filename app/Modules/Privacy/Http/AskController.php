<?php

namespace App\Modules\Privacy\Http;

use App\Modules\Crm\Models\Person;
use App\Modules\Messaging\Stop;
use App\Modules\Privacy\CopyOfData;
use App\Modules\Privacy\Found;
use App\Modules\Privacy\Models\PrivacyRequest;
use App\Modules\Privacy\PrivacyMail;
use App\Modules\Website\SiteData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Where anyone can ask about their own information. It never says whether we know them. */
class AskController
{
    public function show(SiteData $site): Response
    {
        return Inertia::render('site/privacy-request', ['ask' => null, 'kinds' => PrivacyRequest::KINDS, 'meta' => $site->meta('Ask about your information', 'See, correct or delete what we hold about you. It is free.', '/privacy-request')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:190', 'kind' => ['required', Rule::in(array_keys(PrivacyRequest::KINDS))], 'details' => 'nullable|required_if:kind,correct|string|max:2000'], ['details.required_if' => 'Tell us what is wrong and what it should be.', 'kind.required' => 'Choose what you want.']);
        if (! $request->filled('website')) {
            $r = PrivacyRequest::start($d['kind'], $d['name'], $d['email'], ['details' => $d['details'] ?? null]);
            rescue(fn () => Mail::to((string) $r->email)->queue(new PrivacyMail($r->name, $r->reference, $r->token, 'confirm')));
        }

        return back()->with('success', 'Check your inbox. Open the link we sent, so we know it is you.');
    }

    public function status(SiteData $site, string $token): Response
    {
        $r = $this->find($token);

        return Inertia::render('site/privacy-request', ['ask' => ['token' => $token, 'reference' => $r->reference, 'kind' => PrivacyRequest::KINDS[$r->kind], 'known' => $r->known(), 'status' => $r->status, 'outcome' => $r->outcome, 'due' => $r->due_on->toDateString(), 'until' => $r->ready_until?->isFuture() ? $r->ready_until->toIso8601String() : null], 'kinds' => PrivacyRequest::KINDS, 'meta' => $site->meta('Your privacy request', '', "/privacy-request/{$token}", false)]);
    }

    /** A button, because mail filters open every link by themselves. */
    public function confirm(string $token): RedirectResponse
    {
        $r = $this->find($token);
        if ($r->status === 'open' && $r->confirmed_at === null) {
            $r->update(['confirmed_at' => now()]);
            if ($r->kind === 'object') {
                // Messages stop at once. A person looks at the rest.
                Person::query()->whereIn('id', Found::for($r)->people)->get()->each(function (Person $p): void {
                    foreach (['email' => $p->may_market, 'whatsapp' => $p->may_whatsapp] as $channel => $on) {
                        if ($on) {
                            Stop::now($p, $channel, 'privacy request');
                        }
                    }
                });
            }
        }

        return back()->with('success', 'Thank you. We know it is you now.');
    }

    public function copy(string $token, string $type, CopyOfData $copy): HttpResponse
    {
        $r = $this->find($token);
        abort_unless($r->kind === 'see' && $r->status === 'done' && $r->ready_until?->isFuture(), 404);

        return $copy->send($r, $type);
    }

    private function find(string $token): PrivacyRequest
    {
        return PrivacyRequest::query()->where('token', $token)->firstOrFail();
    }
}
