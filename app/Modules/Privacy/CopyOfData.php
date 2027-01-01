<?php

namespace App\Modules\Privacy;

use App\Modules\Privacy\Models\PrivacyRequest;
use App\Modules\Settings\Settings;
use App\Support\Pdf;
use Illuminate\Http\Response;

/** One person's information as a file to read, or as a file another system can load. */
final class CopyOfData
{
    public function __construct(private Pdf $pdf, private Settings $settings) {}

    public function send(PrivacyRequest $r, string $type): Response
    {
        $all = Found::for($r)->all();
        $brand = $this->settings->text('brand.name');
        $body = $type === 'json' ? json_encode(['from' => $brand, 'made' => now()->toIso8601String(), 'information' => $all], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : $this->pdf->make(view('pdf.my-data', ['all' => $all, 'r' => $r, 'brand' => $brand, 'email' => $this->settings->text('brand.email')])->render(), 'Your information');

        return response($body, 200, ['Content-Type' => $type === 'json' ? 'application/json' : 'application/pdf', 'Content-Disposition' => "attachment; filename=\"my-information-{$r->reference}.{$type}\"", 'Cache-Control' => 'private, no-store']);
    }
}
