<?php

namespace LorePort\Statamic\Signups;

/**
 * Form tokens carry the list, the tags to add and when the form was shown,
 * signed with the app key, so the list and tags can't be changed and bots
 * that post instantly can be spotted. Used instead of a CSRF token, which goes stale on cached pages.
 */
class FormToken
{
    /** Forms sent sooner than this after being shown are from bots. */
    public const MIN_SECONDS = 2;

    /** How long a form, once shown, can be sent (cached pages included). */
    public const MAX_DAYS = 30;

    /** @param  list<string>  $tags */
    public static function make(string $listId, ?int $at = null, array $tags = []): string
    {
        $payload = $listId.'|'.($at ?? now()->getTimestamp());
        if ($tags !== []) {
            // Tag names never contain "|" or "," (Tags::clean() removes them).
            $payload .= '|'.implode(',', $tags);
        }

        return rtrim(strtr(base64_encode($payload), '+/', '-_'), '=').'.'.self::sign($payload);
    }

    /** @return array{list_id: string, shown_at: int, tags: list<string>}|null */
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

        // Two fields from forms shown before tags existed (cached pages), three with tags.
        $fields = explode('|', $payload);
        if (! in_array(count($fields), [2, 3], true) || $fields[0] === '' || ! ctype_digit($fields[1])) {
            return null;
        }
        if (now()->getTimestamp() - (int) $fields[1] > self::MAX_DAYS * 86400) {
            return null; // An old form: the reader is asked to reload the page.
        }

        return ['list_id' => $fields[0], 'shown_at' => (int) $fields[1], 'tags' => Tags::clean($fields[2] ?? '')];
    }

    private static function sign(string $payload): string
    {
        return substr(hash_hmac('sha256', 'loreport-form|'.$payload, (string) config('app.key')), 0, 24);
    }
}
