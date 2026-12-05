<?php

namespace LorePort\Statamic\Signups;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Limits on signups from this site, so a bot with many addresses can't make
 * LorePort email strangers in the author's name: a few per IP address in ten
 * minutes, a cap per hour for the whole site, and the same address sent
 * again within ten minutes isn't sent (or emailed) twice.
 *
 * Plain Laravel, no Statamic.
 */
class Limits
{
    /** True if this visitor, or the site as a whole, has reached its limit; counts one more otherwise. */
    public static function tooMany(?string $ip): bool
    {
        $perIp = 'loreport-signup:'.sha1((string) $ip);
        $site = 'loreport-signup:site';
        if (RateLimiter::tooManyAttempts($perIp, (int) config('loreport.signups_per_ip', 5))
            || RateLimiter::tooManyAttempts($site, (int) config('loreport.signups_per_hour', 100))) {
            return true;
        }
        RateLimiter::hit($perIp, 600);
        RateLimiter::hit($site, 3600);

        return false;
    }

    /** What this address got when it joined this list in the last ten minutes, or null. */
    public static function sentRecently(string $email, string $listId): ?string
    {
        $status = Cache::get(self::key($email, $listId));

        return is_string($status) ? $status : null;
    }

    public static function rememberSent(string $email, string $listId, string $status): void
    {
        Cache::put(self::key($email, $listId), $status, now()->addMinutes(10));
    }

    private static function key(string $email, string $listId): string
    {
        return 'loreport.sent.'.sha1(mb_strtolower(trim($email)).'|'.$listId);
    }
}
