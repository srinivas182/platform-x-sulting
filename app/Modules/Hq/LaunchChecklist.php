<?php

namespace App\Modules\Hq;

use App\Models\User;
use App\Modules\Booking\Models\Host;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Identity\Permission;
use App\Modules\Identity\Role;
use App\Modules\Integrations\Connection;
use App\Modules\Integrations\Provider;
use App\Modules\Settings\Settings;
use App\Modules\Sharing\Models\Card;
use App\Modules\Website\Models\Page;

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

        $services = Service::query()->with('partner')->get();
        $live = $services->whereNotNull('live_at')->count();
        $noLead = $services->whereNull('lead_name')->count();
        $add(Permission::CatalogueEdit, 'services', 'Put your services live', $noLead ? "{$noLead} still need a named lead." : 'Finish the open checks on each service.', $live, max($services->count(), 1), '/hq/services', 'Open services');

        $bill = ['billing.legal_name', 'billing.address', 'billing.bank'];
        $filled = count(array_filter($bill, fn (string $k): bool => trim($this->settings->text($k)) !== ''));
        $add(Permission::SettingsEdit, 'billing', 'Add your company and bank details', 'They must be on every invoice, so nothing can be sent without them.', $filled, count($bill), '/hq/settings', 'Open settings');

        $hosts = Host::query()->where('active', true)->get();
        $stale = $hosts->first(fn (Host $h): bool => $h->stale());
        $add(Permission::MeetingsManage, 'meetings', $stale ? 'A linked calendar stopped working' : 'Open your meeting times', $stale ? 'Nobody can book that person until the calendar link is fixed.' : 'Visitors can book a call once one person opens their times.', $stale ? 0 : min($hosts->count(), 1), 1, '/hq/meetings', 'Open meetings');

        $cards = Card::query()->count();
        $good = Card::query()->where('status', 'live')->count();
        $add(Permission::ContentPublish, 'cards', 'Check and approve your share cards', 'People can share a card only after you approve it.', $good, max($cards, 1), '/hq/share', 'Open the cards');

        $pages = Page::query()->with('versions')->get();
        $up = $pages->filter(fn (Page $p): bool => $p->versions->contains(fn ($v): bool => ! $v->live_from->isFuture()))->count();
        $waiting = $pages->whereNotNull('review_asked_at');
        $first = $waiting->first();
        $add(Permission::ContentPublish, 'pages', 'Check and publish your website pages', $first ? "{$first->name} is waiting for your review." : 'Read each page, change what you need, then publish.', $up, max($pages->count(), 1), '/hq/website', 'Open website');

        // A page someone is waiting on comes before everything else.
        if ($first) {
            usort($steps, fn (array $a, array $b): int => ($b['id'] === 'pages') <=> ($a['id'] === 'pages'));
        }

        return $steps;
    }
}
