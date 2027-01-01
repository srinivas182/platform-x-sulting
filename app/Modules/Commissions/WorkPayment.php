<?php

namespace App\Modules\Commissions;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class WorkPayment implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public int $payment) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60, 300, 1800];
    }

    public function handle(Engine $engine): void
    {
        $engine->work($this->payment);
    }
}
