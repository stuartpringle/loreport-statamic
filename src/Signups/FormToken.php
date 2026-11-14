<?php

namespace LorePort\Statamic\Signups;

/**
 * Form tokens carry the list and when the form was shown, signed with the
 * app key, so the list can't be swapped and bots that post instantly can be
 * spotted. Used instead of a CSRF token, which goes stale on cached pages.
 */
class FormToken
{
    /** Forms sent sooner than this after being shown are from bots. */
    public const MIN_SECONDS = 2;

    public static function make(string $listId, ?int $at = null): string
    {
        $payload = $listId.'|'.($at ?? now()->getTimestamp());

        return rtrim(strtr(base64_encode($payload), '+/', '-_'), '=').'.'.self::sign($payload);
    }

    /** @return array{list_id: string, shown_at: int}|null */
    public static function read(string $token): ?array
    {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2) {
            return null;
        }

        $payload = (string) base64_decode(strtr($parts[0], '-_', '+/'), true);
        if (! hash_equals(self::sign($payload), $parts[1])) {
            return null;
        }

        $fields = explode('|', $payload);
        if (count($fields) !== 2 || $fields[0] === '' || ! ctype_digit($fields[1])) {
            return null;
        }

        return ['list_id' => $fields[0], 'shown_at' => (int) $fields[1]];
    }

    private static function sign(string $payload): string
    {
        return substr(hash_hmac('sha256', 'loreport-form|'.$payload, (string) config('app.key')), 0, 24);
    }
}
