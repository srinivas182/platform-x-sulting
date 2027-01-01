<?php

namespace App\Modules\Checks;

use App\Modules\Checks\Models\CheckResult;
use App\Modules\Checks\Models\CheckVersion;
use App\Modules\Settings\Settings;
use App\Support\Pdf;

/** The branded PDF. It uses the approved version the person answered, never today's. */
final class Report
{
    public function __construct(private Settings $settings, private Pdf $pdf) {}

    public function pdf(CheckResult $r): string
    {
        return $this->pdf->make($this->html($r), $r->version->check->name);
    }

    /** A report with invented answers, made by the same engine, so the sample always looks like the real one. */
    public function sample(CheckVersion $v): string
    {
        $answers = [];
        // An answer can open or close a later question, so go round until every shown question has one.
        do {
            $n = count($answers);
            foreach (Scorer::visible($v->definition, $answers, null) as $q) {
                $answers[$q['id']] ??= match ($q['type']) {
                    'choice' => self::middle($q['options']),
                    'money' => (float) max($q['min'], min($q['max'], 8_000_000)),
                    default => (float) round($q['min'] + ($q['max'] - $q['min']) * 0.4),
                };
            }
        } while (count($answers) > $n);
        $answers = Scorer::accept($v->definition, $answers, null);
        $r = new CheckResult(['answers' => $answers, 'result' => Scorer::score($v->definition, $answers, null), 'created_at' => now()]);
        $r->setRelation('version', $v);

        return $this->pdf->make($this->html($r, true), "Sample: {$v->check->name}");
    }

    /** @param list<array{id: string, points: int|float}> $options */
    private static function middle(array $options): string
    {
        usort($options, fn (array $a, array $b): int => abs($a['points'] - 45) <=> abs($b['points'] - 45));

        return $options[0]['id'];
    }

    public function html(CheckResult $r, bool $sample = false): string
    {
        $check = $r->version->check;
        $answers = [];
        foreach ($r->version->definition['questions'] as $q) {
            if (! array_key_exists($q['id'], $r->answers)) {
                continue;
            }
            $a = $r->answers[$q['id']];
            $answers[] = ['q' => $q['text'], 'a' => $a === null ? 'Skipped' : match ($q['type']) {
                'choice' => array_column($q['options'], 'label', 'id')[$a] ?? '',
                'money' => 'R'.number_format((float) $a, 0, '.', ','),
                default => (float) $a.$q['unit'],
            }];
        }

        return view('pdf.report', ['sample' => $sample, 'r' => $r->result, 'check' => $check, 'service' => $check->service, 'answers' => $answers, 'when' => $r->created_at->timezone('Africa/Johannesburg')->format('j F Y'),
            'version' => $r->version->number, 'brand' => $this->settings->text('brand.name'), 'slogan' => $this->settings->text('brand.slogan'), 'email' => $this->settings->text('brand.email')])->render();
    }
}
