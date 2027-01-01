<?php

namespace App\Modules\Billing;

use App\Modules\Billing\Models\Proposal;
use App\Modules\Settings\Settings;

/** Says why a proposal needs approval before it goes to a client. An empty list means it may go. */
final class Limits
{
    public function __construct(private Settings $settings) {}

    /** @return list<string> */
    public function why(Proposal $p): array
    {
        $out = [];
        $most = (float) $this->settings->get('billing.max_discount');
        if ($p->discount > $most) {
            $out[] = 'The discount of '.rtrim(rtrim(number_format($p->discount, 2, '.', ''), '0'), '.').'% is above your limit of '.rtrim(rtrim(number_format($most, 2, '.', ''), '0'), '.').'%.';
        }
        $net = $p->subtotal_cents - $p->discount_cents;
        $value = (int) $this->settings->get('billing.max_value');
        if ($net > $value) {
            $out[] = $value === 0 ? 'No value limit is set yet, so every proposal is checked.' : 'The value of '.Sums::rand($net).' is above your limit of '.Sums::rand($value).'.';
        }
        $t = $p->template;
        if ($t === null || trim($p->terms) !== trim($t->terms)) {
            $out[] = 'The terms are different from your standard terms.';
        } elseif ($t->terms_checked_at === null) {
            $out[] = 'Nobody has confirmed that a lawyer checked your standard terms.';
        }
        $price = $t?->service?->price_approved_at !== null ? $t->service->price_cents : null;
        if ($price !== null && $net < $price) {
            $out[] = 'The price is below the approved price of '.Sums::rand($price).' for this service.';
        }

        return $out;
    }

    public function cleared(Proposal $p): bool
    {
        return $this->why($p) === [] || ($p->approved_hash !== null && hash_equals($p->approved_hash, $p->fingerprint()));
    }
}
