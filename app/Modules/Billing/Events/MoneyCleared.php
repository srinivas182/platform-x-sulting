<?php

namespace App\Modules\Billing\Events;

/** A client's money has arrived. Sent once for each payment, and only after it is safely stored. */
final readonly class MoneyCleared
{
    public function __construct(public int $payment) {}
}
