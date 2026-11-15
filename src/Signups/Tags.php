<?php

namespace LorePort\Statamic\Signups;

/**
 * LorePort tags to add to a reader when they sign up, such as the book page
 * the form was on. They come from the site (tag parameters and settings),
 * never from what the reader sends.
 *
 * Plain Laravel, no Statamic: LorePort's own author sites reuse it.
 */
class Tags
{
    /** LorePort accepts at most this many per signup, each this long. */
    public const MAX = 10;

    public const MAX_LENGTH = 64;

    /**
     * Tag names from a comma-separated string, a list (a Taggable field), or
     * several of those, cleaned and without repeats.
     *
     * @return list<string>
     */
    public static function clean(mixed ...$values): array
    {
        $tags = [];
        foreach ($values as $value) {
            if (is_object($value) && method_exists($value, 'value')) {
                $value = $value->value();
            }
            if ($value instanceof \Traversable) {
                $value = iterator_to_array($value, false);
            }
            $names = is_array($value) ? $value : explode(',', is_scalar($value) || $value instanceof \Stringable ? (string) $value : '');

            foreach ($names as $name) {
                if (! is_scalar($name)) {
                    continue;
                }
                $name = trim(mb_substr(trim(preg_replace('/[|,\s\x00-\x1F]+/u', ' ', strip_tags((string) $name))), 0, self::MAX_LENGTH));
                if ($name !== '' && ! in_array(mb_strtolower($name), array_map('mb_strtolower', $tags), true)) {
                    $tags[] = $name;
                }
            }
        }

        return array_slice($tags, 0, self::MAX);
    }
}
