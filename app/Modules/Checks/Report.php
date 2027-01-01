<?php

namespace App\Modules\Checks;

use App\Modules\Checks\Models\CheckResult;
use App\Modules\Settings\Settings;
use Dompdf\Dompdf;
use Dompdf\Options;

/** The branded PDF. It uses the approved version the person answered, never today's. */
final class Report
{
    public function __construct(private Settings $settings) {}

    public function pdf(CheckResult $r): string
    {
        $o = new Options;
        $o->setIsRemoteEnabled(false);
        $o->setChroot([resource_path('fonts'), public_path('brand')]);
        $o->setFontDir($this->folder());
        $o->setFontCache($this->folder());
        $pdf = new Dompdf($o);
        $pdf->setPaper('A4');
        $pdf->loadHtml($this->html($r));
        $pdf->render();
        $pdf->addInfo('Title', $r->version->check->name);
        $pdf->addInfo('Author', $this->settings->text('brand.name'));

        return (string) $pdf->output();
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

    private function folder(): string
    {
        $dir = storage_path('framework/cache/pdf');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $dir;
    }
}
