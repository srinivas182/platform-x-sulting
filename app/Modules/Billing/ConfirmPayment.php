<?php

namespace App\Modules\Billing;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ConfirmPayment implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public function __construct(public string $reference) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60, 300, 900, 3600];
    }

    public function handle(Paystack $paystack, Ledger $ledger): void
    {
        $paystack->confirm($this->reference, $ledger);
    }
}
