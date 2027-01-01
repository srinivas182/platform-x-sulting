<?php

namespace App\Modules\Billing;

/** All proposal and invoice arithmetic, in whole cents. */
final class Sums
{
    /**
     * @param  list<array{text: string, qty: int, each: int}>  $lines
     * @return array{subtotal: int, discount: int, net: int, vat: int, total: int}
     */
    public static function total(array $lines, float $discount, float $vatRate): array
    {
        $subtotal = array_sum(array_map(fn (array $l): int => $l['qty'] * $l['each'], $lines));
        $off = (int) round($subtotal * $discount / 100);
        $net = $subtotal - $off;
        $vat = (int) round($net * $vatRate / 100);

        return ['subtotal' => $subtotal, 'discount' => $off, 'net' => $net, 'vat' => $vat, 'total' => $net + $vat];
    }

    /**
     * Costs we only pass on, less their part of the discount.
     *
     * @param  list<array<string, mixed>>  $lines
     */
    public static function passed(array $lines, float $discount): int
    {
        $sum = array_sum(array_map(fn (array $l): int => empty($l['cost']) ? 0 : (int) $l['qty'] * (int) $l['each'], $lines));

        return $sum - (int) round($sum * $discount / 100);
    }

    /**
     * Shares an amount by percentages so the parts always add up to the whole, to the cent.
     *
     * @param  list<float>  $percents
     * @return list<int>
     */
    public static function split(int $cents, array $percents): array
    {
        $all = array_sum($percents);
        $sum = 0.0;
        $given = 0;
        $out = [];
        foreach ($percents as $p) {
            $sum += $p;
            $upTo = (int) round($cents * $sum / $all);
            $out[] = $upTo - $given;
            $given = $upTo;
        }

        return $out;
    }

    public static function rand(int $cents): string
    {
        return ($cents < 0 ? '-' : '').'R'.number_format(abs($cents) / 100, $cents % 100 === 0 ? 0 : 2, '.', ',');
    }

    /** Invoices always show cents. */
    public static function exact(int $cents): string
    {
        return ($cents < 0 ? '-' : '').'R'.number_format(abs($cents) / 100, 2, '.', ',');
    }
}
