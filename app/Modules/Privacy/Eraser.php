<?php

namespace App\Modules\Privacy;

use App\Modules\Agents\Models\Agent;
use App\Modules\Api\Tell;
use App\Modules\Audit\Audit;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Commissions\Models\Commission;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Engagements\Models\Engagement;
use App\Modules\Engagements\Models\Member;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Permission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Deletes what we hold about a person. Papers the law makes us keep stay, and nothing else points back to them.
 * It cannot be undone.
 */
final class Eraser
{
    public const string GONE = 'Deleted person';

    /** @return list<string> why it cannot happen yet */
    public function waits(Found $f): array
    {
        $open = Engagement::query()->whereNull('closed_at')->where(fn ($q) => $q->whereIn('lead_id', $f->leads)->orWhereHas('members', fn ($m) => $m->whereNull('ended_at')->where(fn ($w) => $w->whereIn('email', $f->emails)->when($f->user, fn ($x) => $x->orWhere('user_id', $f->user?->id)))))->exists();

        return array_values(array_filter([
            $f->user?->allows(Permission::HqAccess) ? 'They work here. Remove their access under People first.' : null,
            $open ? 'They take part in client work that is still open. Close it or remove them first.' : null,
            Invoice::query()->whereIn('lead_id', $f->leads)->whereIn('state', ['issued', 'part'])->exists() ? 'An invoice is not settled yet.' : null,
            Commission::query()->whereIn('person_id', $f->people)->whereIn('status', ['waiting', 'ready', 'approved'])->exists() ? 'Commission is still open. Pay it or cancel it first.' : null,
            Agent::query()->whereIn('person_id', $f->people)->whereIn('status', ['active', 'training'])->exists() ? 'They are an agent. Suspend them first, so their leads move to someone else.' : null,
        ]));
    }

    /** @return list<string> what stays, and why */
    public function stays(Found $f): array
    {
        return array_values(array_filter([
            Invoice::query()->whereIn('lead_id', $f->leads)->whereNotNull('number')->exists() ? 'Invoices, payments and the accounting record, with the name on the invoice. Tax law asks us to keep them.' : null,
            Proposal::query()->whereIn('lead_id', $f->leads)->whereNotNull('accepted_at')->exists() ? 'Signed proposals, as proof of what was agreed.' : null,
            DB::table('payout_items')->whereIn('person_id', $f->people)->exists() ? 'Payouts and statements, with the name and bank details they were paid to. Tax law asks us to keep them.' : null,
            Engagement::query()->whereIn('lead_id', $f->leads)->exists() ? 'Work papers and results that belong to the client company. Their name is taken off.' : null,
            'History lines that name them. Nobody can change history, and it protects everyone if there is a dispute.',
            'The company record, if other people or papers belong to it.',
            'Copies in backups, until each backup is too old and is deleted.',
        ]));
    }

