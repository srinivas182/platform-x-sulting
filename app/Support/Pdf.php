<?php

namespace App\Support;

use App\Modules\Settings\Settings;
use Dompdf\Dompdf;
use Dompdf\Options;

/** Every branded PDF goes through here. It can read only our fonts and logo, and never the network. */
final class Pdf
{
    public function __construct(private Settings $settings) {}

    public function make(string $html, string $title): string
    {
        $folder = storage_path('framework/cache/pdf');
        if (! is_dir($folder)) {
            mkdir($folder, 0775, true);
        }
        $o = new Options;
        $o->setIsRemoteEnabled(false);
        $o->setChroot([resource_path('fonts'), public_path('brand')]);
        $o->setFontDir($folder);
        $o->setFontCache($folder);
        $pdf = new Dompdf($o);
        $pdf->setPaper('A4');
        $pdf->loadHtml($html);
        $pdf->render();
        $pdf->addInfo('Title', $title);
        $pdf->addInfo('Author', $this->settings->text('brand.name'));

        return (string) $pdf->output();
    }
}
