<?php

namespace App\Modules\Assistant;

use App\Modules\Assistant\Models\ReadyAnswer;
use App\Modules\Catalogue\Models\Partner;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Checks\Models\Check;
use App\Modules\Website\Models\Article;
use App\Modules\Website\Models\Page;
use Illuminate\Support\Str;

/**
 * Everything the website assistant may use: what visitors can already open, and answers HQ approved.
 * It is read fresh each time, so something taken off the website is gone here at once.
 *
 * @phpstan-type Passage array{id: string, title: string, href: string|null, text: string, kind: string, short: string}
 */
final class Library
{
    private const array SKIP = ['a', 'an', 'the', 'and', 'or', 'of', 'to', 'in', 'on', 'for', 'is', 'are', 'was', 'be', 'do', 'does', 'did', 'you', 'your', 'i', 'my', 'me', 'we', 'our', 'us', 'it', 'its', 'this', 'that', 'with', 'what', 'which', 'who', 'how', 'when', 'where', 'why', 'can', 'could', 'would', 'should', 'will', 'have', 'has', 'if', 'at', 'from', 'by', 'about', 'not', 'there', 'tell', 'please', 'hi', 'hello', 'hey', 'need', 'want', 'help', 'get', 'give', 'any', 'some', 'so', 'am', 'as', 'just', 'know', 'like', 'much', 'many', 'more', 'than', 'then', 'they', 'them', 'their', 'business', 'company'];

    /** Different words for the same thing. */
    private const array SAME = ['meet' => 'call', 'meeting' => 'call', 'appointment' => 'call', 'consultation' => 'call', 'phone' => 'call', 'quiz' => 'check', 'assessment' => 'check', 'test' => 'check', 'diagnostic' => 'check', 'score' => 'check', 'supplier' => 'procurement', 'vendor' => 'procurement', 'loan' => 'funding', 'finance' => 'funding', 'investor' => 'funding', 'funder' => 'funding', 'staff' => 'team', 'employee' => 'team', 'people' => 'team', 'machine' => 'asset', 'equipment' => 'asset', 'automate' => 'ai', 'automation' => 'ai', 'software' => 'ai', 'margin' => 'profit', 'pricing' => 'price', 'timeline' => 'long', 'duration' => 'long', 'begin' => 'start', 'popia' => 'privacy', 'data' => 'information', 'industry' => 'sector'];

    /** @return list<Passage> */
    public function all(): array
    {
        $out = [];
        $add = function (string $id, string $title, ?string $href, string $text, string $kind, ?string $short = null) use (&$out): void {
            $text = trim((string) preg_replace('/\s+/', ' ', strip_tags($text)));
            if ($text !== '') {
                $out[] = ['id' => $id, 'title' => $title, 'href' => $href, 'text' => $text, 'kind' => $kind, 'short' => Str::limit(trim((string) preg_replace('/\s+/', ' ', strip_tags($short ?? $text))), 420)];
            }
        };
        foreach (ReadyAnswer::query()->whereNotNull('approved_at')->get() as $a) {
            $add("a{$a->id}", $a->question, $a->link, $a->answer, 'answer');
        }
        foreach (Service::query()->live()->orderBy('position')->get() as $s) {
            $c = $s->content;
            $href = "/services/{$s->slug}";
            $price = $s->priceText();
            $add("s{$s->id}", $s->name, $href, "{$s->question} {$s->summary} For: ".implode('. ', $c['for']).". The first step is the {$s->first_step}.".($price ? " {$price}, excluding VAT." : ''), 'service', "{$s->summary} The first step is the {$s->first_step}.");
            $add("g{$s->id}", "{$s->name}: what you get", $href, 'You get: '.implode('. ', $c['gets']).'. Not included: '.implode('. ', $c['not']).'.', 'service');
            foreach ($c['faqs'] as $n => $f) {
                $add("f{$s->id}.{$n}", $f['title'], $href, $f['text'], 'faq');
            }
        }
        foreach (Check::query()->live()->with('service')->get() as $k) {
            $add("c{$k->id}", $k->name, "/checks/{$k->slug}", "A free check. {$k->service->question} It takes a few minutes. You see your result before we ask for your details.", 'check');
        }
        foreach (Page::query()->get() as $p) {
            foreach ($p->live()->blocks ?? [] as $n => $b) {
                $items = array_map(fn (array $i): string => trim("{$i['title']}. {$i['text']}"), $b['items'] ?? []);
                if (($b['type'] ?? '') === 'questions') {
                    foreach ($b['items'] ?? [] as $m => $i) {
                        $add("p{$p->id}.{$n}.{$m}", $i['title'], $p->slug === 'home' ? '/' : "/{$p->slug}", $i['text'], 'faq');
                    }
                } elseif (trim(($b['text'] ?? '').implode('', $items)) !== '') {
                    $add("p{$p->id}.{$n}", $b['title'] ?: $p->name, $p->slug === 'home' ? '/' : "/{$p->slug}", trim(($b['text'] ?? '').' '.implode(' ', $items)), 'page');
                }
            }
        }
        foreach (Article::query()->live()->latest('published_at')->limit(200)->get() as $a) {
            $add("i{$a->id}", $a->title, "/insights/{$a->slug}", $a->summary.' '.Str::limit($a->body, 3000, ''), 'article', $a->summary);
        }
        foreach (Partner::query()->shown()->get() as $x) {
            $add("x{$x->id}", $x->name, '/partners', "{$x->name} works with us on {$x->field}. {$x->summary}", 'partner');
        }
        $add('book', 'Book a call', '/book', 'You can book a free 30-minute call by video or phone. Choose a time that suits you. You can move or cancel it with the link in your email.', 'page');

        return $out;
    }

