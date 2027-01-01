<?php

namespace App\Modules\Billing\Events;

/** A client signed a proposal. Sent once, inside the same database change. */
final readonly class ProposalAccepted
{
    public function __construct(public int $proposal) {}
}
