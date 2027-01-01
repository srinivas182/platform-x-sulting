<?php

namespace App\Modules\Commissions\Http;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Commissions\Models\Commission;
use App\Modules\Commissions\Models\Note;
use App\Modules\Commissions\Models\Payee;
use App\Modules\Commissions\Models\Payout;
use App\Modules\Commissions\Models\PayoutItem;
use App\Modules\Commissions\Notice;
use App\Modules\Commissions\Paying;
use App\Modules\Commissions\Review;
use App\Modules\Identity\Permission;
use App\Modules\Sharing\Programme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Commission and payouts in HQ. */
class CommissionController
{
    public function __construct(private Paying $paying) {}

    public function index(Request $request, Programme $programme): Response
    {
        $show = $request->string('show')->value() ?: 'ready';
        $sum = fn (string ...$s): float => (int) Commission::query()->whereIn('status', $s)->sum('amount_cents') / 100;
        $asked = fn ($q) => $q->whereHas('notes', fn ($n) => $n->whereRaw('commission_notes.id = (select max(id) from commission_notes m where m.commission_id = commissions.id)')->where('from_team', false));

        return Inertia::render('hq/commissions', [
            'lines' => Commission::query()->with(['person', 'referral', 'lead.person', 'lead.company', 'invoice', 'notes', 'item'])->when(isset(Commission::STATUSES[$show]), fn ($q) => $q->where('status', $show))->when($show === 'asked', $asked)->latest('id')->paginate(50)->withQueryString()->through(fn (Commission $c): array => [
                'id' => $c->id, 'name' => $c->person->name, 'role' => $c->role, 'kind' => $c->kind, 'client' => $c->lead->company->name ?? $c->lead->person->name, 'invoice' => $c->invoice->number, 'invoiceId' => $c->invoice_id, 'paid' => $c->paid_cents / 100, 'amount' => $c->amount_cents / 100, 'formula' => $c->formula(), 'status' => $c->status, 'from' => $c->available_on->format('Y-m-d'), 'stop' => in_array($c->status, ['waiting', 'ready'], true) ? Review::stop($c) : null, 'held' => $c->held, 'by' => $c->approved_by,
                'notes' => $c->notes->sortBy('id')->values()->map(fn (Note $n): array => ['id' => $n->id, 'mine' => $n->from_team, 'name' => $n->name, 'body' => $n->body, 'when' => $n->created_at->toIso8601String()]),
            ]),
            'sums' => ['waiting' => $sum('waiting'), 'ready' => $sum('ready'), 'approved' => $sum('approved'), 'paid' => $sum('paid')], 'statuses' => Commission::STATUSES, 'show' => $show,
            'asked' => Commission::query()->tap($asked)->count(), 'open' => $programme->open(),
        ]);
    }

    public function approve(Request $request, Review $review): RedirectResponse
    {
        $d = $request->validate(['ids' => 'required|array|min:1|max:200', 'ids.*' => 'integer'], ['ids.required' => 'Choose at least one line.']);
        $n = $review->approve(array_values(array_map(intval(...), $d['ids'])), $this->user($request));

        return back()->with('success', $n === 1 ? 'One line is approved.' : "{$n} lines are approved.");
    }

    public function hold(Request $request, Commission $commission): RedirectResponse
    {
        $d = $request->validate(['hold' => 'required|boolean', 'reason' => 'nullable|required_if:hold,true|string|max:300'], ['reason.required_if' => 'Say why. The person sees it.']);
        if (! in_array($commission->status, ['waiting', 'ready'], true)) {
            throw ValidationException::withMessages(['approve' => 'This line was already approved.']);
        }
        $commission->update(['held' => $d['hold'] ? $d['reason'] : null]);
        Audit::record('Commission', $d['hold'] ? 'held' : 'released', ($d['hold'] ? 'Put a commission line on hold' : 'Released a commission line')." for {$commission->person->name}", $commission, isset($d['reason']) ? ['Reason' => ['from' => null, 'to' => $d['reason']]] : [], true);

        return back()->with('success', $d['hold'] ? 'On hold.' : 'Released.');
    }

