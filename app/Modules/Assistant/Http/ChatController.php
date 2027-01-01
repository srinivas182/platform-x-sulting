<?php

namespace App\Modules\Assistant\Http;

use App\Models\User;
use App\Modules\Assistant\HqBot;
use App\Modules\Assistant\Models\Chat;
use App\Modules\Assistant\Models\Message;
use App\Modules\Assistant\SiteBot;
use App\Modules\Booking\Models\Host;
use App\Modules\Enquiries\EnquiryMail;
use App\Modules\Enquiries\Http\EnquiryController;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The chat on the website and the one in HQ. */
class ChatController
{
    private const int MOST = 60;

    public function __construct(private Settings $settings) {}

    /** What was said before on this visit. The chat is tied to the visit, so no code is kept in the browser. */
    public function site(Request $request): JsonResponse
    {
        $this->open();
        $c = $this->mine($request);

        return response()->json(['messages' => $c ? $this->lines($c) : [], 'handed' => $c?->status === 'handed', 'book' => Host::query()->open()->exists()]);
    }

    public function say(Request $request, SiteBot $bot): JsonResponse
    {
        $this->open();
        $d = $request->validate(['text' => 'required|string|max:500', 'page' => 'nullable|string|max:120'], ['text.required' => 'Write your question first.', 'text.max' => 'Please make it shorter.']);
        $c = $this->mine($request) ?? Chat::create(['kind' => 'site', 'page' => $this->page($d['page'] ?? null)]);
        $request->session()->put('chat', $c->id);
        if ($c->messages()->count() >= self::MOST) {
            return response()->json(['message' => 'We talked a lot already. A person can help you better now.'], 429);
        }

        return response()->json(['message' => $this->line($bot->reply($c, $d['text']))]);
    }

    public function helped(Request $request, Message $message): JsonResponse
    {
        $d = $request->validate(['yes' => 'required|boolean']);
        abort_if($message->who !== 'bot' || ! $this->owns($request, $message->chat), 404);
        $message->update(['helped' => $d['yes']]);

        return response()->json(['ok' => true]);
    }

    /** The visitor asks for a person. They see every word before it goes. */
    public function person(Request $request): JsonResponse
    {
        $this->open();
        $d = $request->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:190', 'phone' => 'nullable|string|max:40|regex:/^[0-9 +()\-]+$/', 'message' => 'required|string|min:5|max:2000', 'may_market' => 'boolean'], ['message.min' => 'Tell us a little more.', 'phone.regex' => 'Use numbers only, for example 082 123 4567.']);
        $c = $this->mine($request) ?? Chat::create(['kind' => 'site']);
        $request->session()->put('chat', $c->id);
        if (! $request->filled('website') && $c->status !== 'handed') {
            $e = Enquiry::create(['reference' => 'E-'.Str::upper(Str::random(6)), 'name' => $d['name'], 'email' => mb_strtolower($d['email']), 'phone' => $d['phone'] ?? null, 'message' => $d['message'], 'source' => [...(array) $request->session()->get('source', []), 'page' => 'The assistant on '.($c->page ?? 'the website')], 'may_market' => $d['may_market'] ?? false, 'consent_text' => EnquiryController::CONSENT]);
            $c->update(['status' => 'handed', 'lead_id' => $e->refresh()->lead_id]);
            rescue(fn () => Mail::to($this->settings->text('brand.email'))->queue(new EnquiryMail($e->id)));
        }
        $m = $c->messages()->create(['who' => 'bot', 'by' => 'rules', 'body' => 'Thank you. A person has your question and will reply by email.', 'created_at' => now()]);

        return response()->json(['message' => $this->line($m)]);
    }

    public function desk(Request $request): Response
    {
        $u = $this->user($request);
        $c = Chat::query()->where('kind', 'hq')->where('user_id', $u->id)->where('updated_at', '>=', now()->subHours(12))->latest('id')->first();

        return Inertia::render('hq/ask', ['messages' => $c && ! $request->boolean('new') ? $this->lines($c) : [], 'fresh' => $request->boolean('new'), 'ideas' => $this->ideas($u), 'keep' => (int) $this->settings->get('assistant.keep_days')]);
    }

    public function ask(Request $request, HqBot $bot): JsonResponse
    {
        $u = $this->user($request);
        $d = $request->validate(['text' => 'required|string|max:1000', 'fresh' => 'boolean'], ['text.required' => 'Write your question first.']);
        $c = empty($d['fresh']) ? Chat::query()->where('kind', 'hq')->where('user_id', $u->id)->where('updated_at', '>=', now()->subHours(12))->latest('id')->first() : null;
        $c ??= Chat::create(['kind' => 'hq', 'user_id' => $u->id]);

        return response()->json(['message' => $this->line($bot->reply($c, $u, $d['text']))]);
    }

    /** @return list<string> */
    private function ideas(User $u): array
    {
        $can = fn (string $p): bool => in_array($p, $u->permissionNames(), true);

        return array_values(array_filter(['What should I do first?', $can('leads.view') ? 'Which leads need a call today?' : null, $can('leads.view') ? 'Which leads have nothing planned?' : null, $can('billing.view') ? 'Which invoices are late?' : null, $can('billing.view') ? 'Which proposals are with clients?' : null, $can('meetings.view') ? 'Which meetings do I have this week?' : null, $can('engagements.view') || $can('engagements.work') ? 'Which client work is late?' : null]));
    }

    private function open(): void
    {
        abort_unless($this->settings->get('assistant.site') === 'on', 404);
    }

    private function mine(Request $request): ?Chat
    {
        $id = $request->session()->get('chat');

        return $id ? Chat::query()->where('kind', 'site')->whereKey((int) $id)->first() : null;
    }

    private function owns(Request $request, Chat $c): bool
    {
        $u = $request->user();

        return $c->kind === 'site' ? (int) $request->session()->get('chat') === $c->id : $u instanceof User && $c->user_id === $u->id;
    }

    private function page(?string $p): ?string
    {
        return $p !== null && preg_match('#^/[a-z0-9/-]*$#', $p) ? $p : null;
    }

    /** @return list<array<string, mixed>> */
    private function lines(Chat $c): array
    {
        return array_values($c->messages()->orderBy('id')->limit(200)->get()->map($this->line(...))->all());
    }

    /** @return array<string, mixed> */
    private function line(Message $m): array
    {
        return ['id' => $m->id, 'who' => $m->who, 'body' => $m->body, 'sure' => $m->sure, 'helped' => $m->helped, 'byClaude' => $m->by === 'claude', ...$m->extra];
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
