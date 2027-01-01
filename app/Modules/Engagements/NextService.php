<?php

namespace App\Modules\Engagements;

use App\Modules\Catalogue\Models\Service;
use App\Modules\Crm\Models\Lead;
use App\Modules\Engagements\Models\Engagement;

/** What usually helps after a piece of work, with the reason. A person decides, and nothing is sent. */
final class NextService
{
    /** Services that need a partner or a funder are never suggested by themselves. */
    private const array AFTER = [
        'S01' => [['S06', 'Better prices keep their value only when buying costs are under control too.'], ['S10', 'New price rules last when the team knows who may decide.']],
        'S02' => [['S10', 'A new direction needs people who can carry it.'], ['S01', 'Check that the new plan is priced to make a profit.']],
        'S03' => [['S01', 'A new product needs the right price from the first day.'], ['S04', 'Building it is a project, and projects need control.']],
        'S04' => [['S08', 'What the project built must be looked after.'], ['S10', 'Projects often slip because one person decides everything.']],
        'S06' => [['S07', 'Orders and invoices are often the best thing to automate next.'], ['S01', 'Lower costs are a good moment to look at prices.']],
        'S07' => [['S10', 'When tasks change, roles must change too.'], ['S06', 'With better data, supplier costs become clear.']],
        'S08' => [['S06', 'Parts and repairs are a good place to start with suppliers.'], ['S07', 'Warnings before a breakdown need simple data.']],
        'S10' => [['S02', 'With clear roles, the team can work on a longer plan.'], ['S07', 'Free the team from repeated tasks.']],
    ];

    /** @return list<array{id: int, name: string, why: string}> */
    public function for(Engagement $e): array
    {
        $lead = $e->lead;
        $code = $e->service?->code;
        $had = Lead::query()->where(fn ($q) => $q->where('person_id', $lead->person_id)->when($lead->company_id, fn ($w) => $w->orWhere('company_id', $lead->company_id)))->where('stage', '!=', 'lost')->pluck('service_id')->all();
        $all = Service::query()->whereIn('code', array_column(self::AFTER[$code ?? ''] ?? [], 0))->get()->keyBy('code');
        $out = [];
        foreach (self::AFTER[$code ?? ''] ?? [] as [$next, $why]) {
            $s = $all->get($next);
            if ($s && ! in_array($s->id, $had, true)) {
                $out[] = ['id' => $s->id, 'name' => $s->name, 'why' => $why];
            }
        }

        return $out;
    }
}
