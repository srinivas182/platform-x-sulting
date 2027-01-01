<?php

namespace App\Modules\Privacy\Http;

use App\Modules\Audit\Audit;
use App\Modules\Crm\Models\Person;
use App\Modules\Privacy\CopyOfData;
use App\Modules\Privacy\Eraser;
use App\Modules\Privacy\Found;
use App\Modules\Privacy\Models\PrivacyRequest;
use App\Modules\Privacy\PrivacyMail;
use App\Modules\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** HQ answers requests about personal information here. */
class PrivacyController
{
    public function index(Request $request, Settings $settings): Response
    {
        $show = $request->query('tab') === 'done' ? 'done' : 'open';
        $today = now('Africa/Johannesburg')->startOfDay();

        return Inertia::render('hq/privacy', [
            'show' => $show, 'kinds' => PrivacyRequest::KINDS, 'months' => (int) $settings->get('privacy.keep_months'),
            'requests' => PrivacyRequest::query()->when($show === 'open', fn ($q) => $q->where('status', 'open')->orderBy('due_on'), fn ($q) => $q->where('status', '!=', 'open')->latest('done_at'))->limit(100)->get()
                ->map(fn (PrivacyRequest $r): array => ['id' => $r->id, 'reference' => $r->reference, 'name' => $r->name, 'kind' => PrivacyRequest::KINDS[$r->kind], 'known' => $r->known(), 'status' => $r->status, 'due' => $r->due_on->toDateString(), 'left' => (int) $today->diffInDays($r->due_on->shiftTimezone('Africa/Johannesburg'), false), 'done' => $r->done_at?->toIso8601String()]),
            'open' => PrivacyRequest::query()->where('status', 'open')->count(),
        ]);
    }

    public function show(PrivacyRequest $ask, Eraser $eraser): Response
    {
        $f = Found::for($ask);
        $open = $ask->status === 'open';

        return Inertia::render('hq/privacy-one', [
            'ask' => [...$ask->only(['id', 'reference', 'kind', 'name', 'email', 'details', 'status', 'outcome', 'checked_how', 'done_by']), 'title' => PrivacyRequest::KINDS[$ask->kind], 'confirmed' => $ask->confirmed_at?->toIso8601String(), 'known' => $ask->known(), 'due' => $ask->due_on->toDateString(), 'done' => $ask->done_at?->toIso8601String(), 'until' => $ask->ready_until?->toIso8601String()],
            'found' => $open ? collect($f->all())->map(fn (array $rows, string $group): array => ['group' => $group, 'n' => count($rows)])->values() : [],
            'people' => $open ? Person::query()->whereIn('id', $f->people)->whereNull('merged_into_id')->get(['id', 'name']) : [],
            'waits' => $open && $ask->kind === 'delete' ? $eraser->waits($f) : [], 'stays' => $open && $ask->kind === 'delete' ? $eraser->stays($f) : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate(['name' => 'required|string|max:120', 'email' => 'nullable|required_without:person_id|email|max:190', 'person_id' => 'nullable|integer|exists:people,id', 'kind' => ['required', Rule::in(array_keys(PrivacyRequest::KINDS))], 'details' => 'nullable|string|max:2000', 'checked_how' => 'required|string|min:5|max:300'], ['checked_how.required' => 'Say how you know it is really them.', 'checked_how.min' => 'Say a little more about how you checked.', 'email.required_without' => 'Add their email address.']);
        $r = PrivacyRequest::start($d['kind'], $d['name'], $d['email'] ?? null, ['person_id' => $d['person_id'] ?? null, 'details' => $d['details'] ?? null, 'checked_how' => $d['checked_how']]);
        Audit::record('Privacy', 'asked', "Wrote down privacy request {$r->reference}", $r);

        return to_route('hq.privacy.show', $r->id)->with('success', 'The request is open. Answer it before the due day.');
    }

    public function copy(PrivacyRequest $ask, string $type, CopyOfData $copy): HttpResponse
    {
        $this->ready($ask);
        Audit::record('Privacy', 'exported', "Opened the information for request {$ask->reference}", $ask);

        return $copy->send($ask, $type);
    }

    public function finish(Request $request, PrivacyRequest $ask): RedirectResponse
    {
        $d = $request->validate(['refuse' => 'boolean', 'outcome' => 'nullable|required_if:refuse,true|string|max:500'], ['outcome.required_if' => 'Give the reason. The person sees it.']);
        $refuse = ! empty($d['refuse']);
        if (! $refuse) {
            $this->ready($ask);
            abort_if($ask->kind === 'delete', 422);
        }
        abort_unless($ask->status === 'open', 409);
        $see = ! $refuse && $ask->kind === 'see';
        $ask->update(['status' => $refuse ? 'refused' : 'done', 'outcome' => $d['outcome'] ?? ($see ? 'Your information is ready to download.' : 'We did what you asked.'), 'done_by' => $request->user()?->name, 'done_at' => now(), 'ready_until' => $see ? now()->addDays(7) : null]);
        Audit::record('Privacy', $refuse ? 'refused' : 'finished', ($refuse ? 'Refused' : 'Finished')." privacy request {$ask->reference}", $ask);
        $this->tell($ask->email, $ask->name, $ask, $refuse ? 'refused' : ($see ? 'ready' : 'done'));

        return back()->with('success', $ask->email ? 'Done. We sent them a message.' : 'Done. We have no email for them, so please tell them yourself.');
    }

    public function erase(Request $request, PrivacyRequest $ask, Eraser $eraser): RedirectResponse
    {
        $this->ready($ask);
        abort_unless($ask->status === 'open' && $ask->kind === 'delete', 409);
        $request->validate(['password' => 'required|current_password', 'sure' => ['required', Rule::in([$ask->reference])]], ['password.current_password' => 'That is not your password.', 'sure.*' => "Type {$ask->reference} to confirm."]);
        $f = Found::for($ask);
        [$email, $name] = [$ask->email, $ask->name];
        $stays = count($eraser->stays($f)) > 3;
        $eraser->erase($f, "Request {$ask->reference}");
        $ask->update(['status' => 'done', 'person_id' => null, 'name' => Eraser::GONE, 'email' => null, 'details' => null, 'checked_how' => $ask->checked_how ? 'Checked by staff' : null, 'outcome' => $stays ? 'We deleted your information. Invoices, signed papers and the record of what was done stay for as long as the law asks.' : 'We deleted your information. Only the record that we did this stays.', 'done_by' => $request->user()?->name, 'done_at' => now()]);
        $this->tell($email, $name, $ask, 'done');

        return back()->with('success', 'Their information is deleted.');
    }

    private function ready(PrivacyRequest $ask): void
    {
        if (! $ask->known()) {
            throw ValidationException::withMessages(['ask' => 'We do not know yet that it is really them. Wait until they open the link in their email.']);
        }
    }

    private function tell(?string $email, string $name, PrivacyRequest $ask, string $what): void
    {
        if ($email && in_array($what, ['ready', 'done', 'refused'], true)) {
            rescue(fn () => Mail::to($email)->queue(new PrivacyMail($name, $ask->reference, $ask->token, $what)));
        }
    }
}
