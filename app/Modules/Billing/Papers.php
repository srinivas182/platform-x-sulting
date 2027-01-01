<?php

namespace App\Modules\Billing;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Settings\Settings;
use App\Support\Pdf;

/** The PDF copies of proposals and invoices. */
final class Papers
{
    public function __construct(private Pdf $pdf, private Settings $settings) {}

    public function proposal(Proposal $p): string
    {
        $p->loadMissing(['lead.person', 'lead.company', 'author']);

        return $this->pdf->make(view('pdf.proposal', ['p' => $p, 'brand' => $this->settings->text('brand.name'), 'email' => $this->settings->text('brand.email'), 'legal' => $this->settings->text('billing.legal_name')])->render(), "{$p->reference} {$p->title}");
    }

    public function invoice(Invoice $i): string
    {
        $i->loadMissing(['payments', 'credits']);

        return $this->pdf->make(view('pdf.invoice', ['i' => $i])->render(), (string) $i->number);
    }
}
