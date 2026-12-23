<?php

namespace LorePort\Statamic\Books;

/**
 * The press kit: the pen name's bios, photos, books and contact for podcast
 * hosts, festivals and the press, as the author keeps it in LorePort (GET
 * /press-kits). Kits change without a webhook, so the copy is refreshed every
 * three hours. Part of the Books module: nothing shows while it's off.
 */
class PressKit extends RemoteCopy
{
    public const MAX_AGE = 3 * 3600;

    protected static function file(): string
    {
        return 'press-kit.json';
    }

    public function maxAge(): int
    {
        return self::MAX_AGE;
    }

    protected function nothing(): array
    {
        return ['kit' => null];
    }

    /** The kit (see clean()), or null when the pen name has none. */
    public function kit(): ?array
    {
        $kit = $this->current()['kit'];

        return is_array($kit) ? $kit : null;
    }

    /** The Books module's pen name's kit, or the first with no pen name chosen. */
    protected function fetch(): array
    {
        $penName = $this->books->penName();
        $response = $this->client->request('GET', 'press-kits'.($penName !== '' ? '?pen_name='.rawurlencode($penName) : ''), null, 8);
        if ($response['status'] !== 200 || ! is_array($response['body']['data'] ?? null)) {
            return [null, self::error($response)];
        }
        $first = $response['body']['data'][0] ?? null;

        return [['kit' => is_array($first) ? self::clean($first) : null], ''];
    }

    /** Keeps the fields the view uses, as plain text and lists; formatted blurbs filtered like the books'. */
    public static function clean(array $kit): array
    {
        $lines = fn (mixed $value) => array_values(array_filter(array_map(fn ($v) => self::text($v, 1000), array_slice(is_array($value) ? $value : [], 0, 50)), fn ($v) => $v !== ''));
        $bios = [];
        foreach (['line', 'short', 'long'] as $length) {
            $bio = self::paragraphs($kit['bios'][$length] ?? '');
            if ($bio !== '') {
                $bios[$length] = $bio;
            }
        }
        $photos = [];
        foreach (array_slice((array) ($kit['photos'] ?? []), 0, 30) as $photo) {
            $url = is_array($photo) ? self::url($photo['url'] ?? '') : '';
            if ($url !== '') {
                $photos[] = ['url' => $url, 'credit' => self::text($photo['credit'] ?? '')];
            }
        }
        $books = [];
        foreach (array_slice((array) ($kit['books'] ?? []), 0, 30) as $book) {
            if (! is_array($book) || self::text($book['title'] ?? '') === '') {
                continue;
            }
            $praise = [];
            foreach ((array) ($book['praise'] ?? []) as $quote) {
                if (is_array($quote) && self::paragraphs($quote['quote'] ?? '') !== '') {
                    $praise[] = ['quote' => self::paragraphs($quote['quote']), 'by' => self::text($quote['by'] ?? '')];
                }
            }
            $isbns = [];
            foreach ((array) ($book['isbns'] ?? []) as $isbn) {
                if (is_array($isbn) && self::text($isbn['isbn'] ?? '') !== '') {
                    $isbns[] = trim(self::text($isbn['label'] ?? '').' '.self::text($isbn['isbn']));
                }
            }
            $books[] = [
                'title' => self::text($book['title']),
                'series' => self::text($book['series'] ?? ''),
                'release_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($book['release_date'] ?? '')) ? (string) $book['release_date'] : '',
                'pitch' => self::paragraphs($book['pitch'] ?? ''),
                'blurb_html' => Html::clean($book['blurb_html'] ?? '') ?: self::html(self::paragraphs($book['blurb'] ?? '')),
                'comps' => self::text($book['comps'] ?? ''),
                'content_notes' => self::text($book['content_notes'] ?? ''),
                'cover_url' => self::url($book['cover_url'] ?? ''),
                'isbns' => $isbns,
                'praise' => array_slice($praise, 0, 3),
                'url' => self::url($book['url'] ?? ''),
            ];
        }
        $email = self::text($kit['contact']['email'] ?? '', 254);
        $pronunciation = self::text($kit['pronunciation'] ?? '');

        return [
            'source' => ($kit['source'] ?? '') === 'own' ? 'own' : 'loreport',
            'url' => self::url($kit['url'] ?? ''),
            'bios' => $bios,
            'facts' => array_values(array_filter([
                $pronunciation !== '' ? __('Say it :pronunciation', ['pronunciation' => $pronunciation]) : '',
                self::text($kit['pronouns'] ?? ''),
                self::text($kit['based_in'] ?? ''),
                self::text($kit['genres'] ?? ''),
            ], fn ($fact) => $fact !== '')),
            'photos' => $photos,
            'books' => $books,
            'topics' => $lines($kit['topics'] ?? []),
            'questions' => $lines($kit['questions'] ?? []),
            'appearances' => $lines($kit['appearances'] ?? []),
            'contact' => filter_var($email, FILTER_VALIDATE_EMAIL) && ! preg_match('/["\'<>&\s]/', $email)
                ? ['label' => self::text($kit['contact']['label'] ?? ''), 'email' => $email]
                : null,
            'numbers' => is_array($kit['numbers'] ?? null) ? [
                'readers' => max(0, (int) ($kit['numbers']['readers'] ?? 0)),
                'open_rate' => isset($kit['numbers']['open_rate']) && is_numeric($kit['numbers']['open_rate']) ? (int) $kit['numbers']['open_rate'] : null,
            ] : null,
            'download_url' => self::url($kit['download_url'] ?? ''),
            'sheet_url' => self::url($kit['sheet_url'] ?? ''),
        ];
    }

    /**
     * An address as HTML character references, so address-collecting bots
     * reading the page's text don't find it (as LorePort's own page does).
     * Safe to print unescaped: every character is a reference.
     */
    public static function obfuscate(string $email): string
    {
        return implode('', array_map(fn ($c) => '&#'.mb_ord($c).';', mb_str_split($email)));
    }

    /** Escaped plain text with its web addresses as links (talking points, "Heard on"). */
    public static function linkify(string $text): string
    {
        return (string) preg_replace_callback(
            // Run on the escaped text: an address ends at a space or an escaped quote or bracket.
            '#https?://(?:(?!&quot;|&\#039;|&lt;|&gt;)\S)+#',
            function (array $m) {
                $url = rtrim($m[0], '.,;:!?)');
                $rest = substr($m[0], strlen($url));

                return '<a href="'.$url.'" rel="noopener">'.$url.'</a>'.$rest;
            },
            e($text),
        );
    }

    private static function html(string $text): string
    {
        return $text === '' ? '' : implode('', array_map(fn ($p) => '<p>'.nl2br(e(trim($p)), false).'</p>', preg_split("/\n\s*\n/", $text)));
    }
}
