<?php

namespace App\Modules\Booking\Http;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Booking\BookingMail;
use App\Modules\Booking\BookMeeting;
use App\Modules\Booking\CalendarReader;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Models\Host;
use App\Modules\Booking\Slots;
use App\Modules\Catalogue\Models\Sector;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Identity\Permission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MeetingController
{
    public function index(Request $request): Response
    {
        /** @var User $me */
        $me = $request->user();
        $host = Host::query()->where('user_id', $me->id)->first();

        return Inertia::render('hq/meetings', [
            'waiting' => $this->rows($this->mine($me)->where('status', 'booked')->where('ends_at', '<', now())->orderBy('starts_at')),
            'coming' => $this->rows($this->mine($me)->where('status', 'booked')->where('ends_at', '>=', now())->orderBy('starts_at')),
            'past' => $this->rows($this->mine($me)->where('status', '!=', 'booked')->orderByDesc('starts_at')),
            'mine' => ['active' => (bool) $host?->active, 'stale' => (bool) $host?->stale()], 'all' => $this->seesAll($me),
            'hosts' => $me->allows(Permission::MeetingsManage) ? $this->people() : [],
        ]);
    }

    public function outcome(Request $request, Booking $booking): RedirectResponse
    {
        $this->check($request, $booking);
        $data = $request->validate(['status' => ['required', Rule::in(['attended', 'missed'])], 'next_step' => 'nullable|required_if:status,attended|string|max:300', 'next_on' => 'nullable|date_format:Y-m-d'], ['next_step.required_if' => 'Say what happens next, even if it is nothing.']);
        if ($booking->status === 'cancelled' || $booking->starts_at->isFuture()) {
            throw ValidationException::withMessages(['status' => 'You can record this once the meeting has started.']);
        }
        $first = $booking->status === 'booked';
        $booking->update(['status' => $data['status'], 'next_step' => $data['next_step'] ?? null, 'next_on' => $data['next_on'] ?? null]);
        if ($data['status'] === 'attended' && $booking->enquiry->status === 'new') {
            $booking->enquiry->update(['status' => 'talking', 'first_reply_at' => $booking->enquiry->first_reply_at ?? now()]);
        }
        if ($data['status'] === 'missed' && $first) {
            rescue(fn () => Mail::to($booking->enquiry->email)->queue(new BookingMail($booking->id, 'missed')));
        }
        Audit::record('Meetings', $data['status'], "Marked meeting {$booking->reference} as {$data['status']}", $booking);

        return back()->with('success', $data['status'] === 'missed' && $first ? 'Saved. We are inviting them to choose another time.' : 'Saved.');
    }

    public function cancel(Request $request, BookMeeting $book, Booking $booking): RedirectResponse
    {
        $this->check($request, $booking);
        if (! $booking->canChange()) {
            throw ValidationException::withMessages(['status' => 'Only a coming meeting can be cancelled.']);
        }
        $book->cancel($booking, 'Cancelled by our team');
        Audit::record('Meetings', 'cancelled', "Cancelled meeting {$booking->reference}", $booking);

        return back()->with('success', 'Cancelled. The client is being told.');
    }

    public function times(Request $request, Slots $slots, ?User $user = null): Response
    {
        $user = $this->person($request, $user);
        $h = Host::query()->where('user_id', $user->id)->first() ?? new Host(['user_id' => $user->id]);
        $next = $h->exists && $h->active && ! $h->stale() ? array_slice(array_keys($slots->open(collect([$h->load('user')]))), 0, 6) : [];

        return Inertia::render('hq/meeting-times', [
            'person' => ['id' => $user->id, 'name' => $user->name, 'mine' => $user->is($request->user())],
            'host' => ['active' => $h->active, 'hours' => (object) $h->hours, 'service_ids' => $h->service_ids, 'sector_ids' => $h->sector_ids, 'languages' => $h->languages, 'notice_hours' => $h->notice_hours, 'gap_minutes' => $h->gap_minutes, 'most_a_day' => $h->most_a_day, 'away' => $h->away, 'meet_url' => $h->meet_url ?? ''],
            'calendar' => ['linked' => $h->calendar_url !== null, 'read' => $h->calendar_read_at?->toIso8601String(), 'problem' => $h->calendar_problem, 'stale' => $h->stale(), 'busy' => count($h->calendar_busy)],
            'next' => $next, 'languages' => Host::LANGUAGES, 'services' => Service::query()->orderBy('position')->get(['id', 'name']), 'sectors' => Sector::query()->orderBy('position')->get(['id', 'name']),
        ]);
    }

    public function saveTimes(Request $request, CalendarReader $reader, User $user): RedirectResponse
    {
        $user = $this->person($request, $user);
        $time = ['required', 'regex:/^([01]\d|2[0-3]):(00|30)$/'];
        $data = $request->validate([
            'active' => 'required|boolean', 'hours' => 'present|array', 'hours.*' => 'array|max:4', 'hours.*.*.from' => $time, 'hours.*.*.to' => $time,
            'service_ids' => 'array', 'service_ids.*' => 'integer|exists:services,id', 'sector_ids' => 'array', 'sector_ids.*' => 'integer|exists:sectors,id', 'languages' => 'required|array|min:1', 'languages.*' => Rule::in(Host::LANGUAGES),
            'notice_hours' => 'required|integer|min:1|max:168', 'gap_minutes' => 'required|integer|min:0|max:120', 'most_a_day' => 'required|integer|min:1|max:16',
            'away' => 'array|max:30', 'away.*.from' => 'required|date_format:Y-m-d', 'away.*.to' => 'required|date_format:Y-m-d|after_or_equal:away.*.from', 'meet_url' => 'nullable|url:https|max:500', 'calendar_url' => 'nullable|string|max:1000', 'forget_calendar' => 'boolean',
        ], ['languages.required' => 'Choose at least one language.', 'hours.*.*.from.regex' => 'Use full or half hours.', 'hours.*.*.to.regex' => 'Use full or half hours.', 'away.*.to.after_or_equal' => 'The last day must be on or after the first.', 'meet_url.url' => 'Paste the full link, starting with https://']);
        $hours = [];
        foreach ($data['hours'] as $day => $windows) {
            if ($day < 1 || $day > 7) {
                continue;
            }
            usort($windows, fn (array $a, array $b): int => $a['from'] <=> $b['from']);
            foreach ($windows as $n => $w) {
                if ($w['to'] <= $w['from'] || ($n > 0 && $w['from'] < $windows[$n - 1]['to'])) {
                    throw ValidationException::withMessages(['hours' => 'Each end time must be after its start, and times on one day must not overlap.']);
                }
            }
            if ($windows) {
                $hours[(int) $day] = array_map(fn (array $w): array => ['from' => $w['from'], 'to' => $w['to']], $windows);
            }
        }
        if ($data['active'] && $hours === []) {
            throw ValidationException::withMessages(['hours' => 'Add at least one time before you open bookings.']);
        }
        $link = trim($data['calendar_url'] ?? '');
        if ($link !== '' && ! CalendarReader::allowed($link)) {
            throw ValidationException::withMessages(['calendar_url' => 'Use the private link from Google Calendar or Outlook. It starts with https://calendar.google.com or https://outlook.']);
        }
        $h = Host::query()->firstOrNew(['user_id' => $user->id]);
        $h->fill([...collect($data)->only(['active', 'service_ids', 'sector_ids', 'languages', 'notice_hours', 'gap_minutes', 'most_a_day', 'away', 'meet_url'])->all(), 'hours' => $hours]);
        if (! empty($data['forget_calendar'])) {
            $h->fill(['calendar_url' => null, 'calendar_busy' => [], 'calendar_read_at' => null, 'calendar_problem' => null]);
        } elseif ($link !== '') {
            $h->fill(['calendar_url' => $link, 'calendar_busy' => [], 'calendar_read_at' => null]);
        }
        $h->save();
        Audit::record('Meetings', 'changed', "Changed the meeting times of {$user->name}", $h);
        if ($link !== '' && empty($data['forget_calendar']) && ! $reader->read($h)) {
            return back()->with('error', 'Your times are saved, but we could not read that calendar. Check the link and paste it again.');
        }

        return back()->with('success', $h->active ? 'Saved. People can book you.' : 'Saved. Nobody can book you yet.');
    }

    /**
     * @param  Builder<Booking>  $q
     * @return list<array<string, mixed>>
     */
    private function rows(Builder $q): array
    {
        return array_values($q->with(['host.user', 'enquiry.service', 'enquiry.result'])->limit(50)->get()->map($this->row(...))->all());
    }

    /** @return array<string, mixed> */
    private function row(Booking $b): array
    {
        $e = $b->enquiry;

        return ['id' => $b->id, 'reference' => $b->reference, 'start' => $b->starts_at->toIso8601String(), 'mode' => $b->mode, 'language' => $b->language, 'with' => $b->host->user->name, 'status' => $b->status, 'started' => ! $b->starts_at->isFuture(), 'moves' => $b->moves, 'reason' => $b->cancel_reason, 'next' => $b->next_step, 'nextOn' => $b->next_on?->format('Y-m-d'), 'join' => $b->mode === 'video' ? $b->host->meet_url : null,
            'name' => $e->name, 'company' => $e->company, 'email' => $e->email, 'phone' => $e->phone, 'message' => $e->message, 'service' => $e->service?->name, 'result' => $e->result ? ['href' => "/results/{$e->result->token}", 'score' => $e->result->result['score']] : null];
    }

    private function seesAll(User $me): bool
    {
        return $me->allows(Permission::MeetingsManage) || $me->allows(Permission::LeadsEdit);
    }

    /** @return Builder<Booking> */
    private function mine(User $me): Builder
    {
        return Booking::query()->when(! $this->seesAll($me), fn ($q) => $q->whereHas('host', fn ($h) => $h->where('user_id', $me->id)));
    }

    private function check(Request $request, Booking $b): void
    {
        /** @var User $me */
        $me = $request->user();
        abort_unless($this->mine($me)->whereKey($b->id)->exists(), 403);
    }

    private function person(Request $request, ?User $user): User
    {
        /** @var User $me */
        $me = $request->user();
        if ($user === null || ! $user->exists || $user->is($me)) {
            return $me;
        }
        abort_unless($me->allows(Permission::MeetingsManage) && $user->allows(Permission::MeetingsView), 403);

        return $user;
    }

    /** @return list<array<string, mixed>> */
    private function people(): array
    {
        $hosts = Host::query()->get()->keyBy('user_id');

        return array_values(User::query()->whereNull('suspended_at')->orderBy('name')->get()->filter(fn (User $u): bool => $u->allows(Permission::MeetingsView))->map(fn (User $u): array => ['id' => $u->id, 'name' => $u->name, 'active' => (bool) $hosts->get($u->id)?->active, 'stale' => (bool) $hosts->get($u->id)?->stale()])->all());
    }
}
