<?php

namespace App\Modules\Hq;

use App\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Identity\Role;
use App\Modules\Integrations\Connection;
use App\Modules\Integrations\Provider;
use App\Modules\Settings\Settings;

/** What still stands between the company and launch, worked out from real records. */
final class LaunchChecklist
{
    public function __construct(private Settings $settings) {}

    /** @return list<array{id: string, title: string, detail: string, done: int, total: int, href: string, action: string}> */
    public function for(User $user): array
    {
        $steps = [];
        $add = function (Permission $needs, string $id, string $title, string $detail, int $done, int $total, string $href, string $action) use (&$steps, $user): void {
            if ($user->allows($needs)) {
                $steps[] = compact('id', 'title', 'detail', 'done', 'total', 'href', 'action');
            }
        };

        $admins = User::query()->whereNull('suspended_at')->whereJsonContains('roles', Role::Admin->value)->count();
        $add(Permission::PeopleManage, 'admins', 'Add a second administrator', 'Payouts need two people, and it protects you if one person is away.', min($admins, 2), 2, '/hq/people', 'Invite someone');

        $terms = array_filter($this->settings->definitions(), fn ($d): bool => $d->needsApproval);
        $open = count($this->settings->samples());
        $add(Permission::SettingsEdit, 'terms', 'Approve the Share and Earn terms', $open ? 'Nobody can earn until every rate and limit is approved.' : 'Every rate and limit is approved.', count($terms) - $open, count($terms), '/hq/settings', 'Review terms');

        $on = Connection::query()->where('status', 'on')->count();
        $add(Permission::IntegrationsManage, 'connect', 'Connect your outside services', 'Start with email, so invitations and reports can be delivered.', $on, count(Provider::cases()), '/hq/integrations', 'Connect');

        return $steps;
    }
}
