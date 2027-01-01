<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

function staff(string ...$roles): User
{
    return User::factory()->role(...($roles ?: ['admin']))->create();
}
