<?php

namespace App\Modules\Crm;

use Illuminate\Support\Str;

/** Turns names, numbers and addresses into plain keys, so the same company is recognised however it is typed. */
final class Keys
{
    /** Addresses anyone can have. They say nothing about a company. */
    private const array SHARED = ['gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'live.com', 'yahoo.com', 'icloud.com', 'me.com', 'aol.com', 'proton.me', 'protonmail.com', 'webmail.co.za', 'mweb.co.za', 'telkomsa.net', 'vodamail.co.za', 'absamail.co.za', 'iafrica.com', 'yahoo.co.uk', 'hotmail.co.uk', 'example.com'];

    public static function company(string $name): string
    {
        $k = Str::of(Str::ascii($name))->lower()->replaceMatches('/\((pty|rf|npc|soc)\)/', ' ')->replaceMatches('/[^a-z0-9]+/', ' ')->trim()->value();

        return trim((string) preg_replace('/\s+(pty|ltd|limited|proprietary|cc|npc|inc|incorporated|soc)\b/', '', " {$k}")) ?: $k;
    }

    /** South African numbers match whether they start with 0 or +27. */
    public static function phone(?string $phone): ?string
    {
        $d = preg_replace('/\D/', '', (string) $phone);
        $d = preg_replace('/^(0027|27)(?=\d{9}$)/', '0', (string) $d);

        return strlen((string) $d) >= 9 ? substr((string) $d, 0, 20) : null;
    }

    public static function domain(?string $email): ?string
    {
        $d = Str::contains((string) $email, '@') ? mb_strtolower(Str::afterLast((string) $email, '@')) : '';

        return $d !== '' && ! in_array($d, self::SHARED, true) ? $d : null;
    }
}
