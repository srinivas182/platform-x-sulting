<?php

namespace App\Modules\Website\Http;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Catalogue\Models\Sector;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Identity\Permission;
use App\Modules\Website\Models\Article;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LibraryController
{
    public function index(): Response
    {
        return Inertia::render('hq/library', ['articles' => Article::query()->with('sector')->latest('updated_at')->get()->map(fn (Article $a): array => ['id' => $a->id, 'title' => $a->title, 'kind' => Article::KINDS[$a->kind], 'author' => $a->author_name, 'sector' => $a->sector?->name, 'live' => $a->published_at !== null, 'href' => "/insights/{$a->slug}", 'missing' => count($a->missing()), 'updated' => $a->updated_at->toIso8601String()]), 'kinds' => Article::KINDS]);
    }

    public function create(Request $request): RedirectResponse
    {
        $data = $request->validate(['title' => 'required|string|max:120', 'kind' => ['required', Rule::in(array_keys(Article::KINDS))]]);
        $slug = Str::slug($data['title']) ?: Str::lower(Str::random(8));
        $a = Article::create([...$data, 'slug' => Article::query()->where('slug', $slug)->exists() ? $slug.'-'.Str::lower(Str::random(4)) : $slug, 'summary' => '', 'body' => '', 'created_by' => $request->user()?->getKey()]);

        return to_route('hq.library.edit', $a);
    }

    public function edit(Article $article): Response
    {
        return Inertia::render('hq/article-editor', [
            'article' => [...$article->only('id', 'kind', 'title', 'summary', 'body', 'author_name', 'author_role', 'sources', 'sector_id', 'service_id', 'client_approved'), 'live' => $article->published_at !== null, 'href' => "/insights/{$article->slug}", 'missing' => $article->missing(), 'reviewer' => $article->reviewer_name],
            'kinds' => Article::KINDS, 'sectors' => Sector::query()->where('is_public', true)->orderBy('position')->get(['id', 'name']), 'services' => Service::query()->orderBy('position')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Article $article): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Article::KINDS))], 'title' => 'required|string|max:120', 'summary' => 'nullable|string|max:400', 'body' => 'nullable|string|max:60000',
            'author_name' => 'nullable|string|max:120', 'author_role' => 'nullable|string|max:120', 'sources' => 'array|max:30', 'sources.*.title' => 'required|string|max:200', 'sources.*.url' => 'required|url:https,http|max:500',
            'sector_id' => 'nullable|exists:sectors,id', 'service_id' => 'nullable|exists:services,id', 'client_approved' => 'boolean',
        ], ['sources.*.title.required' => 'Name this source.', 'sources.*.url.required' => 'Add the link to this source.', 'sources.*.url.url' => 'Paste the full link, starting with https://']);
        $article->fill([...$data, 'summary' => $data['summary'] ?? '', 'body' => $data['body'] ?? '']);
        /** @var User $user */
        $user = $request->user();
        // Changing a live article takes it back to draft unless the person may publish.
        if ($article->published_at && $article->isDirty() && ! $user->allows(Permission::ContentPublish)) {
            throw ValidationException::withMessages(['title' => 'This is live. Ask an administrator to take it back to draft first.']);
        }
        if ($article->published_at && $article->missing() !== []) {
            throw ValidationException::withMessages(['title' => 'This is live and must stay complete. '.$article->missing()[0]]);
        }
        $article->save();

        return back()->with('success', 'Saved.');
    }

    public function publish(Request $request, Article $article): RedirectResponse
    {
        if ($article->missing() !== [] || trim($article->summary) === '') {
            throw ValidationException::withMessages(['publish' => $article->missing()[0] ?? 'Add a summary first.']);
        }
        /** @var User $user */
        $user = $request->user();
        $article->update(['published_at' => now(), 'reviewer_name' => $user->name]);
        Audit::record('Library', 'published', "Checked and published “{$article->title}”", $article);

        return back()->with('success', 'It is live in Insights.');
    }

    public function unpublish(Article $article): RedirectResponse
    {
        $article->update(['published_at' => null, 'reviewer_name' => null]);
        Audit::record('Library', 'unpublished', "Took “{$article->title}” back to draft", $article);

        return back()->with('success', 'Back to draft. Visitors can no longer see it.');
    }
}
