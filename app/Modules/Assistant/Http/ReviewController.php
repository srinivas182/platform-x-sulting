<?php

namespace App\Modules\Assistant\Http;

use App\Models\User;
use App\Modules\Assistant\Claude;
use App\Modules\Assistant\Library;
use App\Modules\Assistant\Models\Chat;
use App\Modules\Assistant\Models\Message;
use App\Modules\Assistant\Models\ReadyAnswer;
use App\Modules\Audit\Audit;
use App\Modules\Campaigns\Places;
use App\Modules\Identity\Permission;
use App\Modules\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Where HQ sees what visitors asked, and teaches the assistant better answers. */
class ReviewController
{
    public function index(Request $request, Settings $settings, Library $library, Claude $claude): Response
    {
        $tab = in_array($request->string('tab')->value(), ['talks', 'answers'], true) ? $request->string('tab')->value() : 'improve';
        $weak = Message::query()->where('who', 'bot')->whereNull('checked_by')->where(fn ($q) => $q->where('sure', false)->orWhere('helped', false))->whereRelation('chat', 'kind', 'site');
        $since = now()->subDays(30);
        $said = Message::query()->where('who', 'bot')->where('by', '!=', 'rules')->where('created_at', '>=', $since)->whereRelation('chat', 'kind', 'site');

        return Inertia::render('hq/assistant', [
            'tab' => $tab, 'on' => $settings->get('assistant.site') === 'on', 'claude' => $claude->on(), 'keep' => (int) $settings->get('assistant.keep_days'), 'places' => Places::all(),
            'sources' => count($library->all()), 'waiting' => (clone $weak)->count(),
            'numbers' => ['talks' => Chat::query()->where('kind', 'site')->where('created_at', '>=', $since)->count(), 'answered' => (clone $said)->where('sure', true)->count(), 'asked' => (clone $said)->count(), 'handed' => Chat::query()->where('kind', 'site')->where('created_at', '>=', $since)->where('status', 'handed')->count()],
            'weak' => $tab === 'improve' ? $weak->latest('id')->limit(50)->get()->map(fn (Message $m): array => ['id' => $m->id, 'question' => Message::query()->where('chat_id', $m->chat_id)->where('who', 'you')->where('id', '<', $m->id)->latest('id')->value('body') ?? '', 'answer' => $m->body, 'why' => $m->helped === false ? 'The visitor said it did not help' : 'The assistant was not sure', 'when' => $m->created_at->toIso8601String(), 'chat' => $m->chat_id]) : [],
            'talks' => $tab === 'talks' ? Chat::query()->with(['messages' => fn ($q) => $q->orderBy('id')])->where('kind', 'site')->latest('updated_at')->paginate(20)->withQueryString()->through(fn (Chat $c): array => ['id' => $c->id, 'page' => $c->page, 'when' => $c->created_at->toIso8601String(), 'handed' => $c->status === 'handed', 'leadId' => $c->lead_id, 'lines' => $c->messages->map(fn (Message $m): array => ['id' => $m->id, 'who' => $m->who, 'body' => $m->body, 'sure' => $m->sure, 'helped' => $m->helped, 'by' => $m->by])]) : null,
            'answers' => $tab === 'answers' ? ReadyAnswer::query()->orderByRaw('approved_at is not null')->latest('updated_at')->get()->map(fn (ReadyAnswer $a): array => ['id' => $a->id, 'question' => $a->question, 'answer' => $a->answer, 'link' => $a->link, 'by' => $a->written_by, 'approved' => $a->approved_by]) : [],
        ]);
    }

    public function save(Request $request, ?ReadyAnswer $answer = null): RedirectResponse
    {
        $d = $request->validate(['question' => 'required|string|max:200', 'answer' => 'required|string|min:10|max:1200', 'link' => ['nullable', Rule::in(array_column(Places::all(), 'href'))], 'message' => 'nullable|integer'], ['answer.min' => 'Write a full sentence.']);
        $u = $this->user($request);
        $may = $u->allows(Permission::ContentPublish);
        // A changed answer needs a new yes, unless the person who changes it may give it.
        $row = ['question' => $d['question'], 'answer' => $d['answer'], 'link' => $d['link'] ?? null, 'written_by' => $u->name, 'approved_by' => $may ? $u->name : null, 'approved_at' => $may ? now() : null];
        $a = $answer && $answer->exists ? tap($answer)->update($row) : ReadyAnswer::create($row);
        if (! empty($d['message'])) {
            Message::query()->whereKey($d['message'])->update(['checked_by' => $u->name]);
        }
        Audit::record('Assistant', $may ? 'approved' : 'wrote', ($may ? 'Approved' : 'Wrote')." the answer to “{$a->question}”", $a);

        return back()->with('success', $may ? 'The assistant uses this answer from now on.' : 'Saved. An administrator approves it first.');
    }

    public function approve(Request $request, ReadyAnswer $answer): RedirectResponse
    {
        $answer->update(['approved_by' => $this->user($request)->name, 'approved_at' => now()]);
        Audit::record('Assistant', 'approved', "Approved the answer to “{$answer->question}”", $answer);

        return back()->with('success', 'The assistant uses this answer from now on.');
    }

    public function remove(ReadyAnswer $answer): RedirectResponse
    {
        Audit::record('Assistant', 'deleted', "Deleted the answer to “{$answer->question}”");
        $answer->delete();

        return back()->with('success', 'Deleted.');
    }

    /** Nothing to improve here. */
    public function fine(Request $request, Message $message): RedirectResponse
    {
        $message->update(['checked_by' => $this->user($request)->name]);

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
