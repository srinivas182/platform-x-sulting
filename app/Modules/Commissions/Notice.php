<?php

namespace App\Modules\Commissions;

use App\Models\User;
use App\Modules\Crm\Models\Person;
use App\Modules\Engagements\PortalMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Tells someone their earnings changed. Amounts stay behind the sign-in. */
final class Notice
{
    public static function send(int $person, string $line): void
    {
        $email = Person::query()->whereKey($person)->value('email');
        $u = $email ? User::query()->where('email', $email)->whereNull('suspended_at')->first() : null;
        if ($u) {
            DB::afterCommit(fn () => rescue(fn () => Mail::to($u->email)->queue(new PortalMail($u->name, $line, '/portal/earnings'))));
        }
    }
}
