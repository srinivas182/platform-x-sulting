<?php

namespace App\Modules\Health;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Counts what goes wrong each day. It keeps where it happened and never what someone typed. */
final class Trouble
{
    /** @param 'error'|'slow'|'signin' $kind */
    public static function note(string $kind, string $what): void
    {
        try {
            DB::table('troubles')->upsert([['kind' => $kind, 'what' => Str::limit($what, 190, ''), 'day' => now('Africa/Johannesburg')->toDateString(), 'times' => 1, 'last_at' => now()]], ['kind', 'what', 'day'], ['times' => DB::raw('troubles.times + 1'), 'last_at' => now()]);
        } catch (Throwable) {
            // Noting a problem must never cause another one.
        }
    }

    public static function error(Throwable $e): void
    {
        self::note('error', class_basename($e).' in '.Str::after($e->getFile(), base_path().'/').':'.$e->getLine());
    }

    public static function today(string $kind): int
    {
        return (int) DB::table('troubles')->where('kind', $kind)->where('last_at', '>=', now()->subDay())->sum('times');
    }
}
