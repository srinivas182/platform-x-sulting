<?php

namespace App\Modules\Website;

use App\Models\User;
use App\Modules\Catalogue\Models\Partner;
use App\Modules\Catalogue\Models\Sector;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Checks\Models\Check;
use App\Modules\Identity\Permission;
use App\Modules\Website\Models\Article;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Everything a public page may show. Staff with website access also see what is not live yet, marked as such. */
final class SiteData
{
    private bool $drafts;

    /** @var Collection<int, Service>|null */
    private ?Collection $services = null;

    public function __construct()
    {
        $user = auth()->user();
        $this->drafts = $user instanceof User && $user->allows(Permission::ContentView);
    }

    public function showsDrafts(): bool
    {
        return $this->drafts;
    }

    /** @return Collection<int, Service> */
    public function services(): Collection
    {
        return $this->services ??= Service::query()->with('partner')->orderBy('position')->when(! $this->drafts, fn ($q) => $q->whereNotNull('live_at'))->get();
    }

    /** @return array<string, mixed> */
    public function card(Service $s): array
    {
        return ['code' => $s->code, 'name' => $s->name, 'href' => "/services/{$s->slug}", 'question' => $s->question, 'summary' => $s->summary, 'firstStep' => $s->first_step, 'problem' => $s->problem, 'delivery' => $s->delivery, 'price' => $s->priceText(), 'live' => $s->live_at !== null];
    }

    /** @return list<array<string, mixed>> */
    public function problems(): array
    {
        $out = [];
        foreach (Service::PROBLEMS as $id => $label) {
            $mine = $this->services()->where('problem', $id)->values();
            if ($mine->isNotEmpty()) {
                $out[] = ['id' => $id, 'label' => $label, 'question' => $mine[0]->question, 'services' => $mine->map($this->card(...))->all()];
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function articles(int $limit = 3, ?string $sector = null): array
    {
        return array_values(Article::query()->live()->with('sector')->when($sector, fn ($q) => $q->whereRelation('sector', 'slug', $sector))->latest('published_at')->limit($limit)->get()->map($this->articleCard(...))->all());
    }

    /** @return array<string, mixed> */
    public function articleCard(Article $a): array
    {
        return ['title' => $a->title, 'href' => "/insights/{$a->slug}", 'summary' => $a->summary, 'kind' => Article::KINDS[$a->kind], 'kindId' => $a->kind, 'author' => $a->author_name, 'date' => $a->published_at?->toIso8601String(), 'sector' => $a->sector?->name, 'minutes' => max(1, (int) round(Str::wordCount($a->body) / 220))];
    }

    /** @return list<array<string, mixed>> */
    public function sectors(): array
    {
        return array_values(Sector::query()->where('is_public', true)->orderBy('position')->get()->map(fn (Sector $s): array => ['name' => $s->name, 'href' => "/sectors/{$s->slug}", 'summary' => $s->summary])->all());
    }

    /** @return list<array<string, mixed>> */
    public function checks(): array
    {
        return array_values(Check::query()->live()->with(['service', 'version'])->get()->sortBy('service.position')->map(fn (Check $c): array => [
            'name' => $c->name, 'href' => "/checks/{$c->slug}", 'question' => $c->service->question, 'problem' => $c->service->problem, 'service' => $c->service_id, 'count' => count($c->version->definition['questions'] ?? []),
        ])->all());
    }

    /** @return list<array<string, mixed>> */
    public function partners(): array
    {
        return array_values(Partner::query()->shown()->orderBy('name')->get()->map(fn (Partner $p): array => ['name' => $p->name, 'field' => $p->field, 'summary' => $p->summary, 'website' => $p->website])->all());
    }

    /** @return array<string, mixed> */
    public function forBlocks(): array
    {
        return [
            'problems' => $this->problems(), 'sectors' => $this->sectors(), 'partners' => $this->partners(), 'library' => $this->articles(), 'checks' => $this->checks(),
            'choices' => $this->services()->map(fn (Service $s): array => ['code' => $s->code, 'name' => $s->name])->values()->all(),
        ];
    }

    /** @return array<string, string|bool> */
    public function meta(string $title, string $description, string $path, bool $index = true): array
    {
        return ['title' => $title, 'description' => Str::limit($description, 160), 'url' => url($path), 'image' => url('/brand/share.png'), 'index' => $index];
    }
}
