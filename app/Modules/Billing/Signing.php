<?php

namespace App\Modules\Billing;

use App\Modules\Audit\Audit;
use App\Modules\Billing\Events\ProposalAccepted;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Crm\Models\Activity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Accepts a proposal once, keeps the exact copy that was signed, and sends the first invoice. */
final class Signing
{
    public function __construct(private Papers $papers, private Invoicing $invoicing) {}

    public function accept(Proposal $proposal, string $seen, string $name, string $role, string $ip, string $agent): void
    {
        DB::transaction(function () use ($proposal, $seen, $name, $role, $ip, $agent): void {
            $p = Proposal::query()->with(['lead.person', 'lead.company', 'author'])->whereKey($proposal->id)->lockForUpdate()->firstOrFail();
            if ($p->status === 'accepted') {
                return;
            }
            if ($p->status !== 'sent' || $p->isExpired()) {
                throw ValidationException::withMessages(['sign' => 'This proposal is no longer open. Write to us and we will send a fresh one.']);
            }
            // They must sign exactly what was on their screen.
            if (! hash_equals($p->fingerprint(), $seen)) {
                throw ValidationException::withMessages(['sign' => 'We changed this proposal while you were reading. Reload the page and read it again before you sign.']);
            }
            $p->fill(['status' => 'accepted', 'accepted_at' => now(), 'signature' => ['name' => $name, 'role' => $role, 'ip' => $ip, 'agent' => mb_substr($agent, 0, 300), 'at' => now()->toIso8601String()], 'signed_hash' => $p->fingerprint()]);
            $path = "proposals/{$p->reference}-signed.pdf";
            $pdf = $this->papers->proposal($p);
            Storage::disk('local')->put($path, $pdf);
            $p->signed_path = $path;
            $p->save();
            if (! in_array($p->lead->stage, ['won'], true)) {
                $p->lead->update(['stage' => 'won', 'stage_at' => now(), 'lost_reason' => null, 'value_cents' => $p->subtotal_cents - $p->discount_cents]);
            }
            Activity::log($p->lead, 'proposal', "{$name} accepted {$p->reference}", ['by_name' => $name, 'file' => ['href' => "/hq/proposals/{$p->id}", 'label' => 'Open the proposal']]);
            Audit::record('Money', 'accepted', "{$p->reference} was accepted online", $p, ['Copy' => ['from' => null, 'to' => hash('sha256', $pdf)]], true);
            $this->invoicing->fromProposal($p);
            event(new ProposalAccepted($p->id));
            DB::afterCommit(function () use ($p): void {
                rescue(fn () => $p->lead->person->email ? Mail::to($p->lead->person->email)->queue(new BillingMail('signed', $p->id)) : null);
                rescue(fn () => Mail::to($p->author->email)->queue(new StaffNotice("{$p->reference} was accepted", "/hq/proposals/{$p->id}")));
            });
        });
    }
}
