<?php

namespace App\Modules\Engagements;

use App\Models\User;
use App\Modules\Engagements\Models\Engagement;
use App\Modules\Engagements\Models\Member;
use App\Modules\Identity\Permission;
use App\Modules\Identity\Role;
use Illuminate\Database\Eloquent\Builder;

/** Decides who sees and who changes an engagement. Anything else looks as if it does not exist. */
final class Access
{
    /** @return Builder<Engagement> */
    public function list(User $u): Builder
    {
        return Engagement::query()->when(! $u->allows(Permission::EngagementsView), fn ($q) => $q->whereHas('members', fn ($m) => $m->where('side', 'team')->where('user_id', $u->id)->whereNull('ended_at')));
    }

    public function see(User $u, Engagement $e): void
    {
        abort_unless($this->list($u)->whereKey($e->id)->exists(), 404);
    }

    public function edits(User $u, Engagement $e): bool
    {
        return $u->allows(Permission::EngagementsManage) || ($u->allows(Permission::EngagementsWork) && $e->members()->where('side', 'team')->where('user_id', $u->id)->whereNull('ended_at')->exists());
    }

    public function edit(User $u, Engagement $e): void
    {
        $this->see($u, $e);
        abort_unless($this->edits($u, $e), 403);
    }

    /** People who may lead work or review a finding. */
    public static function qualified(User $u): bool
    {
        return $u->suspended_at === null && ($u->hasRole(Role::Consultant) || $u->hasRole(Role::Admin));
    }

    public function guest(User $u, Engagement $e): Member
    {
        $m = $e->members()->active()->where('user_id', $u->id)->where('side', '!=', 'team')->first();
        abort_if($m === null, 404);

        return $m;
    }
}
