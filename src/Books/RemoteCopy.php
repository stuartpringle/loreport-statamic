<?php

namespace LorePort\Statamic\Books;

use Illuminate\Support\Facades\Cache;
use LorePort\Statamic\Client;

/**
 * A copy of something LorePort changes without a webhook (writing progress,
 * the press kit), kept in a file beside the books so readers' pages never
 * call LorePort. The scheduler refreshes it (loreport:progress), so pages
 * cached by Statamic's static cache are cleared when it changes; on sites
 * without the scheduler a stale copy is refreshed after the page has been
 * sent. While LorePort can't be reached the last good copy stays, and a
 * failed refresh isn't tried again for five minutes.
 *
 * A copy made with another key or for another pen name is never shown.
 */
abstract class RemoteCopy
{
    private ?array $read = null;

    private bool $deferred = false;

    public function __construct(protected Client $client, protected Books $books)
    {
    }

    /** The file under storage/app/loreport. */
    abstract protected static function file(): string;

    /** Seconds before the copy is refreshed. */
    abstract public function maxAge(): int;

    /**
     * Asks LorePort.
     *
     * @return array{0: array|null, 1: string} the cleaned data (null if LorePort didn't answer), and why not
     */
    abstract protected function fetch(): array;

    /** What there is before anything has been fetched. */
    abstract protected function nothing(): array;

    public static function path(): string
    {
        return Books::dir().'/'.static::file();
    }

    private function failedKey(): string
    {
        return 'loreport.'.static::file().'.failed';
    }

    /** The copy, if it was made with this key for this pen name: data and at. */
    private function copy(): ?array
    {
        if ($this->read === null) {
            $read = is_file(static::path()) ? json_decode((string) file_get_contents(static::path()), true) : null;
            $this->read = is_array($read) ? $read : [];
        }
        $copy = $this->read;
        if (! is_array($copy['data'] ?? null) || ($copy['for'] ?? null) !== $this->owner()) {
            return null;
        }

        return ['data' => $copy['data'], 'at' => (int) ($copy['at'] ?? 0)];
    }

    /** Whose copy it is: the pen name and a fingerprint of the key (never the key itself). */
    private function owner(): string
    {
        return $this->books->penName().'|'.substr(hash('sha256', $this->client->key()), 0, 16);
    }

    /**
     * The data to show: the copy, refreshed when stale. On readers' pages the
     * refresh happens after the page has been sent; in the control panel and
     * the console, straight away.
     */
    protected function current(): array
    {
        if (! $this->books->enabled() || ! $this->client->configured()) {
            return $this->nothing();
        }
        $copy = $this->copy();
        $stale = $copy === null || $copy['at'] < now()->getTimestamp() - $this->maxAge();
        if (! $stale || Cache::has($this->failedKey())) {
            return $copy['data'] ?? $this->nothing();
        }
        if (self::forReader()) {
            if (! $this->deferred) {
                $this->deferred = true;
                app()->terminating(fn () => $this->refresh());
            }

            return $copy['data'] ?? $this->nothing();
        }
        $this->refresh();

        return $this->copy()['data'] ?? $this->nothing();
    }

    /**
     * Asks LorePort and keeps the answer. When it differs from the copy,
     * Statamic's static cache is cleared (and BooksChanged sent), so cached
     * pages show the new numbers.
     */
    public function refresh(): bool
    {
        [$data, $error] = $this->fetch();
        if ($data === null) {
            Cache::put($this->failedKey(), $error !== '' ? $error : __('LorePort couldn\'t be reached.'), now()->addMinutes(5));

            return false;
        }
        $before = $this->copy()['data'] ?? $this->nothing();
        if (! is_dir(Books::dir())) {
            mkdir(Books::dir(), 0775, true);
        }
        $tmp = static::path().'.'.bin2hex(random_bytes(4));
        file_put_contents($tmp, json_encode(['data' => $data, 'at' => now()->getTimestamp(), 'for' => $this->owner()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        @chmod($tmp, 0664);
        rename($tmp, static::path());
        $this->read = null;
        Cache::forget($this->failedKey());
        if ($before !== $data) {
            self::changed();
        }

        return true;
    }

    /** Refreshes when the copy is older than this (the scheduler's check). */
    public function refreshIfOlder(int $seconds): ?bool
    {
        $copy = $this->copy();

        return $copy === null || $copy['at'] < now()->getTimestamp() - $seconds ? $this->refresh() : null;
    }

    /** For the control panel: when it was last copied, and the last failure (for five minutes). */
    public function state(): array
    {
        $error = Cache::get($this->failedKey());

        return ['at' => $this->copy()['at'] ?? 0, 'error' => is_string($error) ? $error : ''];
    }

    public function forget(): void
    {
        @unlink(static::path());
        Cache::forget($this->failedKey());
        $this->read = null;
    }

    /** A page for readers (not the control panel or the console). */
    private static function forReader(): bool
    {
        $cp = trim((string) config('statamic.cp.route', 'cp'), '/');

        return ! app()->runningInConsole() && ! request()->is($cp, $cp.'/*');
    }

    private static function changed(): void
    {
        if (config('statamic.static_caching.strategy') && class_exists(\Statamic\StaticCaching\Cacher::class)) {
            try {
                app(\Statamic\StaticCaching\Cacher::class)->flush();
            } catch (\Throwable $e) {
                report($e);
            }
        }
        event(new BooksChanged);
    }

    /** Why a request failed, in the author's words. */
    protected static function error(array $response): string
    {
        if ($response['status'] === 200) {
            return __('LorePort\'s answer wasn\'t readable. Nothing was changed; the next check tries again.');
        }

        return $response['status'] === 403 && ($response['body']['error']['code'] ?? '') === 'missing_permission'
            ? __('The API key needs the "Read books" permission (books:read). Make a new key in LorePort with it.')
            : (string) $response['error'];
    }

    /** One line of plain text. */
    protected static function text(mixed $value, int $length = 500): string
    {
        $value = is_scalar($value) ? (string) $value : '';

        return mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? ''), 0, $length);
    }

    /** Plain text that keeps its line breaks. */
    protected static function paragraphs(mixed $value): string
    {
        $value = is_scalar($value) ? strip_tags((string) $value) : '';

        return mb_substr(trim(str_replace("\r\n", "\n", $value)), 0, 20000);
    }

    /** An https address, else ''. */
    protected static function url(mixed $value): string
    {
        $value = is_string($value) ? trim($value) : '';

        return str_starts_with($value, 'https://') && filter_var($value, FILTER_VALIDATE_URL) && ! preg_match('/["\'<>\s]/', $value) ? mb_substr($value, 0, 2000) : '';
    }

    protected static function percent(mixed $value): ?int
    {
        return is_numeric($value) ? max(0, min(100, (int) $value)) : null;
    }
}
