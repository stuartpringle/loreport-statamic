<?php

namespace LorePort\Statamic\Books;

use LorePort\Statamic\Settings;

/**
 * What's kept of a book or series from LorePort's API: only the known fields,
 * cleaned, so nothing unexpected is stored or later shown. The same shape as
 * the WordPress plugin's copy.
 */
class Clean
{
    public const ID = '/^[0-9a-z]{26}$/';

    public static function book(array $book): ?array
    {
        $id = self::text($book['id'] ?? '');
        if (! preg_match(self::ID, $id)) {
            return null;
        }
        $formats = [];
        foreach ((array) ($book['formats'] ?? []) as $format) {
            if (is_array($format)) {
                $formats[] = [
                    'id' => self::text($format['id'] ?? ''),
                    'format' => self::key($format['format'] ?? ''),
                    'isbn' => self::text($format['isbn'] ?? ''),
                    'asin' => self::text($format['asin'] ?? ''),
                ];
            }
        }
        $cover = is_array($book['cover'] ?? null) ? $book['cover'] : [];
        $title = self::text($book['title'] ?? '');

        return [
            'id' => $id,
            'pen_name_id' => self::text($book['pen_name_id'] ?? ''),
            'slug' => self::slug(($book['slug'] ?? '') ?: $title),
            'title' => $title,
            'subtitle' => self::text($book['subtitle'] ?? ''),
            'series_id' => self::text($book['series_id'] ?? ''),
            'series_name' => self::text($book['series_name'] ?? ''),
            'series_number' => self::text($book['series_number'] ?? ''),
            'tagline' => self::text($book['tagline'] ?? ''),
            'pitch' => self::paragraphs($book['pitch'] ?? ''),
            'blurb' => self::paragraphs($book['blurb'] ?? ''),
            'blurb_html' => Html::clean($book['blurb_html'] ?? ''),
            'card_blurb' => self::paragraphs($book['card_blurb'] ?? ''),
            'card_blurb_html' => Html::clean($book['card_blurb_html'] ?? ''),
            'cover' => [
                'url' => self::url($cover['url'] ?? $book['cover_url'] ?? ''),
                'width' => max(0, (int) ($cover['width'] ?? 0)),
                'height' => max(0, (int) ($cover['height'] ?? 0)),
                'hash' => preg_match('/^[0-9a-f]{64}$/', (string) ($cover['hash'] ?? '')) ? (string) $cover['hash'] : '',
            ],
            'release_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($book['release_date'] ?? '')) ? (string) $book['release_date'] : '',
            'featured' => ! empty($book['featured']),
            'url' => self::url($book['url'] ?? ''),
            'status' => ($book['status'] ?? '') === 'draft' ? 'draft' : 'ready',
            'page_published' => ! empty($book['page_published']),
            'signup_list_id' => Settings::listId($book['signup_list_id'] ?? ''),
            'page' => self::page((array) ($book['page'] ?? [])),
            'formats' => $formats,
            'retailer_links' => self::links($book['retailer_links'] ?? []),
            'mood_boards' => self::boards($book['mood_boards'] ?? []),
            'updated_at' => self::text($book['updated_at'] ?? ''),
        ];
    }

    public static function series(array $series): ?array
    {
        $id = self::text($series['id'] ?? '');
        if (! preg_match(self::ID, $id)) {
            return null;
        }
        $ids = array_values(array_filter(array_map('strval', (array) ($series['book_ids'] ?? [])), fn ($id) => (bool) preg_match(self::ID, $id)));
        $start = (string) ($series['start_book_id'] ?? '');
        $name = self::text($series['name'] ?? '');

        return [
            'id' => $id,
            'pen_name_id' => self::text($series['pen_name_id'] ?? ''),
            'slug' => self::slug(($series['slug'] ?? '') ?: $name),
            'name' => $name,
            'description' => self::paragraphs($series['description'] ?? ''),
            'description_html' => Html::clean($series['description_html'] ?? ''),
            'position' => max(0, (int) ($series['position'] ?? 0)),
            'url' => self::url($series['url'] ?? ''),
            'page_published' => ! empty($series['page_published']),
            'book_ids' => $ids,
            'start_book_id' => in_array($start, $ids, true) ? $start : ($ids[0] ?? ''),
            'retailer_links' => self::links($series['retailer_links'] ?? []),
            'mood_boards' => self::boards($series['mood_boards'] ?? []),
            'updated_at' => self::text($series['updated_at'] ?? ''),
        ];
    }

