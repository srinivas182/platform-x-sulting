<?php

namespace App\Support;

/** Keeps the platform from being used to reach private networks. */
final class PublicAddress
{
    /** The public IPv4 address of a host, or nothing when it is private or unknown. */
    public static function of(string $host): ?string
    {
        $host = trim($host, '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        foreach ($ips as $ip) {
            // One private address among several is enough to refuse.
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) || str_starts_with($ip, '100.') && (int) explode('.', $ip)[1] >= 64 && (int) explode('.', $ip)[1] < 128) {
                return null;
            }
        }

        return $ips[0] ?? null;
    }
}
