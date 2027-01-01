<?php

namespace App\Support;

/** The two fonts every page needs at once. Loading them early stops the text from jumping. */
final class Fonts
{
    /** @return list<string> */
    public static function first(): array
    {
        static $found = null;

        return $found ??= array_map(fn (string $f): string => '/build/assets/'.basename($f), [...(glob(public_path('build/assets/inter-latin-wght-normal-*.woff2')) ?: []), ...(glob(public_path('build/assets/poppins-latin-600-normal-*.woff2')) ?: [])]);
    }
}
