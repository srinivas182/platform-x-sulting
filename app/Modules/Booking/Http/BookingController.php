<?php

namespace App\Modules\Booking\Http;

use App\Modules\Booking\BookMeeting;
use App\Modules\Booking\Invite;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Models\Host;
use App\Modules\Booking\Slots;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Checks\Models\CheckResult;
use App\Modules\Checks\ReportMail;
use App\Modules\Enquiries\Http\EnquiryController;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Website\SiteData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BookingController
{
    public function __construct(private Slots $slots, private SiteData $site) {}

    public function show(Request $request): Response
    {
        $result = $this->result($request->query('r'));
        $code = is_string($request->query('service')) ? $request->query('service') : null;
        $service = $result ? $result->version->check->service : ($code ? $this->site->services()->firstWhere('code', $code) : null);
        $sector = $result?->sector?->id;
        $all = $this->slots->hosts($service?->id, $sector);
        $modes = ['phone', ...($all->contains(fn (Host $h): bool => $h->meet_url !== null) ? ['video'] : [])];
        $mode = in_array($request->query('mode'), $modes, true) ? $request->query('mode') : $modes[array_key_last($modes)];
        $languages = $all->flatMap(fn (Host $h): array => $h->languages)->unique()->sortBy(fn (string $l): int => (int) array_search($l, Host::LANGUAGES, true))->values()->all();
        $language = in_array($request->query('language'), $languages, true) ? $request->query('language') : ($languages[0] ?? 'English');

        return Inertia::render('site/book', [
            'times' => array_keys($this->slots->open($this->slots->hosts($service?->id, $sector, $language, $mode))),
            'choices' => $this->site->forBlocks()['choices'], 'modes' => $modes, 'languages' => $languages, 'anyone' => Host::query()->open()->exists(),
            'picked' => ['service' => $service?->code, 'serviceName' => $service?->name, 'mode' => $mode, 'language' => $language],
            // We never show saved contact details here, because anyone with the link could read them.
            'result' => $result ? ['token' => $result->token, 'check' => $result->version->check->name, 'score' => $result->result['score'], 'known' => $result->enquiry_id !== null, 'phone' => filled($result->enquiry?->phone)] : null,
            'meta' => $this->site->meta('Book a call', 'Choose a time for a 30-minute call with a senior person.', '/book'),
        ]);
    }

    public function store(Request $request, BookMeeting $book): RedirectResponse
    {
        $result = $this->result($request->input('r'));
        $known = $result?->enquiry;
        $data = $request->validate([
            'start' => 'required|date_format:Y-m-d\TH:i:s\Z', 'mode' => ['required', Rule::in(['phone', 'video'])], 'language' => ['required', Rule::in(Host::LANGUAGES)], 'service' => 'nullable|string|exists:services,code',
            'name' => [Rule::requiredIf(! $known), 'nullable', 'string', 'max:120'], 'email' => [Rule::requiredIf(! $known), 'nullable', 'email', 'max:190'], 'company' => 'nullable|string|max:160', 'message' => 'nullable|string|max:2000', 'may_market' => 'boolean',
            'phone' => [Rule::requiredIf($request->input('mode') === 'phone' && blank($known?->phone)), 'nullable', 'string', 'max:40', 'regex:/^[0-9 +()\-]{7,}$/'],
        ], ['start.required' => 'Choose a time first.', 'phone.required' => 'We need a number to phone you on.', 'phone.regex' => 'Use numbers only, for example 082 123 4567.']);
        if ($request->filled('website')) {
            return back();
        }
        $booking = DB::transaction(function () use ($data, $known, $result, $request, $book): Booking {
            $enquiry = $known ?? Enquiry::create([
                'reference' => 'E-'.Str::upper(Str::random(6)), 'name' => $data['name'], 'email' => mb_strtolower((string) $data['email']), 'company' => $data['company'] ?? null, 'phone' => $data['phone'] ?? null,
                'message' => ($result ? "Finished the {$result->version->check->name} and scored {$result->result['score']} out of 100. " : '').'Booked a call.'.(filled($data['message'] ?? null) ? ' '.$data['message'] : ''),
                'service_id' => $result ? $result->version->check->service_id : (isset($data['service']) ? Service::query()->where('code', $data['service'])->value('id') : null), 'sector_id' => $result?->sector?->id,
                'source' => [...$request->session()->get('source', []), 'page' => '/book'], 'may_market' => $data['may_market'] ?? false, 'consent_text' => EnquiryController::CONSENT,
            ]);
            if ($known) {
                $known->update(array_filter(['phone' => $data['phone'] ?? null]) + ['message' => $known->message.' Then booked a call.'.(filled($data['message'] ?? null) ? ' '.$data['message'] : '')]);
            } elseif ($result) {
                $result->update(['enquiry_id' => $enquiry->id]);
                DB::afterCommit(fn () => rescue(fn () => Mail::to($enquiry->email)->queue(new ReportMail($result->id))));
            }

            return $book->book($enquiry, $data['start'], $data['mode'], $data['language']);
        });

        return to_route('booking', $booking->token);
    }

    public function manage(string $token): Response
    {
        $b = $this->find($token);
        $e = $b->enquiry;

        return Inertia::render('site/booking', [
            'booking' => ['reference' => $b->reference, 'token' => $b->token, 'start' => $b->starts_at->toIso8601String(), 'mode' => $b->mode, 'language' => $b->language, 'with' => $b->host->user->name, 'role' => $b->host->user->job_title, 'status' => $b->status, 'canChange' => $b->canChange(), 'join' => $b->mode === 'video' && $b->status === 'booked' ? $b->host->meet_url : null],
            'times' => Inertia::optional(fn (): array => $b->canChange() ? array_keys($this->slots->open($this->slots->hosts($e->service_id, $e->sector_id, $b->language, $b->mode), $b->id)) : []),
            'meta' => $this->site->meta('Your call', 'A private booking.', "/bookings/{$token}", false),
        ]);
    }

    public function move(Request $request, BookMeeting $book, string $token): RedirectResponse
    {
        $b = $this->find($token);
        $start = $request->validate(['start' => 'required|date_format:Y-m-d\TH:i:s\Z'])['start'];
        abort_unless($b->canChange(), 422, 'This call can no longer be changed.');
        $book->move($b, $start);

        return back()->with('success', 'Your call has moved.');
    }

    public function cancel(Request $request, BookMeeting $book, string $token): RedirectResponse
    {
        $b = $this->find($token);
        $reason = $request->validate(['reason' => 'nullable|string|max:300'])['reason'] ?? null;
        if ($b->canChange()) {
            $book->cancel($b, $reason);
        }

        return back()->with('success', 'Your call is cancelled.');
    }

    public function calendar(Invite $invite, string $token): HttpResponse
    {
        return response($invite->file($this->find($token)), 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'attachment; filename="meeting.ics"', 'Cache-Control' => 'private, no-store']);
    }

    private function find(string $token): Booking
    {
        return Booking::query()->with(['host.user', 'enquiry'])->where('token', $token)->firstOrFail();
    }

    private function result(mixed $token): ?CheckResult
    {
        return is_string($token) && $token !== '' ? CheckResult::query()->with(['version.check.service', 'sector', 'enquiry'])->where('token', $token)->first() : null;
    }
}
