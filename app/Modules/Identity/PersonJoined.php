<?php

namespace App\Modules\Identity;

/** An invited person created their account. */
final readonly class PersonJoined
{
    public function __construct(public int $user) {}
}
