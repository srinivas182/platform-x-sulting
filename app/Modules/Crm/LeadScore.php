<?php

namespace App\Modules\Crm;

use App\Modules\Crm\Models\Lead;

/** Scores a lead from 0 to 100 and says why, in words a salesperson can repeat. */
final class LeadScore
{
    /** @return array{score: int, why: list<array{label: string, points: int}>} */
    public static function work(Lead $lead): array
    {
        $why = [];
        $add = function (string $label, int $points) use (&$why): void {
            $why[] = ['label' => $label, 'points' => $points];
        };
        $enquiries = $lead->enquiries()->with('result')->get();
        $results = $enquiries->pluck('result')->filter();
        $check = $results->sortByDesc('id')->first();
        if ($check) {
            $s = (int) $check->result['score'];
            $s < 40 ? $add("Their check shows a serious problem ({$s} out of 100)", 30) : ($s < 70 ? $add("Their check shows room to improve ({$s} out of 100)", 20) : $add("Their check looks healthy ({$s} out of 100)", 5));
        } else {
            $add('No free check finished yet', 0);
        }
        $status = $lead->bookings()->pluck('bookings.status');
        match (true) {
            $status->contains('attended') => $add('They came to a call', 25),
            $status->contains('booked') => $add('They booked a call', 20),
            $status->contains('missed') => $add('They missed a call', 5),
            default => $add('No call booked yet', 0),
        };
        match ($lead->company?->size) {
            '20-99', '100-249' => $add('The company is the size we serve best', 20),
            '250+' => $add('A large company', 15),
            '6-19' => $add('A small company', 10),
            '1-5' => $add('A very small company', 5),
            default => $add('Company size not known. Add it', 0),
        };
        $sector = $lead->company->sector_id ?? $enquiries->pluck('sector_id')->filter()->first();
        $sector ? $add('We know their sector', 5) : $add('Sector not known. Add it', 0);
        if ($enquiries->contains(fn ($e): bool => str_contains($e->message, 'Asked us to get in touch'))) {
            $add('They asked us to get in touch', 10);
        }
        if ($enquiries->count() > 1) {
            $add('They came back to us', 10);
        }
        if ($results->sum('opens') > 2) {
            $add('They opened their result several times', 5);
        }

        return ['score' => min(100, array_sum(array_column($why, 'points'))), 'why' => $why];
    }

    public static function refresh(Lead $lead): void
    {
        $lead->load('company');
        $r = self::work($lead);
        $lead->update(['score' => $r['score'], 'score_why' => $r['why']]);
    }
}
