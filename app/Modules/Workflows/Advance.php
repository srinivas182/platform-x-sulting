<?php

namespace App\Modules\Workflows;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class Advance implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $run) {}

    public function handle(Runner $runner): void
    {
        $runner->advance($this->run);
    }
}
