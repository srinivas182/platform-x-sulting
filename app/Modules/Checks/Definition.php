<?php

namespace App\Modules\Checks;

use Illuminate\Validation\ValidationException;

/** Cleans what the editor sends, and lists what must be fixed before approval. */
final class Definition
{
    public const int MAX_QUESTIONS = 20;

    /**
     * @param  array<string, mixed>  $in
     * @return array<string, mixed>
     */
    public static function clean(array $in): array
    {
        $s = fn (mixed $v, int $max = 300): string => is_scalar($v) ? mb_substr(trim((string) $v), 0, $max) : '';
        $n = fn (mixed $v, float $min, float $max): float|int => max($min, min($max, is_numeric($v) ? $v + 0 : $min));
        $list = fn (mixed $v): array => is_array($v) ? array_values($v) : [];
        $id = fn (mixed $v): string => mb_substr((string) preg_replace('/[^a-z0-9_-]/i', '', is_scalar($v) ? (string) $v : ''), 0, 40);

        $questions = [];
        foreach (array_slice($list($in['questions'] ?? []), 0, self::MAX_QUESTIONS) as $q) {
            $type = in_array($q['type'] ?? '', ['choice', 'number', 'slider', 'money'], true) ? $q['type'] : 'choice';
            $bands = array_map(fn ($b): array => ['from' => $n($b['from'] ?? 0, 0, 1e12), 'points' => (int) $n($b['points'] ?? 0, 0, 100)], array_slice($list($q['bands'] ?? []), 0, 8));
            usort($bands, fn (array $a, array $b): int => $a['from'] <=> $b['from']);
            $questions[] = [
                'id' => $id($q['id'] ?? ''), 'type' => $type, 'text' => $s($q['text'] ?? '', 160), 'help' => $s($q['help'] ?? '', 240),
                'area' => isset(Scorer::AREAS[$q['area'] ?? '']) ? $q['area'] : '', 'required' => (bool) ($q['required'] ?? false),
                'options' => $type === 'choice' ? array_map(fn ($o): array => ['id' => $id($o['id'] ?? ''), 'label' => $s($o['label'] ?? '', 120), 'points' => (int) $n($o['points'] ?? 0, 0, 100)], array_slice($list($q['options'] ?? []), 0, 8)) : [],
                'min' => $n($q['min'] ?? 0, 0, 1e12), 'max' => $n($q['max'] ?? 100, 0, 1e12), 'unit' => $s($q['unit'] ?? '', 20), 'bands' => $type === 'choice' ? [] : $bands,
                'sectors' => array_values(array_filter(array_map($id, $list($q['sectors'] ?? [])))),
                'showIf' => ['question' => $id($q['showIf']['question'] ?? ''), 'options' => array_map($id, $list($q['showIf']['options'] ?? []))],
            ];
        }
        $areas = [];
        foreach (Scorer::AREAS as $key => $label) {
            $a = $in['areas'][$key] ?? [];
            $areas[$key] = ['weight' => (int) $n($a['weight'] ?? 20, 0, 100), 'gap' => $s($a['gap'] ?? '', 300), 'action' => $s($a['action'] ?? '', 300)];
        }
        $bands = [];
        foreach ([0, 40, 70] as $k => $from) {
            $b = $in['bands'][$k] ?? [];
            $bands[] = ['from' => $k === 0 ? 0 : (int) $n($b['from'] ?? $from, 1, 100), 'label' => $s($b['label'] ?? '', 40), 'text' => $s($b['text'] ?? '', 240)];
        }
        $v = $in['value'] ?? [];

        return [
            'intro' => $s($in['intro'] ?? '', 300), 'questions' => $questions, 'areas' => $areas, 'bands' => $bands,
            'value' => [
                'kind' => in_array($v['kind'] ?? '', ['percent', 'product', 'project'], true) ? $v['kind'] : 'none',
                'base' => $id($v['base'] ?? ''), 'spent' => $id($v['spent'] ?? ''), 'done' => $id($v['done'] ?? ''), 'low' => $n($v['low'] ?? 1, 0, 100), 'high' => $n($v['high'] ?? 2, 0, 100),
                'times' => $n($v['times'] ?? 1, 1, 366), 'title' => $s($v['title'] ?? '', 120), 'text' => $s($v['text'] ?? '', 300), 'assumptions' => array_values(array_filter(array_map(fn ($x): string => $s($x, 200), $list($v['assumptions'] ?? [])))),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return list<string>
     */
    public static function problems(array $d): array
    {
        $out = [];
        $add = function (bool $bad, string $say) use (&$out): void {
            if ($bad) {
                $out[] = $say;
            }
        };
        $add($d['intro'] === '', 'Add an introduction.');
        $add(count($d['questions']) < 3, 'Add at least three questions.');
        $seen = [];
        $scored = [];
        foreach ($d['questions'] as $i => $q) {
            $no = 'Question '.($i + 1);
            $add($q['text'] === '', "{$no} has no words.");
            $add($q['id'] === '' || isset($seen[$q['id']]), "{$no} is a copy with the same code. Remove it and add it again.");
            if ($q['type'] === 'choice') {
                $ids = array_column($q['options'], 'id');
                $add(count($ids) < 2, "{$no} needs at least two answers.");
                $add(in_array('', array_column($q['options'], 'label'), true) || in_array('', $ids, true), "{$no} has an empty answer.");
                $add(count($ids) !== count(array_unique($ids)), "{$no} has two answers with the same code.");
            } else {
                $add($q['max'] <= $q['min'], "{$no} needs a highest number above its lowest.");
                $add($q['area'] !== '' && ($q['bands'] === [] || $q['bands'][0]['from'] > $q['min']), "{$no} needs points from its lowest number up.");
            }
            if ($q['showIf']['question'] !== '') {
                $before = $seen[$q['showIf']['question']] ?? null;
                $add($before === null || $q['showIf']['options'] === [] || array_diff($q['showIf']['options'], $before) !== [], "{$no} depends on an earlier answer that is not there.");
            }
            $seen[$q['id']] = array_column($q['options'], 'id');
            // A question some people never see cannot be the only one that scores an area.
            if ($q['area'] !== '' && $q['sectors'] === [] && $q['showIf']['question'] === '' && $q['required']) {
                $scored[$q['area']] = true;
            }
        }
        foreach ($d['areas'] as $key => $a) {
            if ($a['weight'] === 0) {
                continue;
            }
            $label = Scorer::AREAS[$key];
            $add(! isset($scored[$key]), "{$label} needs a scored question that everyone must answer, or a weight of 0.");
            $add($a['gap'] === '' || $a['action'] === '', "{$label} needs its gap and its first action in words.");
        }
        $add(array_sum(array_column($d['areas'], 'weight')) !== 100, 'The five weights must add up to 100.');
        $add(in_array('', array_column($d['bands'], 'label'), true) || in_array('', array_column($d['bands'], 'text'), true), 'Name and explain all three score levels.');
        $add($d['bands'][1]['from'] >= $d['bands'][2]['from'], 'The score levels must go up.');
        $v = $d['value'];
        if ($v['kind'] !== 'none') {
            $types = array_column($d['questions'], 'type', 'id');
            $add(($types[$v['base']] ?? '') !== 'money', 'The rand estimate needs a rand question to start from.');
            $add($v['title'] === '' || $v['text'] === '' || $v['assumptions'] === [], 'Explain the rand estimate and list what it assumes.');
            $add(in_array($v['kind'], ['percent', 'product'], true) && ($v['low'] <= 0 || $v['high'] <= $v['low']), 'The rand estimate needs a low and a higher percentage.');
            $add($v['kind'] === 'product' && ($types[$v['spent']] ?? '') !== 'slider', 'The rand estimate needs a slider to multiply by.');
            $add($v['kind'] === 'project' && (($types[$v['spent']] ?? '') !== 'slider' || ($types[$v['done']] ?? '') !== 'slider'), 'The project estimate needs sliders for money spent and work done.');
        }

        return $out;
    }

    /** @param array<string, mixed> $d */
    public static function mustBeReady(array $d): void
    {
        if ($p = self::problems($d)) {
            throw ValidationException::withMessages(['approve' => $p[0]]);
        }
    }

    /**
     * What a visitor's browser receives. Points and weights stay on the server.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public static function forVisitor(array $d): array
    {
        return ['intro' => $d['intro'], 'questions' => array_map(function (array $q): array {
            unset($q['area'], $q['bands']);
            $q['options'] = array_map(fn (array $o): array => ['id' => $o['id'], 'label' => $o['label']], $q['options']);

            return $q;
        }, $d['questions'])];
    }
}
