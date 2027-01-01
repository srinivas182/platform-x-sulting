<?php

namespace App\Modules\Checks;

use App\Modules\Checks\Models\CheckResult;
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

    public function html(CheckResult $r): string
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

        return view('pdf.report', ['r' => $r->result, 'check' => $check, 'service' => $check->service, 'answers' => $answers, 'when' => $r->created_at->timezone('Africa/Johannesburg')->format('j F Y'),
            'version' => $r->version->number, 'brand' => $this->settings->text('brand.name'), 'slogan' => $this->settings->text('brand.slogan'), 'email' => $this->settings->text('brand.email')])->render();
    }
}
