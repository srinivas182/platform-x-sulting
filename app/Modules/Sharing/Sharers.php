<?php

namespace App\Modules\Sharing;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Crm\Models\Person;
use App\Modules\Engagements\Models\Member;
use App\Modules\Engagements\PortalMail;
use App\Modules\Identity\Role;
use App\Modules\Identity\Services\InvitePerson;
use App\Modules\Sharing\Models\Link;
use Illuminate\Support\Facades\Mail;

/** Gives leads and customers their own sharing page. */
final class Sharers
{
    public function __construct(private InvitePerson $invite) {}

    /** The link of someone who is signed in. Their client record is found by email. */
    public function link(User $u): Link
    {
        $p = Person::query()->withEmail($u->email)->first();
        if ($p === null) {
            $m = Member::query()->with('engagement.lead')->where('user_id', $u->id)->where('side', 'client')->first();
            $p = Person::create(['name' => $u->name, 'email' => $u->email, 'company_id' => $m?->engagement->lead->company_id]);
        }

        return Link::forPerson($p);
    }

    /** Someone asks for their page. The answer on screen is always the same, so nobody can test who we know. */
    public function ask(string $email): void
    {
        $p = Person::query()->withEmail($email)->first();
        if ($p && $p->email) {
            $this->welcome($p, User::query()->where('email', 'system@localhost')->first() ?? User::query()->whereJsonContains('roles', Role::Admin->value)->oldest('id')->first());
        }
    }

    public function welcome(Person $p, ?User $by): void
    {
        $email = (string) $p->email;
        $u = User::query()->where('email', $email)->first();
        if ($u === null) {
            if ($by) {
                $this->invite->send($by, $p->name, $email, [Role::Affiliate->value]);
            }

            return;
        }
        if ($u->suspended_at !== null || array_filter($u->roleList(), fn (Role $r): bool => $r->isStaff()) !== []) {
            return;
        }
        if (! $u->hasRole(Role::Affiliate)) {
            $u->update(['roles' => [...$u->roles, Role::Affiliate->value]]);
            Audit::record('Sharing', 'joined', "{$u->name} can use Share and Earn", $u);
        }
        rescue(fn () => Mail::to($email)->queue(new PortalMail($u->name, 'Your sharing page is ready', '/portal/share')));
    }
}
