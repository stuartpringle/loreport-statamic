<?php

namespace LorePort\Statamic\Books;

use LorePort\Statamic\Settings;
use LorePort\Statamic\Signups\FormRenderer;

/**
 * The site's own copy of the author's books and series (D-052 in LorePort's
 * repository): kept in a file under storage/ and its covers beside it, so
 * readers' pages never call LorePort, and the site keeps working while
 * LorePort is slow or down. BookSync fills it; BookWebhook keeps it current.
 *
 * Plain Laravel, no Statamic: LorePort's own author sites can reuse it.
 */
class Books
{
    /** Raised when the copy keeps more, so an older copy is replaced on the next sync. */
    public const SHAPE = 1;

    private ?array $data = null;

    public function enabled(): bool
    {
        return (bool) Settings::get('books_enabled', false);
    }

    /** The pen name whose books this site shows ('' for every pen name). */
    public function penName(): string
    {
        return Settings::listId(Settings::get('books_pen_name'));
    }

    public static function dir(): string
    {
        return storage_path('app/loreport');
    }

    public static function path(): string
    {
        return self::dir().'/books.json';
    }

    public static function coverPath(string $file): string
    {
        return self::dir().'/covers/'.$file;
    }

    /** @return array{shape: int, books: array<string, array>, series: array<string, array>, covers: array<string, string>, state: array} */
    public function data(): array
    {
        if ($this->data !== null) {
            return $this->data;
        }
        $data = is_file(self::path()) ? json_decode((string) file_get_contents(self::path()), true) : null;
        $data = is_array($data) ? $data : [];

        return $this->data = [
            'shape' => (int) ($data['shape'] ?? 0),
            'books' => (array) ($data['books'] ?? []),
            'series' => (array) ($data['series'] ?? []),
            'covers' => (array) ($data['covers'] ?? []), // book id => cover file name
            'state' => (array) ($data['state'] ?? []),
        ];
    }

    /** Saves the copy whole (a new file moved into place, so a reader never sees half of one). */
    public function save(array $data): void
    {
        if (! is_dir(self::dir())) {
            mkdir(self::dir(), 0775, true);
        }
        $data['shape'] = self::SHAPE;
        $tmp = self::path().'.'.bin2hex(random_bytes(4));
        file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        @chmod($tmp, 0664);
        rename($tmp, self::path());
        $this->data = null;
    }

    public function forget(): void
    {
        $this->data = null;
    }

    /** Removes the copy and its covers, and the progress and press kit copies (Books turned off, or Disconnect). */
    public function clear(): void
    {
        foreach (glob(self::dir().'/covers/*') ?: [] as $file) {
            @unlink($file);
        }
        @unlink(self::path());
        // The writing progress and press kit copies go with it.
        @unlink(Progress::path());
        @unlink(PressKit::path());
        $this->data = null;
    }

    /**
     * The books readers may see, in the author's order: series in the
     * author's order, each in reading order, then books outside a series,
     * newest first. Drafts never show.
     *
     * @return list<array>
     */
    public function books(string $series = '', int $limit = 0, array $exclude = []): array
    {
        $data = $this->data();
        $books = array_filter($data['books'], fn (array $b) => $b['status'] === 'ready');
        $ordered = [];
        foreach ($this->seriesList() as $one) {
            foreach ($one['book_ids'] as $id) {
                if (isset($books[$id]) && ! isset($ordered[$id])) {
                    $ordered[$id] = $books[$id];
                }
            }
        }
        $rest = array_diff_key($books, $ordered);
        uasort($rest, fn (array $a, array $b) => [$b['release_date'], $a['title']] <=> [$a['release_date'], $b['title']]);
        $books = array_values($ordered + $rest);

        if ($series !== '') {
            $found = $this->series($series);
            $books = $found ? array_values(array_filter($books, fn (array $b) => in_array($b['id'], $found['book_ids'], true))) : [];
        }
        if ($exclude !== []) {
            $books = array_values(array_filter($books, fn (array $b) => ! in_array($b['id'], $exclude, true) && ! in_array($b['slug'], $exclude, true)));
        }

        return $limit > 0 ? array_slice($books, 0, $limit) : $books;
    }

    /** One book readers may see, by ID or slug. */
    public function book(string $idOrSlug): ?array
    {
        foreach ($this->books() as $book) {
            if ($idOrSlug !== '' && ($book['id'] === $idOrSlug || $book['slug'] === $idOrSlug)) {
                return $book;
            }
        }

        return null;
    }

