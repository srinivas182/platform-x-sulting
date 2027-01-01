<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Identity\InvitationMail;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Role;
use App\Modules\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

final class InvitePerson
{
    public const int DAYS = 7;

    /** @param list<string> $roles */
    public function send(User $by, string $name, string $email, array $roles): Invitation
    {
        return DB::transaction(function () use ($by, $name, $email, $roles): Invitation {
            Invitation::query()->open()->where('email', $email)->update(['withdrawn_at' => now()]);
            $token = Str::random(48);
            $invitation = Invitation::create([
                'name' => $name, 'email' => $email, 'roles' => $roles,
                'token_hash' => hash('sha256', $token), 'invited_by' => $by->id, 'expires_at' => now()->addDays(self::DAYS),
            ]);
            Audit::record('People', 'invited', "Invited {$name} ({$email})", $invitation, ['Roles' => ['from' => null, 'to' => $roles]]);
            Mail::to($email)->queue((new InvitationMail($name, $by->email === 'system@localhost' ? app(Settings::class)->text('brand.name') : $by->name, route('invitation.show', $token), Role::from($roles[0])))->afterCommit());

            return $invitation;
        });
    }
}