    /** The book page's parts below the book: sections in the author's order, praise and the sample. */
    private static function page(array $page): array
    {
        $praise = [];
        foreach (array_slice((array) ($page['praise'] ?? []), 0, 20) as $row) {
            $quote = is_array($row) ? self::paragraphs($row['quote'] ?? '') : '';
            if ($quote !== '') {
                $praise[] = [
                    'quote' => $quote,
                    'by' => self::text($row['by'] ?? ''),
                    'url' => preg_match('#^https?://#i', (string) ($row['url'] ?? '')) ? self::cap((string) $row['url'], 2000) : '',
                ];
            }
        }
        $sample = is_array($page['sample'] ?? null) ? Html::clean($page['sample']['html'] ?? '') : '';
        $sections = array_values(array_unique(array_intersect(array_map('strval', (array) ($page['sections'] ?? [])), ['praise', 'join', 'sample', 'series'])));

        return [
            'sections' => array_values(array_filter($sections, fn ($s) => match ($s) {
                'praise' => $praise !== [],
                'sample' => $sample !== '',
                default => true,
            })),
            'praise' => $praise,
            'sample' => $sample === '' ? null : ['title' => self::text($page['sample']['title'] ?? ''), 'html' => $sample],
        ];
    }

    /** Store links, a book's or a series'. */
    public static function links(mixed $links): array
    {
        $clean = [];
        foreach ((array) $links as $link) {
            if (! is_array($link) || self::url($link['url'] ?? '') === '') {
                continue;
            }
            $clean[] = [
                'id' => self::text($link['id'] ?? ''),
                'retailer' => self::key($link['retailer'] ?? ''),
                'label' => self::text($link['name'] ?? ''),
                'custom_label' => self::text($link['custom_label'] ?? ''),
                'default_label' => self::text($link['default_label'] ?? ''),
                'url' => self::url($link['url']),
                'go_url' => self::url($link['go_url'] ?? ''),
                'format_id' => self::text($link['format_id'] ?? ''),
            ];
        }

        return $clean;
    }

    /**
     * The author's public Pinterest mood boards: Pinterest's own addresses
     * only, and a cover LorePort keeps (showing the card asks nothing of Pinterest).
     */
    public static function boards(mixed $boards): array
    {
        $clean = [];
        foreach (array_slice((array) $boards, 0, 12) as $board) {
            $url = is_array($board) ? (string) ($board['url'] ?? '') : '';
            if (! preg_match('#^https://([a-z]{2,3}\.|www\.)?pinterest\.[a-z.]{2,6}/#', $url)) {
                continue;
            }
            $embed = (string) ($board['embed_url'] ?? '');
            $clean[] = [
                'id' => self::text($board['id'] ?? ''),
                'name' => self::text($board['name'] ?? ''),
                'url' => self::cap($url, 2000),
                'cover_url' => self::url($board['cover_url'] ?? ''),
                // Only when the author chose to show the board itself, and only Pinterest's embed.
                'embed_url' => ! empty($board['embed']) && str_starts_with($embed, 'https://assets.pinterest.com/ext/embed.html?') ? self::cap($embed, 2000) : '',
            ];
        }

        return $clean;
    }

    private static function text(mixed $value): string
    {
        $value = is_scalar($value) ? (string) $value : '';

        return self::cap(trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? ''), 500);
    }

    /** Plain text that keeps its line breaks (blurbs, pitches, quotes). */
    private static function paragraphs(mixed $value): string
    {
        $value = is_scalar($value) ? strip_tags((string) $value) : '';

        return self::cap(trim(str_replace("\r\n", "\n", $value)), 20000);
    }

    private static function url(mixed $value): string
    {
        $value = is_string($value) ? trim($value) : '';

        return str_starts_with($value, 'https://') && filter_var($value, FILTER_VALIDATE_URL) ? self::cap($value, 2000) : '';
    }

    private static function key(mixed $value): string
    {
        return substr(preg_replace('/[^a-z0-9_]/', '', strtolower(is_scalar($value) ? (string) $value : '')), 0, 40);
    }

    private static function slug(mixed $value): string
    {
        return substr(trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(\Illuminate\Support\Str::ascii(is_scalar($value) ? (string) $value : ''))), '-'), 0, 120);
    }

    private static function cap(string $value, int $length): string
    {
        return mb_substr($value, 0, $length);
    }
}
