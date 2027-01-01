<?php

namespace App\Modules\Health;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** A tiny job sent every minute. If it stops arriving, emails and reminders have stopped too. */
class Beat implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(): void
    {
        Cache::put('beat:queue', now()->getTimestamp(), now()->addDay());
    }
}
