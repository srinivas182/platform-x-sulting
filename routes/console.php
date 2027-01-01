<?php

use App\Models\User;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Role;
use App\Modules\Identity\Services\InvitePerson;
use App\Modules\Settings\Models\SettingValue;
use App\Modules\Settings\Settings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

/** Loads unapproved sample terms from a private JSON file: {"affiliate.rate": 10}. Money is in rand. */
Artisan::command('settings:import {file}', function (Settings $settings, string $file): int {
    $values = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    foreach ($values as $key => $value) {
        if ($settings->row($key) === null) {
            SettingValue::create(['key' => $key, 'value' => $settings->definition($key)->store($value), 'starts_at' => now(), 'reason' => 'Sample, waiting for approval', 'created_at' => now()]);
            $this->line("Loaded {$key}");
        }
    }

    return 0;
})->purpose('Load sample business terms that HQ must approve');

/** The first administrator. Everyone else is invited from HQ. */
Artisan::command('hq:first-admin {name} {email}', function (string $name, string $email): int {
    if (User::query()->whereJsonContains('roles', Role::Admin->value)->exists()) {
        $this->error('There is already an administrator. Invite people from HQ instead.');

        return 1;
    }
    $token = Str::random(48);
    $system = User::query()->firstOrCreate(['email' => 'system@localhost'], ['name' => 'System', 'password' => Str::random(64), 'roles' => [], 'suspended_at' => now()]);
    Invitation::create(['name' => $name, 'email' => mb_strtolower($email), 'roles' => [Role::Admin->value], 'token_hash' => hash('sha256', $token), 'invited_by' => $system->id, 'expires_at' => now()->addDays(InvitePerson::DAYS)]);
    $this->info('Open this link to finish: '.route('invitation.show', $token));

    return 0;
})->purpose('Create a link for the first administrator');
