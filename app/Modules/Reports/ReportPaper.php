<?php

namespace App\Modules\Reports;

use App\Modules\Settings\Settings;
use App\Support\Pdf;

/** One report as a PDF. It holds totals only, so a forwarded email never shows a client's name. */
final class ReportPaper
{
    public function __construct(private Numbers $numbers, private Settings $settings, private Pdf $pdf) {}

    public function make(string $view, Period $p): string
    {
        $all = Numbers::all();
        $rows = [];
        foreach (Numbers::VIEWS[$view] as $k) {
            $v = $this->numbers->value($k, $p);
            $rows[] = ['label' => $all[$k]['label'], 'value' => self::show($all[$k]['unit'], $v['value']), 'before' => empty($all[$k]['now']) ? self::show($all[$k]['unit'], $v['before']) : 'Today', 'how' => $all[$k]['how']];
        }
        $html = view('pdf.numbers', ['name' => Numbers::NAMES[$view], 'period' => $p, 'rows' => $rows, 'path' => in_array($view, ['founder', 'sales', 'marketing'], true) ? $this->numbers->path($p) : [], 'split' => in_array($view, ['founder', 'sales', 'marketing', 'finance'], true) ? array_slice($this->numbers->compare('service', $p), 0, 12) : [], 'brand' => $this->settings->text('brand.name')])->render();

        return $this->pdf->make($html, Numbers::NAMES[$view].' report');
    }

    public static function show(string $unit, ?float $v): string
    {
        if ($v === null) {
            return 'Nothing yet';
        }

        return match ($unit) {
            'money' => ($v < 0 ? '-' : '').'R'.number_format(abs($v), 0, '.', ','), 'percent' => round($v).'%', 'hours' => "{$v} h", 'score' => number_format($v, 1).' of 5', default => number_format($v, 0, '.', ',')
        };
    }
}
