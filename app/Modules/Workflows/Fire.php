<?php

namespace App\Modules\Workflows;

use App\Modules\Crm\Models\Lead;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Tells the workflows that something happened, once the change itself is safely stored. */
class Fire implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $trigger, public int $lead, public string $event, public ?string $value, public int $depth) {}

    public static function at(string $trigger, ?int $lead, string $event, ?string $value = null): void
    {
        if ($lead !== null) {
            // A few seconds let the rest of the same request finish, such as the lead's score.
            self::dispatch($trigger, $lead, $event, $value, Runner::depth())->delay(now()->addSeconds(5))->afterCommit();
        }
    }

    public function handle(Runner $runner): void
    {
        $runner->fire($this->trigger, Lead::query()->find($this->lead), $this->event, $this->value, $this->depth);
    }
}
