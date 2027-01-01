<?php

namespace App\Modules\Website\Http;

use App\Modules\Catalogue\Models\Sector;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Settings\Settings;
use App\Modules\Website\Models\Article;
use App\Modules\Website\Models\Page;
use App\Modules\Website\SiteData;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class SiteController
{
    public function __construct(private SiteData $site, private Settings $settings) {}

    public function page(string $slug = 'home'): Response
    {
        $page = Page::query()->where('slug', $slug)->first();
        $live = $page?->live();
        if (! $page || ! $live) {
            if ($slug !== 'home') {
                abort(404);
            }

            return Inertia::render('site/soon', ['meta' => $this->site->meta($this->settings->text('brand.name'), 'Our new website is almost ready.', '/', false)]);
        }

        return Inertia::render('site/page', ['blocks' => $live->blocks, 'data' => $this->site->forBlocks(), 'meta' => $this->site->meta($live->title, $live->description, $page->path())]);
    }

    public function services(): Response
    {
        return Inertia::render('site/services', ['problems' => $this->site->problems(), 'meta' => $this->site->meta('Services', 'Five business problems we help with, and the first step for each.', '/services')]);
    }

    public function service(string $slug): Response
    {
        $s = $this->site->services()->firstWhere('slug', $slug) ?? abort(404);

        return Inertia::render('site/service', [
            'service' => [...$this->site->card($s), 'content' => $s->content, 'duration' => $s->price_approved_at ? $s->duration : null, 'lead' => $s->lead_name, 'check' => $s->check_name, 'checkHref' => collect($this->site->checks())->firstWhere('service', $s->id)['href'] ?? null,
                'partner' => $s->partner && $s->partner->may_name ? $s->partner->name : null],
            'related' => $this->site->services()->where('problem', $s->problem)->where('id', '!=', $s->id)->map($this->site->card(...))->values(),
            'choices' => $this->site->forBlocks()['choices'],
            'meta' => $this->site->meta($s->first_step, $s->summary, "/services/{$s->slug}", $s->live_at !== null),
        ]);
    }

    public function sectors(): Response
    {
        return Inertia::render('site/sectors', ['sectors' => $this->site->sectors(), 'meta' => $this->site->meta('Sectors', 'How we help businesses across the South African economy.', '/sectors')]);
    }

    public function sector(string $slug): Response
    {
        $sector = Sector::query()->where('slug', $slug)->where('is_public', true)->firstOrFail();
        $cards = $this->site->services()->keyBy('code')->map($this->site->card(...));
        $stages = array_map(fn (array $stage): array => [...$stage, 'services' => array_values(array_filter(array_map(fn (string $c) => $cards->get($c), $stage['services'])))], $sector->content['stages'] ?? []);

        return Inertia::render('site/sector', [
            'sector' => ['name' => $sector->name, 'slug' => $sector->slug, 'summary' => $sector->summary, 'signs' => $sector->content['signs'], 'asks' => $sector->content['asks'] ?? [], 'stages' => $stages],
            'services' => array_values(array_filter(array_map(fn (string $c) => $cards->get($c), $sector->content['services']))),
            'articles' => $this->site->articles(6, $sector->slug), 'choices' => $this->site->forBlocks()['choices'],
            'meta' => $this->site->meta($sector->name, $sector->summary, "/sectors/{$sector->slug}"),
        ]);
    }

    public function insights(): Response
    {
        return Inertia::render('site/insights', ['articles' => $this->site->articles(200), 'kinds' => Article::KINDS, 'meta' => $this->site->meta('Insights', 'Articles, research and guides for people who run a business.', '/insights')]);
    }

    public function article(string $slug): Response
    {
        $a = Article::query()->with(['sector', 'service'])->where('slug', $slug)->when(! $this->site->showsDrafts(), fn ($q) => $q->live())->firstOrFail();
        $service = $a->service ? $this->site->services()->firstWhere('id', $a->service->id) : null;

        return Inertia::render('site/article', [
            'article' => [...$this->site->articleCard($a), 'html' => Str::markdown($a->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]), 'role' => $a->author_role, 'sources' => $a->sources, 'reviewer' => $a->reviewer_name, 'draft' => $a->published_at === null],
            'service' => $service ? $this->site->card($service) : null,
            'meta' => $this->site->meta($a->title, $a->summary, "/insights/{$a->slug}", $a->published_at !== null),
        ]);
    }

    public function contact(): Response
    {
        return Inertia::render('site/contact', ['choices' => $this->site->forBlocks()['choices'], 'meta' => $this->site->meta('Talk to us', 'Tell us what is worrying you. A senior person will reply.', '/contact')]);
    }

    public function sitemap(): HttpResponse
    {
        $paths = ['/book', '/checks', '/services', '/sectors', '/insights', '/contact'];
        foreach (Page::query()->whereHas('versions', fn ($q) => $q->where('live_from', '<=', now()))->get() as $p) {
            $paths[] = $p->path();
        }
        array_push($paths, ...array_column($this->site->checks(), 'href'));
        array_push($paths, ...Service::query()->live()->pluck('slug')->map(fn (string $s): string => "/services/{$s}")->all());
        array_push($paths, ...Sector::query()->where('is_public', true)->pluck('slug')->map(fn (string $s): string => "/sectors/{$s}")->all());
        array_push($paths, ...Article::query()->live()->pluck('slug')->map(fn (string $s): string => "/insights/{$s}")->all());
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.implode('', array_map(fn (string $p): string => '<url><loc>'.e(url($p)).'</loc></url>', $paths)).'</urlset>';

        return response($xml)->header('Content-Type', 'application/xml');
    }

    public function robots(): HttpResponse
    {
        $body = app()->isProduction() ? "User-agent: *\nDisallow: /hq\nDisallow: /login\nDisallow: /results\nDisallow: /bookings\nDisallow: /proposals\nDisallow: /invoices\nDisallow: /portal\nDisallow: /privacy-request/\nSitemap: ".url('/sitemap.xml')."\n" : "User-agent: *\nDisallow: /\n";

        return response($body)->header('Content-Type', 'text/plain');
    }
}