    public function erase(Found $f, string $reason): void
    {
        if ($w = $this->waits($f)) {
            throw ValidationException::withMessages(['erase' => $w[0]]);
        }
        $files = [];
        DB::transaction(function () use ($f, $reason, &$files): void {
            $notes = Activity::query()->where(fn ($q) => $q->whereIn('person_id', $f->people)->orWhereIn('lead_id', $f->leads));
            $files = [...$files, ...(clone $notes)->where('kind', 'file')->get()->map(fn (Activity $a): ?string => $a->file['path'] ?? null)->all()];
            $notes->delete();
            // Check answers and calls go with the message they belong to.
            Enquiry::query()->where(fn ($q) => $q->whereIn('person_id', $f->people)->orWhereIn('email', $f->emails))->delete();
            DB::table('chats')->whereIn('lead_id', $f->leads)->delete();
            $runs = DB::table('workflow_runs')->whereIn('lead_id', $f->leads)->pluck('id');
            DB::table('workflow_logs')->whereIn('run_id', $runs)->delete();
            DB::table('workflow_runs')->whereIn('id', $runs)->whereIn('status', ['going', 'waiting', 'asking'])->update(['status' => 'ended', 'reason' => 'Their information was deleted', 'ended_at' => now(), 'wake_at' => null]);

            $drafts = Invoice::query()->whereIn('lead_id', $f->leads)->whereNull('number')->whereNotIn('id', Payment::query()->select('invoice_id'))->pluck('id');
            Invoice::query()->whereKey($drafts)->delete();
            Proposal::query()->whereIn('lead_id', $f->leads)->whereNull('accepted_at')->whereNotIn('id', Invoice::query()->whereNotNull('proposal_id')->select('proposal_id'))->whereNotIn('id', Engagement::query()->whereNotNull('proposal_id')->select('proposal_id'))->delete();
            DB::table('proposal_comments')->whereIn('proposal_id', Proposal::query()->whereIn('lead_id', $f->leads)->select('id'))->where('from_client', true)->update(['name' => self::GONE]);
            Lead::query()->whereIn('id', $f->leads)->toBase()->update(['lost_reason' => null, 'score_why' => '[]', 'company_id' => null]);

            DB::table('outbox')->whereIn('person_id', $f->people)->update(['content' => '{}', 'external_id' => null]);
            DB::table('outbox')->whereIn('person_id', $f->people)->where('status', 'queued')->update(['status' => 'skipped', 'reason' => 'Their information was deleted']);
            DB::table('agent_claims')->whereIn('person_id', $f->people)->update(['details' => '{}', 'note' => null]);
            foreach (Agent::query()->whereIn('person_id', $f->people)->get() as $a) {
                $files[] = $a->contract['path'] ?? null;
                $a->update(['about' => null, 'area' => null, 'check_note' => null, 'contract' => null, 'reason' => null, 'user_id' => null]);
            }
            DB::table('payees')->whereIn('person_id', $f->people)->whereNotIn('person_id', DB::table('payout_items')->select('person_id'))->delete();
            DB::table('share_links')->whereIn('person_id', $f->people)->update(['show_name' => false, 'paused_at' => now(), 'paused_reason' => 'Their information was deleted', 'user_id' => null]);

            $members = Member::query()->where(fn ($q) => $q->whereIn('email', $f->emails)->when($f->user, fn ($x) => $x->orWhere('user_id', $f->user?->id)))->pluck('id');
            DB::table('engagement_messages')->whereIn('member_id', $members)->update(['name' => self::GONE]);
            Member::query()->whereKey($members)->get()->each(fn (Member $m) => $m->forceFill(['name' => self::GONE, 'email' => "deleted-{$m->id}@invalid", 'job' => null, 'ended_at' => $m->ended_at ?? now()])->saveQuietly());
            // The note of a merge holds old details. Without it the merge can no longer be undone, which is right.
            DB::table('crm_merges')->where('type', 'person')->where(fn ($q) => $q->whereIn('keeper_id', $f->people)->orWhereIn('gone_id', $f->people))->update(['before' => '{}', 'undone_at' => DB::raw('coalesce(undone_at, now())')]);

            foreach ($f->emails as $e) {
                DB::table('erased_contacts')->insertOrIgnore(['hash' => self::hash($e), 'created_at' => now()]);
            }
            DB::table('invitations')->whereIn('email', $f->emails)->update(['name' => self::GONE, 'email' => 'deleted@invalid', 'withdrawn_at' => DB::raw('coalesce(withdrawn_at, now())')]);
            DB::table('password_reset_tokens')->whereIn('email', $f->emails)->delete();
            if ($f->user) {
                DB::table('sessions')->where('user_id', $f->user->id)->delete();
                $f->user->forceFill(['name' => self::GONE, 'email' => "deleted-{$f->user->id}@invalid", 'password' => Str::random(64), 'remember_token' => null, 'job_title' => null, 'roles' => [], 'suspended_at' => now(), 'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->saveQuietly();
            }
            Person::query()->whereIn('id', $f->people)->get()->each(function (Person $p): void {
                $p->update(['name' => self::GONE, 'email' => null, 'other_emails' => [], 'phone' => null, 'job' => null, 'company_id' => null, 'may_market' => false, 'permission_note' => null, 'may_whatsapp' => false, 'whatsapp_note' => null]);
            });
            foreach ($f->people as $id) {
                // Systems that copied this person from us must delete their copy too.
                Tell::about('person.deleted', ['person_id' => (string) $id]);
            }
            Audit::record('Privacy', 'deleted', "Deleted a person’s information. {$reason}");
        });
        // Files go last. If the database had refused, they would still be there.
        Storage::disk('local')->delete(array_values(array_filter($files)));
    }

    public static function hash(string $email): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($email)), (string) config('app.key'));
    }

    public static function erased(?string $email): bool
    {
        return $email !== null && DB::table('erased_contacts')->where('hash', self::hash($email))->exists();
    }

    /**
     * People we have not heard from for the agreed number of months, who owe nothing and are owed nothing.
     *
     * @return list<int>
     */
    public function old(int $months): array
    {
        if ($months < 1) {
            return [];
        }
        $at = now()->subMonths($months);

        return array_values(Person::query()->current()->where('created_at', '<', $at)->where('name', '!=', self::GONE)
            ->whereNotIn('id', Activity::query()->whereNotNull('person_id')->where('happened_at', '>=', $at)->select('person_id'))
            ->whereDoesntHave('leads', fn ($q) => $q->where('stage', 'won')->orWhere('created_at', '>=', $at)->orWhereHas('activities', fn ($a) => $a->where('happened_at', '>=', $at)))
            ->whereNotIn('id', Agent::query()->select('person_id'))->whereNotIn('id', Commission::query()->select('person_id'))
            ->where('may_market', false)->where('may_whatsapp', false)->limit(200)->pluck('id')->map(fn ($i): int => (int) $i)->all());
    }
}