    public function answer(Request $request, Commission $commission): RedirectResponse
    {
        $d = $request->validate(['body' => 'required|string|max:2000'], ['body.required' => 'Write your answer first.']);
        $commission->notes()->create(['from_team' => true, 'name' => $this->user($request)->name, 'body' => $d['body'], 'created_at' => now()]);
        Notice::send($commission->person_id, 'We answered your question about your earnings');

        return back()->with('success', 'Your answer is sent.');
    }

    public function payouts(Request $request): Response
    {
        $u = $this->user($request);

        return Inertia::render('hq/payouts', [
            'people' => array_map(fn (array $p): array => ['id' => $p['person'], 'name' => $p['name'], 'amount' => $p['cents'] / 100, 'stop' => $p['stop'], 'last4' => $p['payee']?->last4], $this->paying->people()),
            'details' => Payee::query()->with('person')->where('status', 'new')->oldest('updated_at')->get()->map(fn (Payee $p): array => ['id' => $p->id, 'person' => $p->person->name, 'name' => $p->legal_name, 'kind' => $p->kind, 'bank' => $p->bank, 'branch' => $p->branch, 'last4' => $p->last4, 'type' => $p->account_type, 'tax' => $p->tax_number !== null, 'vat' => $p->vat_number, 'shared' => $p->shared()]),
            'payouts' => Payout::query()->with(['preparer', 'approver', 'items'])->latest('id')->limit(60)->get()->map(fn (Payout $p): array => ['id' => $p->id, 'number' => $p->number, 'status' => $p->status, 'people' => $p->items->count(), 'net' => (int) $p->items->sum('net_cents') / 100, 'by' => $p->preparer->name, 'approver' => $p->approver?->name, 'when' => $p->created_at->toIso8601String()]),
            'statuses' => Payout::STATUSES, 'minimum' => $this->paying->minimum() / 100, 'may' => ['prepare' => $u->allows(Permission::CommissionsPrepare), 'approve' => $u->allows(Permission::CommissionsApprove)],
        ]);
    }

    public function prepare(Request $request): RedirectResponse
    {
        return to_route('hq.payouts.show', $this->paying->prepare($this->user($request)))->with('success', 'Prepared. Someone else must approve it.');
    }

    public function payout(Request $request, Payout $payout): Response
    {
        $u = $this->user($request);
        $p = $payout->load(['preparer', 'approver', 'items.person', 'items.lines']);

        return Inertia::render('hq/payout', [
            'payout' => ['id' => $p->id, 'number' => $p->number, 'status' => $p->status, 'by' => $p->preparer->name, 'approver' => $p->approver?->name, 'when' => $p->created_at->toIso8601String(), 'approvedAt' => $p->approved_at?->toIso8601String(), 'fileAt' => $p->file_at?->toIso8601String(), 'reason' => $p->reason],
            'items' => $p->items->sortByDesc('net_cents')->values()->map(fn (PayoutItem $i): array => ['id' => $i->id, 'name' => $i->person->name, 'statement' => $i->statement, 'gross' => $i->gross_cents / 100, 'tax' => $i->tax_cents / 100, 'withhold' => $i->withhold, 'net' => $i->net_cents / 100, 'last4' => $i->last4, 'bank' => $i->bank['bank'], 'lines' => $i->lines->count(), 'status' => $i->status, 'paidOn' => $i->paid_on?->format('Y-m-d'), 'problem' => $i->problem]),
            'statuses' => Payout::STATUSES, 'mine' => $p->prepared_by === $u->id, 'may' => ['prepare' => $u->allows(Permission::CommissionsPrepare), 'approve' => $u->allows(Permission::CommissionsApprove)],
        ]);
    }

    public function decide(Request $request, Payout $payout): RedirectResponse
    {
        $this->paying->approve($payout, $this->user($request));

        return back()->with('success', 'Approved. Download the bank file next.');
    }

    public function cancel(Request $request, Payout $payout): RedirectResponse
    {
        $d = $request->validate(['reason' => 'required|string|max:300'], ['reason.required' => 'Say why. It is kept in the history.']);
        $this->paying->cancel($payout, $d['reason']);

        return to_route('hq.payouts')->with('success', 'Cancelled. Everything went back to the list.');
    }

