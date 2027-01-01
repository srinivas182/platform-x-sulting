<?php

namespace App\Modules\Billing\Events;

/** Money went back to a client. Commission on it must go back too. */
final readonly class MoneyReturned
{
    public function __construct(public int $payment) {}
}