    /** The pen name's featured book (the author's choice in LorePort), else the newest. */
    public function featured(): ?array
    {
        $books = $this->books();
        foreach ($books as $book) {
            if ($book['featured']) {
                return $book;
            }
        }
        usort($books, fn (array $a, array $b) => $b['release_date'] <=> $a['release_date']);

        return $books[0] ?? null;
    }

    /** @return list<array> Series in the author's order. */
    public function seriesList(): array
    {
        $series = array_values($this->data()['series']);
        usort($series, fn (array $a, array $b) => [$a['position'], $a['name']] <=> [$b['position'], $b['name']]);

        return $series;
    }

    public function series(string $idOrSlug): ?array
    {
        foreach ($this->seriesList() as $one) {
            if ($idOrSlug !== '' && ($one['id'] === $idOrSlug || $one['slug'] === $idOrSlug)) {
                return $one;
            }
        }

        return null;
    }

    /**
     * A book as templates get it: the copy plus its cover's address on this
     * site, buy buttons that count clicks with this site as the source, and
     * whether it's still to come.
     */
    public function present(array $book): array
    {
        $file = $this->data()['covers'][$book['id']] ?? null;
        $book['cover_url'] = $file && is_file(self::coverPath($file)) ? FormRenderer::actionUrl('covers/'.$file) : $book['cover']['url'];
        $book['cover_width'] = $book['cover']['width'];
        $book['cover_height'] = $book['cover']['height'];
        $book['buttons'] = $this->buttons($book['retailer_links']);
        $book['upcoming'] = $book['release_date'] !== '' && $book['release_date'] > now()->toDateString();
        $book['has_mood_boards'] = $book['mood_boards'] !== [];
        $book['series_line'] = $book['series_name'] === '' ? '' : ($book['series_number'] !== '' ? __('Book :number of :series', ['number' => $book['series_number'], 'series' => $book['series_name']]) : $book['series_name']);
        // What a card shows: the author's card words, else the blurb.
        $book['card_html'] = $book['card_blurb_html'] ?: ($book['card_blurb'] !== '' ? self::paragraphs($book['card_blurb']) : ($book['blurb_html'] ?: self::paragraphs($book['blurb'])));
        $book['about_html'] = $book['blurb_html'] ?: self::paragraphs($book['blurb']);

        return $book;
    }

    public function presentSeries(array $series): array
    {
        $books = array_values(array_filter(array_map(fn ($id) => $this->data()['books'][$id] ?? null, $series['book_ids']), fn ($b) => $b && $b['status'] === 'ready'));
        $series['books'] = array_map(fn ($b) => $this->present($b) + ['start_here' => $b['id'] === $series['start_book_id']], $books);
        $series['buttons'] = $this->buttons($series['retailer_links']);
        $series['description_html'] = $series['description_html'] ?: self::paragraphs($series['description']);
        $series['has_mood_boards'] = $series['mood_boards'] !== [];

        return $series;
    }

    /**
     * Buy buttons in the author's order: their own text or one made from the
     * store and format, through LorePort's click counter with this site as the source.
     *
     * @return list<array{label: string, url: string, retailer: string}>
     */
    public function buttons(array $links): array
    {
        $host = (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: request()->getHost());

        return array_map(fn (array $link) => [
            'label' => $link['custom_label'] ?: ($link['default_label'] ?: $link['label']),
            'url' => $link['go_url'] !== '' && $link['go_url'] !== $link['url'] ? $link['go_url'].(str_contains($link['go_url'], '?') ? '&' : '?').'src='.rawurlencode($host) : $link['url'],
            'retailer' => $link['retailer'],
        ], $links);
    }

    /** The last sync, for the control panel. */
    public function state(): array
    {
        $state = $this->data()['state'];

        return [
            'checked_at' => (int) ($state['checked_at'] ?? 0),
            'synced_at' => (int) ($state['synced_at'] ?? 0),
            'books' => count($this->data()['books']),
            'series' => count($this->data()['series']),
            'error' => (string) ($state['error'] ?? ''),
        ];
    }

    private static function paragraphs(string $text): string
    {
        $text = trim($text);

        return $text === '' ? '' : implode('', array_map(fn ($p) => '<p>'.nl2br(e(trim($p)), false).'</p>', preg_split("/\n\s*\n/", $text)));
    }
}