    /**
     * The passages that fit best, with how much of the question they cover.
     *
     * @return array{found: list<Passage>, cover: float}
     */
    public function find(string $question, int $limit = 6): array
    {
        $want = self::words($question);
        $all = $this->all();
        if ($want === [] || $all === []) {
            return ['found' => [], 'cover' => 0.0];
        }
        $sets = [];
        $seen = [];
        foreach ($all as $n => $p) {
            $sets[$n] = ['title' => array_flip(self::words($p['title'])), 'text' => array_count_values(self::words($p['text'], false))];
            foreach (array_keys($sets[$n]['title'] + $sets[$n]['text']) as $w) {
                $seen[$w] = ($seen[$w] ?? 0) + 1;
            }
        }
        $score = $cover = [];
        $total = 0.0;
        // A rare word says more than a common one. A word nobody wrote counts too, so an odd question is not "covered".
        $worth = fn (string $w): float => log(1 + count($all) / (1 + ($seen[$w] ?? 0)));
        foreach ($want as $w) {
            $total += $worth($w);
        }
        foreach ($sets as $n => $s) {
            $score[$n] = $got = 0.0;
            foreach ($want as $w) {
                $in = isset($s['title'][$w]) || isset($s['text'][$w]);
                $got += $in ? $worth($w) : 0;
                $score[$n] += $in ? $worth($w) * ((isset($s['title'][$w]) ? 2.2 : 0) + min(3, $s['text'][$w] ?? 0) * 0.5) : 0;
            }
            $cover[$n] = $total > 0 ? $got / $total : 0.0;
            $score[$n] *= (0.4 + $cover[$n]) * (['answer' => 1.5, 'faq' => 1.25][$all[$n]['kind']] ?? 1);
        }
        arsort($score);
        $top = array_slice(array_filter($score, fn (float $x): bool => $x > 0), 0, $limit, true);

        return ['found' => array_map(fn (int $n): array => $all[$n], array_keys($top)), 'cover' => $top === [] ? 0.0 : $cover[array_key_first($top)]];
    }

    /** @return list<string> */
    public static function words(string $text, bool $once = true): array
    {
        $out = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text)) ?: [] as $w) {
            if (mb_strlen($w) < 2 || in_array($w, self::SKIP, true)) {
                continue;
            }
            $w = self::SAME[$w] ?? $w;
            $root = (string) preg_replace('/(?<=\w{4})(ing|ed|es|s|ly|ment)$/u', '', $w);
            $out[] = self::SAME[$root] ?? $root;
        }

        return $once ? array_values(array_unique($out)) : $out;
    }
}
