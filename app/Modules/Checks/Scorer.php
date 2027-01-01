<?php

namespace App\Modules\Checks;

use Illuminate\Validation\ValidationException;

/**
 * Turns answers into a result. The same answers and the same approved version always give the same result.
 *
 * @phpstan-type Answers array<string, string|int|float|null>
 */
final class Scorer
{
    public const array AREAS = ['price' => 'Price', 'risk' => 'Risk', 'value' => 'Value', 'cost' => 'Cost', 'scale' => 'Scale'];

    /**
     * The questions this person sees, given their sector and earlier answers.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $answers
     * @return list<array<string, mixed>>
     */
    public static function visible(array $definition, array $answers, ?string $sector): array
    {
        $shown = [];
        foreach ($definition['questions'] as $q) {
            if ($q['sectors'] !== [] && ! in_array($sector, $q['sectors'], true)) {
                continue;
            }
            if ($q['showIf']['question'] !== '' && (! isset($shown[$q['showIf']['question']]) || ! in_array($answers[$q['showIf']['question']] ?? null, $q['showIf']['options'], true))) {
                continue;
            }
            $shown[$q['id']] = $q;
        }

        return array_values($shown);
    }

    /**
     * Keeps only answers to questions this person was shown, and checks each one.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $answers
     * @return array<string, string|float|null>
     */
    public static function accept(array $definition, array $answers, ?string $sector): array
    {
        $out = [];
        foreach (self::visible($definition, $answers, $sector) as $q) {
            $a = $answers[$q['id']] ?? null;
            if ($a === null || $a === '') {
                if ($q['required']) {
                    throw ValidationException::withMessages(['answers' => "Please answer: {$q['text']}"]);
                }
                $out[$q['id']] = null;

                continue;
            }
            $ok = $q['type'] === 'choice' ? is_string($a) && in_array($a, array_column($q['options'], 'id'), true) : is_numeric($a) && $a >= $q['min'] && $a <= $q['max'];
            if (! $ok) {
                throw ValidationException::withMessages(['answers' => "Check your answer to: {$q['text']}"]);
            }
            $out[$q['id']] = $q['type'] === 'choice' ? (string) $a : (float) $a;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  array<string, string|int|float|null>  $answers
     * @return array<string, mixed>
     */
    public static function score(array $d, array $answers, ?string $sector): array
    {
        $points = [];
        foreach (self::visible($d, $answers, $sector) as $q) {
            $a = $answers[$q['id']] ?? null;
            if ($q['area'] === '' || $a === null) {
                continue;
            }
            $p = $q['type'] === 'choice' ? self::optionPoints($q, (string) $a) : self::bandPoints($q, (float) $a);
            if ($p !== null) {
                $points[$q['area']][] = $p;
            }
        }

        $value = self::value($d, $answers);
        // Spending ahead of progress is hard evidence, so it also counts towards the Cost score.
        if (isset($value['pace'])) {
            $points['cost'][] = (int) round(max(0, min(1, ($value['pace'] - 0.6) / 0.4)) * 100);
            unset($value['pace']);
        }

        $areas = [];
        $sum = 0;
        $weight = 0;
        $gap = null;
        foreach (self::AREAS as $id => $label) {
            $mine = $points[$id] ?? [];
            $score = $mine ? (int) round(array_sum($mine) / count($mine)) : null;
            $areas[] = ['id' => $id, 'label' => $label, 'score' => $score];
            $w = (int) $d['areas'][$id]['weight'];
            if ($score === null || $w === 0) {
                continue;
            }
            $sum += $score * $w;
            $weight += $w;
            // The lowest score is the biggest gap. If two are equal, the more important area comes first.
            if ($gap === null || $score < $gap['score'] || ($score === $gap['score'] && $w > $gap['weight'])) {
                $gap = ['id' => $id, 'label' => $label, 'score' => $score, 'weight' => $w];
            }
        }
        $total = $weight ? (int) round($sum / $weight) : 0;
        $band = $d['bands'][0];
        foreach ($d['bands'] as $b) {
            if ($total >= $b['from']) {
                $band = $b;
            }
        }
        $tone = ['low', 'middle', 'good'][(int) array_search($band, $d['bands'], true)];

        return [
            'score' => $total,
            'band' => ['label' => $band['label'], 'text' => $band['text'], 'tone' => $tone],
            'areas' => $areas,
            'gap' => $gap && $gap['score'] < 100 ? ['id' => $gap['id'], 'label' => $gap['label'], 'text' => $d['areas'][$gap['id']]['gap'], 'action' => $d['areas'][$gap['id']]['action']] : null,
            'value' => isset($value['low']) ? $value : null,
            'noValue' => $d['value']['kind'] !== 'none' && ! isset($value['low']) ? ($value['why'] ?? 'You skipped a number we need, so we have not guessed a rand value.') : null,
        ];
    }

    /** @param array<string, mixed> $q */
    private static function optionPoints(array $q, string $answer): ?int
    {
        foreach ($q['options'] as $o) {
            if ($o['id'] === $answer) {
                return $o['points'];
            }
        }

        return null;
    }

    /** @param array<string, mixed> $q */
    private static function bandPoints(array $q, float $answer): ?int
    {
        $p = null;
        foreach ($q['bands'] as $b) {
            if ($answer >= $b['from']) {
                $p = $b['points'];
            }
        }

        return $p;
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  array<string, string|int|float|null>  $answers
     * @return array<string, mixed>
     */
    private static function value(array $d, array $answers): array
    {
        $v = $d['value'];
        $num = fn (string $k): ?float => isset($answers[$v[$k]]) && is_numeric($answers[$v[$k]]) ? (float) $answers[$v[$k]] : null;
        if ($v['kind'] === 'percent') {
            $base = $num('base');

            return $base ? ['low' => self::neat($base * $v['low'] / 100), 'high' => self::neat($base * $v['high'] / 100), 'title' => $v['title'], 'text' => $v['text'], 'assumptions' => $v['assumptions']] : [];
        }
        if ($v['kind'] === 'product') {
            [$each, $many] = [$num('base'), $num('spent')];
            // A slider in percent is a share of the amount, not a number of times.
            $share = array_any($d['questions'], fn (array $q): bool => $q['id'] === $v['spent'] && $q['unit'] === '%') ? 100 : 1;
            $base = (float) $each * (float) $many * $v['times'] / $share;

            return $base > 0 ? ['low' => self::neat($base * $v['low'] / 100), 'high' => self::neat($base * $v['high'] / 100), 'title' => $v['title'], 'text' => $v['text'], 'assumptions' => $v['assumptions']] : [];
        }
        if ($v['kind'] === 'project') {
            [$budget, $spent, $done] = [$num('base'), $num('spent'), $num('done')];
            if (! $budget || $spent === null || $done === null || $spent <= 0) {
                return [];
            }
            $pace = $done / $spent;
            if ($done >= $spent) {
                return ['pace' => $pace, 'why' => 'Your spending is not ahead of your progress, so these numbers show no extra cost.'];
            }
            if ($done < 10) {
                return ['why' => 'It is too early to estimate a final cost. Try again when at least 10% of the work is done.'];
            }

            // Two standard project formulas: the rest goes to plan, or the rest costs as much as the work so far.
            return ['pace' => $pace, 'low' => self::neat($budget * ($spent - $done) / 100), 'high' => self::neat($budget * ($spent / $done - 1)), 'title' => $v['title'], 'text' => $v['text'], 'assumptions' => $v['assumptions']];
        }

        return [];
    }

    /** Two meaningful figures. An estimate should not look exact. */
    private static function neat(float $n): int
    {
        if ($n < 1) {
            return 0;
        }
        $step = 10 ** max(0, (int) floor(log10($n)) - 1);

        return (int) (round($n / $step) * $step);
    }
}
