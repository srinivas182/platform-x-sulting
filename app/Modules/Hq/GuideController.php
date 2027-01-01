<?php

namespace App\Modules\Hq;

use App\Models\User;
use App\Modules\Identity\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Short guides, one for each role. The same files are in docs/guides, so there is one text to keep right. */
class GuideController
{
    public function staff(Request $request): Response
    {
        return $this->page($request, 'hq/guide');
    }

    public function guest(Request $request): Response
    {
        return $this->page($request, 'portal/guide');
    }

    private function page(Request $request, string $screen): Response
    {
        /** @var User $u */
        $u = $request->user();
        $roles = collect(Role::cases());
        // An administrator may have to help anyone.
        $shown = $u->hasRole(Role::Admin) ? $roles : $roles->filter(fn (Role $r): bool => $u->hasRole($r));

        return Inertia::render($screen, ['guides' => $shown->map(fn (Role $r): array => ['id' => $r->value, 'name' => $r->label(), 'html' => str_replace(['<h2>', '</h2>', '<h1>', '</h1>'], ['<h3>', '</h3>', '<h2>', '</h2>'], Str::markdown((string) file_get_contents(base_path("docs/guides/{$r->value}.md")), ['html_input' => 'strip', 'allow_unsafe_links' => false]))])->values()]);
    }
}
