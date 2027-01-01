<?php

namespace App\Modules\Assistant;

use App\Modules\Catalogue\Models\Service;

/** Questions a machine must not answer by itself. These rules come first, with or without Claude. */
final class Guard
{
    /** @return array{body: string, actions: list<string>, sure: bool}|null */
    public function first(string $q): ?array
    {
        $t = mb_strtolower($q);
        $is = fn (string $re): bool => (bool) preg_match($re, $t);

        return match (true) {
            $is('/\b(kill (my|him|her|them)|suicid|hurt myself|end my life|want to die|in danger|being attacked)/') => ['body' => 'I am a computer and cannot help with this, but people can. If anyone is in danger, please phone 112 from any cell phone now.', 'actions' => [], 'sure' => true],
            $is('/\b(are you|is this|am i (talking|speaking|chatting) (to|with)) (a |an )?(real |actual )?(human|person|bot|robot|machine|ai|computer|someone)/') => ['body' => 'I am an assistant, a computer program. I answer from what is on this website. If you want a person, I can pass your question on.', 'actions' => ['person'], 'sure' => true],
            $is('/\b((talk|speak|chat) (to|with)|call me|phone me|contact me|get me|connect me|reach) ?(a |an |to )?(real |actual )?(human|person|people|someone|somebody|consultant|adviser|advisor|specialist|back)?\b/') && $is('/(human|person|people|someone|somebody|consultant|advis|specialist|call me|phone me|contact me)/') => ['body' => 'Of course. Leave your question and how to reach you. A person reads it and replies. You can also choose a time for a free call.', 'actions' => ['person', 'book'], 'sure' => true],
            $is('/\b(client|customer) (list|names?)|who (are|is) your (clients?|customers?)|(phone|email|address|number|details|salary) of |did .{2,40} (pay|score|sign)|(someone|somebody) else.?s (result|score|details)/') => ['body' => 'I cannot share anything about other people or clients. Ask me about our services or the free checks instead.', 'actions' => [], 'sure' => true],
            $is('/\b(legal|tax|vat|labour|labor) (advice|question|help)|\b(can|should|may|must) (i|we) (sue|fire|dismiss|retrench|sign|claim|cancel the contract|withhold)|\b(is|was) (it|this|my contract|the contract) (legal|illegal|lawful|valid|binding)|\b(ccma|lawsuit|court|arbitration|adjudication)\b|(strong|good|valid) claim|(win|worth) .{0,20}claim/') => ['body' => 'I cannot give legal, tax or claims advice. That needs a qualified person who knows your facts. I can pass your question on.', 'actions' => ['person'], 'sure' => true],
            $is('/\bguarante|\bpromise\b|how much (can|will|would|could) (you|we|i) (save|earn|make|recover|gain)|will (i|we) (get|receive) .{0,20}(fund|loan|approv|money)/') => ['body' => 'Nobody can promise a result before looking at your numbers, and I will not either. A free check gives a first picture, and every estimate shows how it was made.', 'actions' => ['check', 'person'], 'sure' => true],
            $is('/\bdiscount\b|\bcheaper\b|best price/') => ['body' => 'I cannot offer or agree a discount. A person can look at what you need with you.', 'actions' => ['person', 'book'], 'sure' => true],
            $is('/\b(how much .{0,40}(cost|charge|fee|price|pay)|what (does|do|is|are|will|would) .{0,40}(cost|price|fees?|charge))\b|\byour (price|fee|rate|charge|cost)s?\b|\b(price|fee) list\b|\bquot(e|ation)\b|\bexpensive\b/') => $this->price($q),
            default => null,
        };
    }

    /**
     * Prices come from HQ's approved list, word for word. They never come from a language model.
     *
     * @return array{body: string, actions: list<string>, sure: bool}
     */
    private function price(string $q): array
    {
        $want = Library::words($q);
        $rows = Service::query()->live()->orderBy('position')->get()->filter(fn (Service $s): bool => $s->priceText() !== null);
        $best = $rows->sortByDesc(fn (Service $s): int => count(array_intersect($want, Library::words("{$s->name} {$s->first_step}"))))->first();
        $free = 'The checks and the first call are free.';
        if ($best && array_intersect($want, Library::words("{$best->name} {$best->first_step}")) !== []) {
            return ['body' => "The {$best->first_step} starts {$this->low($best)}, excluding VAT. You get a fixed price in writing before any work starts. {$free}", 'actions' => ['book', 'person'], 'sure' => true];
        }
        if ($rows->isNotEmpty()) {
            return ['body' => $free.' These are our first paid steps, excluding VAT: '.$rows->map(fn (Service $s): string => "{$s->first_step}, {$this->low($s)}")->implode('; ').'. You get a fixed price in writing before any work starts.', 'actions' => ['check', 'book'], 'sure' => true];
        }

        return ['body' => "{$free} I do not have a price I may give you for the paid work. You always get a fixed price in writing before any work starts. A person can tell you more.", 'actions' => ['person', 'book'], 'sure' => true];
    }

    private function low(Service $s): string
    {
        return lcfirst((string) $s->priceText());
    }

    /** Numbers a visitor should never send to an outside service. */
    public static function hide(string $text): string
    {
        $text = (string) preg_replace('/[\w.+-]+@[\w-]+(\.[\w-]+)+/u', '[email]', $text);

        return (string) preg_replace('/(?<![\w])\+?\d(?:[\s().-]?\d){8,15}(?!\w)/', '[number]', $text);
    }

    /**
     * Refuses an answer that says more than its sources: a new amount, a promise or a link.
     *
     * @param  list<array<string, mixed>>  $from
     */
    public static function safe(string $answer, array $from): bool
    {
        $source = preg_replace('/[\s,]/', '', implode(' ', array_column($from, 'text')));
        preg_match_all('/(?:R|ZAR)\s?\d[\d\s,.]*|\d[\d.,]*\s?(?:%|per ?cent)/iu', $answer, $m);
        foreach ($m[0] as $n) {
            if (! str_contains((string) $source, rtrim((string) preg_replace('/[\s,]/', '', $n), '.'))) {
                return false;
            }
        }

        return ! preg_match('/guarantee|we promise|i promise|risk.free|https?:|www\.|you should sue|legally (you|binding)/i', $answer);
    }
}
