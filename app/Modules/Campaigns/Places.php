<?php

namespace App\Modules\Campaigns;

use App\Modules\Catalogue\Models\Service;
use App\Modules\Checks\Models\Check;
use App\Modules\Website\Models\Article;

/** Pages a message can point to. A page that visitors cannot open yet is marked, and cannot be sent. */
final class Places
{
    /** @return list<array{href: string, label: string, live: bool}> */
    public static function all(): array
    {
        $out = [['href' => '/checks', 'label' => 'All free checks', 'live' => true], ['href' => '/book', 'label' => 'Book a call', 'live' => true]];
        $open = Check::query()->live()->pluck('id')->all();
        foreach (Check::query()->with('service')->get()->sortBy('service.position') as $c) {
            $out[] = ['href' => "/checks/{$c->slug}", 'label' => $c->name, 'live' => in_array($c->id, $open, true)];
        }
        foreach (Service::query()->orderBy('position')->get() as $s) {
            $out[] = ['href' => "/services/{$s->slug}", 'label' => "Service: {$s->name}", 'live' => $s->live_at !== null];
        }
        foreach (Article::query()->live()->latest('id')->limit(40)->get() as $a) {
            $out[] = ['href' => "/insights/{$a->slug}", 'label' => "Article: {$a->title}", 'live' => true];
        }

        return $out;
    }

    public static function live(?string $href): bool
    {
        return in_array($href, array_column(array_filter(self::all(), fn (array $p): bool => $p['live']), 'href'), true);
    }
}
