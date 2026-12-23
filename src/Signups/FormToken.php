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

    /**
     * Forms on statically cached pages can be shown long after the page was
     * made (Statamic's half and full caches keep a page until its content
     * changes), so the form's script swaps a token older than this for a new one.
     */
    public const RENEW_AFTER_DAYS = 7;

    /** @return array{list_id: string, shown_at: int, tags: list<string>}|null */
    public static function read(string $token): ?array
    {
        $read = self::parse($token);
        if ($read === null || now()->getTimestamp() - $read['shown_at'] > self::MAX_DAYS * 86400) {
            return null; // An old form: the reader is asked to reload the page.
        }

        return $read;
    }

    /**
     * A new token for the same list and tags, from a properly signed one of
     * any age (a form on an old cached page). It counts as shown MIN_SECONDS
     * ago: the page itself was shown long before, so it's not a bot's instant post.
     */
    public static function renew(string $token): ?string
    {
        $read = self::parse($token);

        return $read === null ? null : self::make($read['list_id'], now()->getTimestamp() - self::MIN_SECONDS, $read['tags']);
    }

    /** @return array{list_id: string, shown_at: int, tags: list<string>}|null */
    private static function parse(string $token): ?array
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
        return ['list_id' => $fields[0], 'shown_at' => (int) $fields[1], 'tags' => Tags::clean($fields[2] ?? '')];
    }

    private static function sign(string $payload): string
    {
        return substr(hash_hmac('sha256', 'loreport-form|'.$payload, (string) config('app.key')), 0, 24);
    }
}
