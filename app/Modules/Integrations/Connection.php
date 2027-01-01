<?php

namespace App\Modules\Integrations;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $provider
 * @property array<string, string> $credentials
 * @property string $status
 * @property string|null $last_message
 * @property Carbon|null $last_tested_at
 */
#[Hidden(['credentials'])]
class Connection extends Model
{
    protected $table = 'integration_connections';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'last_tested_at' => 'datetime'];
    }
}
