<?php

namespace LorePort\Statamic;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * A small client for LorePort's API, version 1 (https://loreport.ca/docs/api).
 * Every call is made from the server with the site's API key; the key never
 * reaches a browser.
 *
 * Plain Laravel, no Statamic: LorePort's own author sites reuse it.
 */
class Client
{
    public const VERSION = '0.4.0';

    private const LISTS_CACHE = 'loreport.lists';

    public function __construct(
        private ?string $key = null,
        private ?string $baseUrl = null,
    ) {
    }

    public function key(): string
    {
        // .env first, then a key connected in the control panel.
        return trim((string) ($this->key ?? (config('loreport.api_key') ?: Connection::storedKey())));
    }

    public function baseUrl(): string
    {
        return rtrim((string) ($this->baseUrl ?? config('loreport.api_url', 'https://loreport.ca')), '/');
    }

    public function configured(): bool
    {
        return $this->key() !== '';
    }

    /**
     * Calls the API.
     *
     * @return array{status: int, body: array, error: string|null} status 0 means LorePort couldn't be reached.
     */
    public function request(string $method, string $path, ?array $body = null, ?int $timeout = null): array
    {
        if (! $this->configured()) {
            return ['status' => 0, 'body' => [], 'error' => 'No LorePort API key is set (LOREPORT_API_KEY in .env).'];
        }

        try {
            $request = Http::withToken($this->key())
                ->acceptJson()
                ->withUserAgent('LorePort-Statamic/'.self::VERSION.'; '.(config('app.url') ?: url('/')))
                ->timeout($timeout ?? (int) config('loreport.timeout', 8))
                ->withoutRedirecting();

            $response = $body === null
                ? $request->send($method, $this->baseUrl().'/api/v1/'.ltrim($path, '/'))
                : $request->asJson()->send($method, $this->baseUrl().'/api/v1/'.ltrim($path, '/'), ['json' => $body]);
        } catch (ConnectionException $e) {
            return ['status' => 0, 'body' => [], 'error' => $e->getMessage()];
        }

        $decoded = $response->json();
        $decoded = is_array($decoded) ? $decoded : [];
        $status = $response->status();

        return [
            'status' => $status,
            'body' => $decoded,
            'error' => $status >= 400 ? (string) ($decoded['error']['message'] ?? "HTTP {$status}") : null,
        ];
    }

    /**
     * The account's lists. The last lists LorePort sent are kept (and used
     * while it can't be reached) and refreshed after ten minutes: on readers'
     * pages after the page has been sent, so a reader never waits; in the
     * control panel straight away. A failed refresh isn't tried again for
     * five minutes.
     *
     * @return list<array{id: string, name: string, double_opt_in?: bool, consent_text?: string|null}>
     */
    public function lists(bool $fresh = false): array
    {
        $cached = Cache::get(self::LISTS_CACHE);
        $cached = is_array($cached) ? $cached : null;
        if (! $this->configured()) {
            return $cached ?? [];
        }
        if (! $fresh && $cached !== null && Cache::has(self::LISTS_CACHE.'.fresh')) {
            return $cached;
        }
        if (! $fresh && Cache::has(self::LISTS_CACHE.'.failed')) {
            return $cached ?? [];
        }
        $reader = ! $fresh && ! app()->runningInConsole() && ! self::inControlPanel();
        if ($reader && $cached !== null) {
            static $deferred = false;
            if (! $deferred) {
                $deferred = true;
                app()->terminating(fn () => $this->lists(true));
            }

            return $cached;
        }

        $response = $this->request('GET', 'lists', null, $reader ? 3 : null);
        if ($response['status'] !== 200) {
            Cache::put(self::LISTS_CACHE.'.failed', true, now()->addMinutes(5));

            return $cached ?? [];
        }
        Cache::forget(self::LISTS_CACHE.'.failed');

        $lists = array_values(array_filter((array) ($response['body']['data'] ?? []), fn ($list) => is_array($list) && isset($list['id'])));
        Cache::forever(self::LISTS_CACHE, $lists);
        Cache::put(self::LISTS_CACHE.'.fresh', true, now()->addMinutes(10));

        return $lists;
    }

    public function findList(string $id): ?array
    {
        foreach ($this->lists() as $list) {
            if (($list['id'] ?? null) === $id) {
                return $list;
            }
        }

        return null;
    }

    /**
     * The account's pen names (for the Books settings), kept for ten minutes.
     * Needs lists:read; without it the list is empty and Books shows every pen name.
     *
     * @return list<array{id: string, name: string}>
     */
    public function penNames(): array
    {
        if (! $this->configured()) {
            return [];
        }
        $cached = Cache::get('loreport.pen_names');
        if (is_array($cached)) {
            return $cached;
        }
        $response = $this->request('GET', 'pen-names', null, 5);
        $names = [];
        foreach ((array) ($response['status'] === 200 ? ($response['body']['data'] ?? []) : []) as $pen) {
            if (is_array($pen) && is_string($pen['id'] ?? null)) {
                $names[] = ['id' => $pen['id'], 'name' => (string) ($pen['name'] ?? $pen['id'])];
            }
        }
        Cache::put('loreport.pen_names', $names, now()->addMinutes($response['status'] === 200 ? 10 : 1));

        return $names;
    }

    public function forgetLists(): void
    {
        Cache::forget('loreport.pen_names');
        Cache::forget(self::LISTS_CACHE);
        Cache::forget(self::LISTS_CACHE.'.fresh');
        Cache::forget(self::LISTS_CACHE.'.failed');
    }

    private static function inControlPanel(): bool
    {
        $cp = trim((string) config('statamic.cp.route', 'cp'), '/');

        return request()->is($cp, $cp.'/*');
    }

    /** The version in asset URLs: changes whenever the file does, so browsers' year-long caches never serve an old copy. */
    public static function assetVersion(string $file): string
    {
        $path = __DIR__.'/../resources/dist/'.$file;

        return is_file($path) ? substr((string) md5_file($path), 0, 10) : self::VERSION;
    }
}
