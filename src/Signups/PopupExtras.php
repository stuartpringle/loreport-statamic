<?php

namespace LorePort\Statamic\Signups;

use LorePort\Statamic\Books\Books;

/**
 * The popup's extras: the image beside the form, the note under it, and the
 * pages where it never opens on its own.
 */
class PopupExtras
{
    /**
     * The image beside the form: a LorePort book's cover (Books on), else an
     * address or a Statamic asset (an asset field, or "container::path").
     *
     * @return array{url: string, alt: string}|null
     */
    public static function image(mixed $image, string $book = '', string $alt = ''): ?array
    {
        $book = trim($book);
        if ($book !== '' && class_exists(Books::class)) {
            $books = app(Books::class);
            if ($books->enabled() && ($found = $books->book($book)) !== null) {
                $found = $books->present($found);
                if (($found['cover_url'] ?? '') !== '') {
                    return ['url' => (string) $found['cover_url'], 'alt' => $alt !== '' ? $alt : (string) ($found['title'] ?? '')];
                }
            }
        }

        if ($image instanceof \Statamic\Fields\Value) {
            $image = $image->value();
        }
        if ($image instanceof \Illuminate\Support\Collection || is_array($image)) {
            $image = collect($image)->first();
        }
        if (is_string($image) && str_contains($image, '::')) {
            $image = \Statamic\Facades\Asset::find($image) ?? '';
        }
        if (is_object($image) && method_exists($image, 'url')) {
            $alt = $alt !== '' ? $alt : (method_exists($image, 'get') ? (string) ($image->get('alt') ?? '') : '');
            $image = (string) $image->url();
        }

        $url = self::safeUrl(is_string($image) ? $image : '');

        return $url === '' ? null : ['url' => $url, 'alt' => $alt];
    }

    /**
     * The note under the form, escaped, with <em>, <strong> and <br> kept, and
     * {words} linked to the privacy policy (plain words without an address).
     */
    public static function note(string $note, string $privacyUrl = ''): string
    {
        $html = e(trim($note));
        $html = preg_replace('#&lt;(/?)(em|strong|i|b)&gt;#i', '<$1$2>', $html);
        $html = preg_replace('#&lt;br\s*/?&gt;#i', '<br>', $html);
        $url = self::safeUrl($privacyUrl);

        return (string) preg_replace_callback(
            '/\{([^{}]+)\}/',
            fn ($m) => $url !== '' ? '<a href="'.e($url).'" target="_blank" rel="noopener">'.$m[1].'</a>' : $m[1],
            $html,
        );
    }

    /**
     * Whether this page is one where the popup never opens on its own:
     * paths one per line (or comma-separated), "*" matching anything, e.g.
     * "/contact" or "/shop/*".
     */
    public static function skipped(string $path, string $patterns): bool
    {
        $path = '/'.trim($path, '/');
        foreach (preg_split('/[\r\n,]+/', $patterns) ?: [] as $pattern) {
            $pattern = trim($pattern);
            if ($pattern === '') {
                continue;
            }
            $pattern = '/'.trim((string) (parse_url($pattern, PHP_URL_PATH) ?? $pattern), '/');
            $regex = '#^'.str_replace('\*', '.*', preg_quote($pattern, '#')).'$#i';
            if (preg_match($regex, $path)) {
                return true;
            }
        }

        return false;
    }

    /** An http(s) address or a path on this site, else ''. */
    private static function safeUrl(string $url): string
    {
        $url = trim($url);

        return preg_match('#^(https?://|/(?!/))#i', $url) ? $url : '';
    }
}