    /** The only place where full account numbers leave the platform. Every download is recorded. */
    public function file(Payout $payout): StreamedResponse
    {
        abort_unless($payout->status === 'approved', 409);
        $payout->update(['file_at' => $payout->file_at ?? now()]);
        Audit::record('Commission', 'downloaded', "Downloaded the bank file of {$payout->number}", $payout, money: true);
        $items = $payout->items()->where('status', 'waiting')->orderBy('id')->get();
        $safe = fn (string $v): string => preg_match('/^[=+\-@\t\r]/', $v) ? "'{$v}" : $v;

        return response()->streamDownload(function () use ($items, $safe): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['Account holder', 'Bank', 'Branch code', 'Account number', 'Account type', 'Amount', 'Reference'], escape: '');
            foreach ($items as $i) {
                fputcsv($out, [$safe($i->bank['name']), $safe($i->bank['bank']), $i->bank['branch'], $i->bank['account'], $i->bank['type'], number_format($i->net_cents / 100, 2, '.', ''), $i->statement], escape: '');
            }
            fclose($out);
        }, "{$payout->number}.csv", ['Content-Type' => 'text/csv; charset=utf-8', 'Cache-Control' => 'private, no-store']);
    }

    public function result(Request $request, Payout $payout, PayoutItem $item): RedirectResponse
    {
        abort_if($item->payout_id !== $payout->id, 404);
        $d = $request->validate(['paid' => 'required|boolean', 'on' => 'nullable|required_if:paid,true|date_format:Y-m-d|before_or_equal:today', 'problem' => 'nullable|required_if:paid,false|string|max:300'], ['on.required_if' => 'Choose the day it was paid.', 'problem.required_if' => 'Say what the bank told you.']);
        $this->paying->result($item, (bool) $d['paid'], isset($d['on']) ? Carbon::parse($d['on']) : null, $d['problem'] ?? null);

        return back()->with('success', $d['paid'] ? 'Marked as paid. Their statement is ready.' : 'Marked as failed. The amount goes back to their balance.');
    }

    /** Marks everyone still waiting as paid on one day. */
    public function allPaid(Request $request, Payout $payout): RedirectResponse
    {
        $d = $request->validate(['on' => 'required|date_format:Y-m-d|before_or_equal:today']);
        foreach ($payout->items()->where('status', 'waiting')->get() as $i) {
            $this->paying->result($i, true, Carbon::parse($d['on']), null);
        }

        return back()->with('success', 'Everyone is marked as paid.');
    }

    public function statement(PayoutItem $item): HttpResponse
    {
        return EarningsController::paper($item);
    }

    public function payee(Request $request, Payee $payee): RedirectResponse
    {
        $d = $request->validate(['ok' => 'required|boolean', 'withhold' => 'nullable|required_if:ok,true|numeric|min:0|max:60|decimal:0,2', 'note' => 'nullable|required_if:ok,false|string|max:300'], ['withhold.required_if' => 'Enter the tax to hold back. Use 0 if your accountant says none.', 'note.required_if' => 'Say what is wrong. The person sees it.']);
        if ($d['ok'] && $payee->shared() && empty($d['note'])) {
            throw ValidationException::withMessages(['note' => 'Someone else uses this account. Say why that is in order.']);
        }
        $payee->update(['status' => $d['ok'] ? 'ok' : 'refused', 'withhold' => $d['ok'] ? $d['withhold'] : null, 'note' => $d['note'] ?? null, 'checked_by' => $this->user($request)->name, 'checked_at' => now()]);
        Audit::record('Commission', $d['ok'] ? 'checked' : 'refused', ($d['ok'] ? 'Checked' : 'Did not accept')." the bank details of {$payee->person->name}", $payee, isset($d['note']) ? ['Note' => ['from' => null, 'to' => $d['note']]] : [], true);
        if (! $d['ok']) {
            Notice::send($payee->person_id, 'Please correct your bank details');
        }

        return back()->with('success', $d['ok'] ? 'Checked. They can be paid.' : 'They have been asked to correct it.');
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
