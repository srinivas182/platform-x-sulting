<?php

namespace App\Modules\Sharing;

use App\Modules\Settings\Settings;
use App\Modules\Sharing\Models\Link;
use App\Modules\Sharing\Models\Terms;

/** Whether earning is open, and for whom. Sharing itself is always open. */
final class Programme
{
    public function __construct(private Settings $settings) {}

    /** Rates approved and terms published. Until then nobody can earn and no rate is shown. */
    public function open(): bool
    {
        return $this->settings->samples() === [] && Terms::now() !== null;
    }

    /** This person agreed to the terms in force and their link is not paused. */
    public function earns(Link $l): bool
    {
        return $l->person_id !== null && $l->paused_at === null && $l->accepted_at !== null && $this->open() && $l->terms_id === Terms::now()?->id;
    }

    /** @return list<array{label: string, value: string}> Empty until every rate is approved. */
    public function rates(): array
    {
        if (! $this->open()) {
            return [];
        }
        $out = [];
        foreach (['affiliate.rate', 'affiliate.cap', 'referral.days', 'referral.repeat_months', 'commission.hold_days', 'payout.minimum'] as $key) {
            $d = $this->settings->definition($key);
            $out[] = ['label' => $d->label, 'value' => $d->show($this->settings->get($key))];
        }

        return $out;
    }

    /** One plain sentence that goes with everything an earning person shares. */
    public function disclosure(Link $l): ?string
    {
        return $this->earns($l) ? 'I may earn a thank-you fee if this leads to paid work.' : null;
    }
}
