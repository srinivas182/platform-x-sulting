<?php

namespace App\Modules\Billing\Http;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Billing\BillingMail;
use App\Modules\Billing\Invoicing;
use App\Modules\Billing\Limits;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Billing\Models\ProposalComment;
use App\Modules\Billing\Models\ProposalTemplate;
use App\Modules\Billing\Papers;
use App\Modules\Billing\StaffNotice;
use App\Modules\Billing\Sums;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Lead;
use App\Modules\Engagements\Models\Engagement;
use App\Modules\Identity\Permission;
use App\Modules\Identity\Role;
use App\Modules\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProposalController
{
    public function __construct(private Limits $limits, private Invoicing $invoicing, private Settings $settings) {}

    /** Someone who only helps to write sees the proposals they were asked about. */
    private function mine(Request $request, ?Proposal $p = null): bool
    {
        $u = $request->user();
        $helps = ! $u instanceof User || ! $u->allows(Permission::BillingView);
        abort_if($p && $helps && $p->drafter_id !== $u?->getKey(), 404);

        return $helps;
    }

    public function index(Request $request): Response
    {
        $helps = $this->mine($request);
        $own = fn ($q) => $q->when($helps, fn ($x) => $x->where('drafter_id', $request->user()?->getKey()));
        $status = $request->string('status')->value();
        $all = Proposal::query()->tap($own)->selectRaw('status, count(*) as n, sum(subtotal_cents - discount_cents) as v')->groupBy('status')->get()->keyBy('status');

        return Inertia::render('hq/proposals', [
            'proposals' => Proposal::query()->tap($own)->with(['lead.person', 'lead.company', 'author'])->when(isset(Proposal::STATUSES[$status]), fn ($q) => $q->where('status', $status))->latest('updated_at')->paginate(30)->withQueryString()->through($this->row(...)),
            'counts' => $all->map(fn ($r): int => (int) $r->getAttribute('n')), 'open' => ((int) ($all->get('sent')?->getAttribute('v') ?? 0)) / 100, 'statuses' => Proposal::STATUSES, 'status' => $status,
        ]);
    }

    public function store(Request $request, Lead $lead): RedirectResponse
    {
        $t = ProposalTemplate::query()->where('service_id', $lead->service_id)->first() ?? ProposalTemplate::query()->whereNull('service_id')->first();
        abort_if($t === null, 409, 'Load the proposal templates first.');
        $lead->load('service');
        $price = $lead->service?->price_approved_at !== null ? (int) $lead->service->price_cents : 0;
        $p = new Proposal([
            'reference' => 'P-'.Str::upper(Str::random(6)), 'token' => Str::random(40), 'lead_id' => $lead->id, 'template_id' => $t->id, 'title' => $lead->service->first_step ?? $t->name, 'terms' => $t->terms, 'valid_days' => (int) $this->settings->get('billing.valid_days'), 'created_by' => $request->user()?->getKey(),
            'content' => [...$t->content, 'lines' => [['text' => $lead->service->first_step ?? 'Our work', 'qty' => 1, 'each' => $price]], 'stages' => [['label' => 'Deposit, to start', 'percent' => 50, 'when' => 'accept', 'on' => null, 'months' => 1], ['label' => 'Final payment, when the work is done', 'percent' => 50, 'when' => 'later', 'on' => null, 'months' => 1]]],
        ]);
        $this->sum($p)->save();
        Activity::log($lead, 'proposal', "Started {$p->reference}", ['file' => ['href' => "/hq/proposals/{$p->id}", 'label' => 'Open the proposal']]);

        return to_route('hq.proposals.show', $p);
    }

    public function show(Request $request, Proposal $proposal): Response
    {
        $helps = $this->mine($request, $proposal);
        $p = $proposal->load(['lead.person', 'lead.company', 'lead.service', 'author', 'approver', 'template.service', 'comments', 'invoices']);

        return Inertia::render('hq/proposal', [
            'proposal' => [...$this->row($p), 'content' => $this->inRand($p), 'terms' => $p->terms, 'discount' => $p->discount, 'vatRate' => $p->vat_rate, 'revision' => $p->revision, 'validDays' => $p->valid_days, 'token' => $p->token,
                'sums' => ['subtotal' => $p->subtotal_cents / 100, 'discount' => $p->discount_cents / 100, 'vat' => $p->vat_cents / 100, 'total' => $p->total_cents / 100],
                'why' => $this->limits->why($p), 'cleared' => $this->limits->cleared($p), 'approver' => $p->approved_hash === $p->fingerprint() ? $p->approver?->name : null, 'note' => $p->review_note,
                'signature' => $p->signature ? [...collect($p->signature)->only(['name', 'role', 'at'])->all(), 'hash' => $p->signed_hash] : null, 'declined' => $p->declined_reason, 'public' => (bool) $p->lead->company?->is_public_sector],
            'comments' => $p->comments->map(fn (ProposalComment $c): array => ['id' => $c->id, 'mine' => ! $c->from_client, 'name' => $c->name, 'body' => $c->body, 'when' => $c->created_at->toIso8601String()]),
            'drafter' => $p->drafter_id, 'helpers' => $helps ? [] : User::query()->whereNull('suspended_at')->whereJsonContains('roles', Role::Consultant->value)->orderBy('name')->get(['id', 'name']),
            'work' => $helps ? null : Engagement::query()->where('proposal_id', $p->id)->value('id'),
            'invoices' => $helps ? [] : $p->invoices->map(fn (Invoice $i): array => ['id' => $i->id, 'number' => $i->number, 'label' => $i->label, 'total' => $i->total_cents / 100, 'state' => $i->shown(), 'on' => $i->send_on?->format('Y-m-d')]),
            'states' => Invoice::STATES, 'missing' => $this->invoicing->missing(), 'hasEmail' => $p->lead->person->email !== null,
        ]);
    }

    public function helper(Request $request, Proposal $proposal): RedirectResponse
    {
        $d = $request->validate(['drafter_id' => 'nullable|integer']);
        $u = empty($d['drafter_id']) ? null : User::query()->whereNull('suspended_at')->whereJsonContains('roles', Role::Consultant->value)->whereKey((int) $d['drafter_id'])->firstOrFail();
        $proposal->update(['drafter_id' => $u?->id]);
        if ($u) {
            rescue(fn () => Mail::to($u->email)->queue(new StaffNotice("Please help with {$proposal->reference}", "/hq/proposals/{$proposal->id}")));
        }
        Audit::record('Proposals', 'asked for help', $u ? "Asked {$u->name} to help with {$proposal->reference}" : "Nobody helps with {$proposal->reference} now", $proposal);

        return back()->with('success', $u ? "{$u->name} can write on this proposal now." : 'Saved.');
    }

    public function save(Request $request, Proposal $proposal): RedirectResponse
    {
        $this->mine($request, $proposal);
        $this->open($proposal);
        $list = 'array|max:30';
        $d = $request->validate([
            'title' => 'required|string|max:160', 'revision' => 'required|integer', 'discount' => 'required|numeric|min:0|max:100|decimal:0,2', 'valid_days' => 'required|integer|min:1|max:120', 'terms' => 'required|string|max:20000',
            'content.summary' => 'required|string|max:2000', 'content.scope' => "required|{$list}", 'content.scope.*' => 'required|string|max:300', 'content.exclusions' => $list, 'content.exclusions.*' => 'required|string|max:300', 'content.assumptions' => $list, 'content.assumptions.*' => 'required|string|max:300',
            'content.timeline' => $list, 'content.timeline.*.title' => 'required|string|max:120', 'content.timeline.*.text' => 'nullable|string|max:400',
            'content.lines' => 'required|array|min:1|max:30', 'content.lines.*.text' => 'required|string|max:200', 'content.lines.*.qty' => 'required|integer|min:1|max:999', 'content.lines.*.each' => 'required|numeric|min:0|max:100000000|decimal:0,2', 'content.lines.*.cost' => 'sometimes|boolean',
            'content.stages' => 'required|array|min:1|max:12', 'content.stages.*.label' => 'required|string|max:120', 'content.stages.*.percent' => 'required|numeric|min:0.01|max:100', 'content.stages.*.when' => ['required', Rule::in(['accept', 'later', 'date', 'monthly'])], 'content.stages.*.on' => 'nullable|required_if:content.stages.*.when,date|date_format:Y-m-d', 'content.stages.*.months' => 'required|integer|min:1|max:36',
        ], ['content.scope.required' => 'Say what is included.', 'content.*.*.required' => 'Fill this in or remove the line.', 'content.lines.*.text.required' => 'Describe this line.', 'content.timeline.*.title.required' => 'Name this step.', 'content.stages.*.label.required' => 'Name this payment.', 'content.stages.*.on.required_if' => 'Choose a date.', 'content.summary.required' => 'Write a short summary.']);
        if ($d['revision'] !== $proposal->revision) {
            throw ValidationException::withMessages(['title' => 'Someone else changed this proposal. Copy anything you need, then reload.']);
        }
        if (abs(array_sum(array_column($d['content']['stages'], 'percent')) - 100) > 0.001) {
            throw ValidationException::withMessages(['stages' => 'The payments must add up to 100%.']);
        }
        $d['content']['lines'] = array_map(fn (array $l): array => ['text' => $l['text'], 'qty' => (int) $l['qty'], 'each' => (int) round($l['each'] * 100), ...(empty($l['cost']) ? [] : ['cost' => true])], array_values($d['content']['lines']));
        $d['content']['stages'] = array_map(fn (array $s): array => ['label' => $s['label'], 'percent' => (float) $s['percent'], 'when' => $s['when'], 'on' => $s['when'] === 'date' ? $s['on'] : null, 'months' => $s['when'] === 'monthly' ? (int) $s['months'] : 1], array_values($d['content']['stages']));
        $d['content']['timeline'] = array_map(fn (array $s): array => ['title' => $s['title'], 'text' => (string) ($s['text'] ?? '')], array_values($d['content']['timeline'] ?? []));
        $d['content'] += ['exclusions' => [], 'assumptions' => []];
        $proposal->fill(['title' => $d['title'], 'terms' => $d['terms'], 'discount' => $d['discount'], 'valid_days' => $d['valid_days'], 'content' => $d['content'], 'revision' => $proposal->revision + 1, 'status' => 'draft']);
        $this->sum($proposal)->save();

        return back()->with('success', 'Saved.');
    }

    /** Asks for approval, or sends it if nothing needs approval. */
    public function send(Request $request, Proposal $proposal): RedirectResponse
    {
        $this->open($proposal);
        $proposal->load(['lead.person', 'template.service', 'author']);
        // The VAT position on the day it goes out is the one the client sees.
        $this->sum($proposal);
        if ($proposal->total_cents <= 0) {
            throw ValidationException::withMessages(['send' => 'Add a price first.']);
        }
        if ($m = $this->invoicing->missing()) {
            throw ValidationException::withMessages(['send' => $m]);
        }
        if (! $this->limits->cleared($proposal)) {
            $proposal->fill(['status' => 'review', 'review_note' => null])->save();
            Audit::record('Proposals', 'asked for approval', "Asked for approval of {$proposal->reference}", $proposal);
            User::query()->whereNull('suspended_at')->get()->filter(fn (User $u): bool => $u->allows(Permission::ProposalsApprove) && ! $u->is($request->user()))->each(fn (User $u) => rescue(fn () => Mail::to($u->email)->queue(new StaffNotice("{$proposal->reference} needs your approval", "/hq/proposals/{$proposal->id}"))));

            return back()->with('success', 'Sent for approval.');
        }
        if (! $proposal->lead->person->email) {
            throw ValidationException::withMessages(['send' => 'Add the client’s email address first.']);
        }
        $proposal->fill(['status' => 'sent', 'sent_at' => now(), 'valid_until' => now('Africa/Johannesburg')->addDays($proposal->valid_days)->format('Y-m-d'), 'declined_reason' => null])->save();
        $lead = $proposal->lead;
        if ($lead->isOpen() && $lead->stage !== 'proposal') {
            $lead->update(['stage' => 'proposal', 'stage_at' => now(), 'first_reply_at' => $lead->first_reply_at ?? now()]);
        }
        $lead->update(['value_cents' => $proposal->subtotal_cents - $proposal->discount_cents]);
        Activity::log($lead, 'proposal', "Sent {$proposal->reference} for ".Sums::rand($proposal->total_cents), ['file' => ['href' => "/hq/proposals/{$proposal->id}", 'label' => 'Open the proposal']]);
        Audit::record('Proposals', 'sent', "Sent {$proposal->reference} for ".Sums::rand($proposal->total_cents), $proposal, money: true);
        rescue(fn () => Mail::to($lead->person->email)->queue(new BillingMail('proposal', $proposal->id)));

        return back()->with('success', 'Sent to the client.');
    }

    public function decide(Request $request, Proposal $proposal): RedirectResponse
    {
        $d = $request->validate(['yes' => 'required|boolean', 'note' => 'nullable|required_if:yes,false|string|max:500', 'revision' => 'required|integer'], ['note.required_if' => 'Say what needs to change.']);
        if ($proposal->status !== 'review' || $d['revision'] !== $proposal->revision) {
            throw ValidationException::withMessages(['note' => 'This proposal changed since you opened it. Reload and read it again.']);
        }
        $proposal->update(['status' => 'draft', 'review_note' => $d['note'] ?? null, 'approved_by' => $d['yes'] ? $request->user()?->getKey() : null, 'approved_hash' => $d['yes'] ? $proposal->fingerprint() : null]);
        Audit::record('Proposals', $d['yes'] ? 'approved' : 'sent back', ($d['yes'] ? 'Approved ' : 'Sent back ')."{$proposal->reference} at ".Sums::rand($proposal->total_cents), $proposal, isset($d['note']) ? ['Note' => ['from' => null, 'to' => $d['note']]] : [], true);
        $proposal->load('author');
        if (! $proposal->author->is($request->user())) {
            rescue(fn () => Mail::to($proposal->author->email)->queue(new StaffNotice($proposal->reference.($d['yes'] ? ' is approved' : ' needs a change'), "/hq/proposals/{$proposal->id}")));
        }

        return back()->with('success', $d['yes'] ? 'Approved. It can go to the client now.' : 'Sent back with your note.');
    }

    public function reopen(Proposal $proposal): RedirectResponse
    {
        if (! in_array($proposal->status, ['sent', 'declined', 'expired'], true)) {
            throw ValidationException::withMessages(['send' => 'This proposal cannot be changed.']);
        }
        $proposal->update(['status' => 'draft', 'revision' => $proposal->revision + 1]);
        Audit::record('Proposals', 'reopened', "Opened {$proposal->reference} for changes", $proposal);

        return back()->with('success', 'You can change it now. The client sees that a new version is coming.');
    }

    public function reply(Request $request, Proposal $proposal): RedirectResponse
    {
        $d = $request->validate(['body' => 'required|string|max:3000']);
        $proposal->comments()->create(['from_client' => false, 'name' => $request->user()->name ?? '', 'body' => $d['body'], 'created_at' => now()]);
        $proposal->load('lead.person');
        if ($proposal->lead->person->email) {
            rescue(fn () => Mail::to($proposal->lead->person->email)->queue(new BillingMail('reply', $proposal->id)));
        }

        return back()->with('success', 'Your answer is sent.');
    }

    public function pdf(Request $request, Papers $papers, Proposal $proposal): HttpResponse
    {
        $this->mine($request, $proposal);

        return self::file($proposal, $papers);
    }

    public function templates(): Response
    {
        return Inertia::render('hq/proposal-templates', ['templates' => ProposalTemplate::query()->with('service')->get()->sortBy('service.position')->values()->map(fn (ProposalTemplate $t): array => ['id' => $t->id, 'name' => $t->service->name ?? $t->name, 'content' => $t->content, 'terms' => $t->terms, 'checkedBy' => $t->terms_checked_by, 'checkedAt' => $t->terms_checked_at?->toIso8601String()])]);
    }

    public function saveTemplate(Request $request, ProposalTemplate $template): RedirectResponse
    {
        $d = $request->validate(['content.summary' => 'required|string|max:2000', 'content.scope' => 'required|array|max:30', 'content.scope.*' => 'string|max:300', 'content.exclusions' => 'array|max:30', 'content.exclusions.*' => 'string|max:300', 'content.assumptions' => 'array|max:30', 'content.assumptions.*' => 'string|max:300', 'terms' => 'required|string|max:20000', 'checked_by' => 'nullable|string|max:160', 'all' => 'boolean']);
        $terms = trim($d['terms']);
        $same = $terms === trim($template->terms);
        // New wording has to be checked again. A name records who checked it.
        $by = $d['checked_by'] ?? null;
        $check = $by ? ['terms_checked_by' => $by, 'terms_checked_at' => $same && $by === $template->terms_checked_by ? $template->terms_checked_at : now()] : ['terms_checked_by' => null, 'terms_checked_at' => null];
        $template->update(['content' => [...$template->content, ...$d['content']], 'terms' => $terms, ...$check]);
        if (! empty($d['all'])) {
            ProposalTemplate::query()->update(['terms' => $terms, ...$check]);
        }
        Audit::record('Proposals', 'changed', 'Changed the template for '.($template->service->name ?? $template->name).($same ? '' : ', with new terms').($by ? ". Terms checked by {$by}" : ''), $template);

        return back()->with('success', 'Saved. Proposals already made stay as they are.');
    }

    public static function file(Proposal $p, Papers $papers): HttpResponse
    {
        // A signed proposal is always the stored copy, never a new one.
        $pdf = $p->signed_path ? (string) Storage::disk('local')->get($p->signed_path) : $papers->proposal($p);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$p->reference.($p->signed_path ? '-signed' : '').'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    private function open(Proposal $p): void
    {
        if (! in_array($p->status, ['draft', 'review'], true)) {
            throw ValidationException::withMessages(['send' => 'Open it for changes first.']);
        }
    }

    private function sum(Proposal $p): Proposal
    {
        $p->vat_rate = $this->invoicing->vatRate();
        $s = Sums::total($p->content['lines'], $p->discount, $p->vat_rate);
        $p->fill(['subtotal_cents' => $s['subtotal'], 'discount_cents' => $s['discount'], 'vat_cents' => $s['vat'], 'total_cents' => $s['total']]);

        return $p;
    }

    /** @return array<string, mixed> */
    private function inRand(Proposal $p): array
    {
        return [...$p->content, 'lines' => array_map(fn (array $l): array => [...$l, 'each' => $l['each'] / 100], $p->content['lines'])];
    }

    /** @return array<string, mixed> */
    private function row(Proposal $p): array
    {
        return ['id' => $p->id, 'reference' => $p->reference, 'title' => $p->title, 'status' => $p->status, 'name' => $p->lead->person->name, 'company' => $p->lead->company?->name, 'leadId' => $p->lead_id, 'value' => ($p->subtotal_cents - $p->discount_cents) / 100, 'by' => $p->author->name, 'sent' => $p->sent_at?->toIso8601String(), 'until' => $p->valid_until?->format('Y-m-d'), 'opened' => $p->opened_at?->toIso8601String(), 'opens' => $p->opens, 'updated' => $p->updated_at->toIso8601String()];
    }
}
