<?php

namespace App\Modules\Reports;

use App\Modules\Catalogue\Models\Sector;
use App\Modules\Checks\Models\CheckResult;
use App\Modules\Checks\Scorer;
use App\Modules\Crm\Models\Lead;
use App\Modules\Settings\Settings;

/** What a sector scores on our checks. A small group could point to one company, so it stays closed. */
final class Insights
{
    public function __construct(private Settings $settings) {}

    /** @return array{need: int, sectors: list<array{name: string, companies: int, score: int|null, weak: string|null}>} */
    public function all(): array
    {
        // Never below five, whatever someone types in Settings.
        $need = max(5, (int) $this->settings->get('insights.minimum'));
        $by = [];
        $companies = Lead::query()->with('company')->whereNotNull('company_id')->whereHas('enquiries', fn ($q) => $q->whereIn('id', CheckResult::query()->whereNotNull('enquiry_id')->select('enquiry_id')))->get()->keyBy('id');
        foreach (CheckResult::query()->with('enquiry')->whereNotNull('enquiry_id')->where('created_at', '>=', now()->subYear())->orderBy('id')->get() as $r) {
            $c = $companies->get($r->enquiry?->lead_id)?->company;
            if ($c?->sector_id) {
                // One company counts once, with its latest result.
                $by[$c->sector_id][$c->id] = $r->result;
            }
        }
        $out = [];
        foreach (Sector::query()->orderBy('position')->get() as $s) {
            $all = array_values($by[$s->id] ?? []);
            $open = count($all) >= $need;
            $areas = [];
            foreach ($open ? $all : [] as $r) {
                foreach ((array) ($r['areas'] ?? []) as $k => $a) {
                    $v = is_array($a) ? ($a['score'] ?? null) : $a;
                    $id = is_array($a) && isset($a['id']) ? $a['id'] : $k;
                    if (is_numeric($v) && isset(Scorer::AREAS[$id])) {
                        $areas[$id][] = (float) $v;
                    }
                }
            }
            $mean = array_map(fn (array $v): float => array_sum($v) / count($v), array_filter($areas, fn (array $v): bool => count($v) >= $need));
            asort($mean);
            $out[] = ['name' => $s->name, 'companies' => count($all), 'score' => $open ? (int) round(array_sum(array_column($all, 'score')) / count($all)) : null, 'weak' => $mean ? Scorer::AREAS[array_key_first($mean)] : null];
        }

        return ['need' => $need, 'sectors' => $out];
    }
}
