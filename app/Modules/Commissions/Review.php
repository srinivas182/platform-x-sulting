<?php

namespace App\Modules\Commissions;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Billing\Sums;
use App\Modules\Commissions\Models\Commission;
use App\Modules\Sharing\Models\Referral;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Moves commission from waiting to approved. */
final class Review
{
    /** Lines whose waiting time is over can be approved from today. */
    public function release(): int
    {
        return Commission::query()->where('status', 'waiting')->where('available_on', '<=', now('Africa/Johannesburg')->toDateString())->update(['status' => 'ready', 'updated_at' => now()]);
    }

    /** What stands between this line and approval. Empty means nothing. */
    public static function stop(Commission $c): ?string
    {
        if ($c->held !== null) {
            return "On hold: {$c->held}";
        }
        $r = $c->referral;
        if ($r === null) {
            return null;
        }

        return match (true) {
            $r->review === 'review' => 'The referral must be checked first.',
            $r->review === 'refused' => 'The referral was refused.',
            $r->declaration === null => 'They have not answered the two questions yet.',
            default => null,
        };
    }

    /** @param list<int> $ids */
    public function approve(array $ids, User $by): int
    {
        return DB::transaction(function () use ($ids, $by): int {
            $chosen = Commission::query()->with('referral')->whereKey($ids)->where('status', 'ready')->lockForUpdate()->get();
            $n = 0;
            foreach ($chosen as $c) {
                if (self::stop($c) !== null) {
                    throw ValidationException::withMessages(['approve' => "Line {$c->id} cannot be approved. ".self::stop($c)]);
                }
                // A refund on the same invoice is approved with it, so nobody is paid too much.
                $with = Commission::query()->where('invoice_id', $c->invoice_id)->where('person_id', $c->person_id)->where('role', $c->role)->where('status', 'ready')->where('kind', 'reverse')->pluck('id')->all();
                $n += Commission::query()->whereKey([$c->id, ...$with])->where('status', 'ready')->update(['status' => 'approved', 'approved_by' => $by->name, 'approved_at' => now(), 'updated_at' => now()]);
            }
            $sum = (int) $chosen->sum('amount_cents');
            Audit::record('Commission', 'approved', "Approved {$n} commission ".($n === 1 ? 'line' : 'lines').', '.Sums::rand($sum), money: true);
            foreach ($chosen->pluck('person_id')->unique() as $person) {
                Notice::send((int) $person, 'Your earnings are approved');
            }

            return $n;
        });
    }

    /** A refused referral earns nothing that is not already paid. */
    public function refused(Referral $r): void
    {
        $n = Commission::query()->where('referral_id', $r->id)->whereIn('status', ['waiting', 'ready', 'approved'])->whereNull('payout_item_id')->update(['status' => 'cancelled', 'updated_at' => now()]);
        if ($n > 0) {
            Audit::record('Commission', 'cancelled', "Cancelled {$n} commission lines of {$r->reference}", $r, money: true);
        }
    }
}
