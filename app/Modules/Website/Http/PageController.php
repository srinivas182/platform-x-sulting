<?php

namespace App\Modules\Website\Http;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Identity\Permission;
use App\Modules\Website\Blocks;
use App\Modules\Website\Models\Page;
use App\Modules\Website\Models\PageVersion;
use App\Modules\Website\SiteData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PageController
{
    public function index(): Response
    {
        return Inertia::render('hq/website', ['pages' => Page::query()->with('versions', 'reviewAsker')->orderBy('id')->get()->map(fn (Page $p): array => $this->summary($p))]);
    }

    public function create(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:80']);
        $slug = Str::slug($data['name']);
        $taken = $slug === '' || Page::query()->where('slug', $slug)->exists() || collect(Route::getRoutes()->getRoutes())->contains(fn ($r): bool => explode('/', $r->uri())[0] === $slug);
        if ($taken) {
            throw ValidationException::withMessages(['name' => 'That address is already used. Choose another name.']);
        }
        $page = Page::create(['slug' => $slug, 'name' => $data['name'], 'title' => $data['name'], 'blocks' => [['id' => (string) Str::ulid(), 'type' => 'hero', 'title' => $data['name'], 'text' => '', 'button' => '', 'link' => '', 'note' => '', 'tool' => 'none']], 'updated_by' => $request->user()?->getKey()]);
        Audit::record('Website', 'created', "Created the page {$page->name}", $page);

        return to_route('hq.website.edit', $page);
    }

    public function edit(Page $page): Response
    {
        return Inertia::render('hq/page-editor', [
            'page' => [...$this->summary($page), 'description' => $page->description, 'blocks' => $page->blocks, 'revision' => $page->revision, 'core' => $page->isCore()],
            'types' => Blocks::types(),
            'versions' => $page->versions()->with('publisher')->limit(20)->get()->map(fn (PageVersion $v): array => ['id' => $v->id, 'when' => $v->live_from->toIso8601String(), 'future' => $v->live_from->isFuture(), 'by' => $v->publisher->name ?? 'Someone']),
        ]);
    }

    /** The real page in a frame. The editor sends it every change as you type. */
    public function preview(Page $page, SiteData $site): Response
    {
        return Inertia::render('site/page', ['blocks' => $page->blocks, 'data' => $site->forBlocks(), 'editing' => true, 'meta' => $site->meta($page->title, $page->description, $page->path(), false)]);
    }

    public function save(Request $request, Page $page): JsonResponse
    {
        $data = $request->validate(['title' => 'required|string|max:70', 'description' => 'nullable|string|max:300', 'blocks' => 'present|array', 'revision' => 'required|integer']);
        $blocks = Blocks::clean($data['blocks']);
        // Only the newest copy may be saved over, so two people can never wipe each other's work.
        $saved = Page::query()->whereKey($page->id)->where('revision', $data['revision'])->update(['title' => $data['title'], 'description' => $data['description'] ?? '', 'blocks' => json_encode($blocks, JSON_THROW_ON_ERROR), 'revision' => $data['revision'] + 1, 'updated_by' => $request->user()?->getKey(), 'updated_at' => now()]);
        if (! $saved) {
            return response()->json(['message' => 'Someone else changed this page while you were editing. Copy anything you need, then reload to see their version.'], 409);
        }

        return response()->json(['revision' => $data['revision'] + 1]);
    }

    public function askReview(Request $request, Page $page): RedirectResponse
    {
        $page->update(['review_asked_at' => now(), 'review_asked_by' => $request->user()?->getKey()]);
        Audit::record('Website', 'asked for review', "Asked for a review of {$page->name}", $page);

        return back()->with('success', 'Sent for review. An administrator will see it on Today.');
    }

    public function publish(Request $request, Page $page): RedirectResponse
    {
        $data = $request->validate(['at' => 'nullable|date_format:Y-m-d\TH:i', 'revision' => 'required|integer']);
        $at = empty($data['at']) ? now() : Carbon::createFromFormat('Y-m-d\TH:i', $data['at'], 'Africa/Johannesburg');
        if (! $at || (! empty($data['at']) && $at->isPast())) {
            throw ValidationException::withMessages(['at' => 'Choose a time that has not passed.']);
        }
        if ($data['revision'] !== $page->revision) {
            throw ValidationException::withMessages(['page' => 'This page changed since you opened it. Reload, check it, then publish.']);
        }
        if (trim($page->description) === '') {
            throw ValidationException::withMessages(['page' => 'Add a short description first. Google and WhatsApp show it under the title.']);
        }
        $blocks = Blocks::clean($page->blocks, true);
        DB::transaction(function () use ($page, $blocks, $at, $request): void {
            $page->versions()->where('live_from', '>', now())->delete();
            $page->versions()->create(['title' => $page->title, 'description' => $page->description, 'blocks' => $blocks, 'live_from' => $at->utc(), 'published_by' => $request->user()?->getKey(), 'created_at' => now()]);
            $page->update(['review_asked_at' => null, 'review_asked_by' => null]);
            Audit::record('Website', 'published', $at->isFuture() ? "Scheduled {$page->name} for {$at->format('j F Y, H:i')}" : "Published {$page->name}", $page);
        });

        return back()->with('success', $at->isFuture() ? "{$page->name} goes live on {$at->format('j F, H:i')}." : "{$page->name} is live.");
    }

    public function unschedule(Page $page): RedirectResponse
    {
        $page->versions()->where('live_from', '>', now())->delete();
        Audit::record('Website', 'unscheduled', "Cancelled the scheduled change to {$page->name}", $page);

        return back()->with('success', 'The scheduled change is cancelled. Your draft is safe.');
    }

    public function restore(Request $request, Page $page, PageVersion $version): RedirectResponse
    {
        abort_unless($version->page_id === $page->id, 404);
        $page->update(['title' => $version->title, 'description' => $version->description, 'blocks' => $version->blocks, 'revision' => $page->revision + 1, 'updated_by' => $request->user()?->getKey()]);
        Audit::record('Website', 'restored', "Brought back an earlier version of {$page->name} as a draft", $page);

        return to_route('hq.website.edit', $page)->with('success', 'That version is now your draft. Visitors see it after you publish.');
    }

    public function destroy(Page $page): RedirectResponse
    {
        if ($page->isCore()) {
            throw ValidationException::withMessages(['page' => 'The website links to this page, so it cannot be deleted.']);
        }
        Audit::record('Website', 'deleted', "Deleted the page {$page->name}", $page);
        $page->delete();

        return to_route('hq.website')->with('success', 'The page is deleted.');
    }

    /** @return array<string, mixed> */
    private function summary(Page $p): array
    {
        $live = $p->versions->first(fn (PageVersion $v): bool => ! $v->live_from->isFuture());
        $next = $p->versions->first(fn (PageVersion $v): bool => $v->live_from->isFuture());
        $same = $live && $live->title === $p->title && $live->description === $p->description && $live->blocks == $p->blocks;
        /** @var User|null $user */
        $user = auth()->user();

        return ['id' => $p->id, 'name' => $p->name, 'path' => $p->path(), 'title' => $p->title, 'live' => $live !== null, 'changed' => $live !== null && ! $same, 'scheduled' => $next?->live_from->toIso8601String(), 'review' => $p->review_asked_at ? ($p->reviewAsker->name ?? 'Someone') : null, 'updated' => $p->updated_at->toIso8601String(), 'canPublish' => (bool) $user?->allows(Permission::ContentPublish)];
    }
}
