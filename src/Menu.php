<?php

namespace LorePort\Statamic;

use Illuminate\Support\Facades\Cache;

/**
 * The LorePort pages in the control panel, from LorePort itself
 * (GET /embed-menu), so a new LorePort page shows up without an addon update:
 * Dashboard, Newsletters, Subscribers, Books and their sub-pages. Cached for a
 * day; until the site is connected, or when LorePort can't be reached
 * (retried after five minutes), a built-in copy of the same menu is used.
 * LorePort's own Settings pages stay in LorePort.
 */
class Menu
{
    public const CACHE = 'loreport.menu';

    public function __construct(private Client $client) {}

    /** @return list<array{key: string, label: string, path: string, children: list<array{key: string, label: string, path: string}>}> */
    public function items(): array
    {
        if (! $this->client->configured()) {
            return self::fallback();
        }
        $cached = Cache::get(self::CACHE);
        if (is_array($cached)) {
            return $cached;
        }

        // A short wait: this runs while the control panel's nav is built.
        $response = $this->client->request('GET', 'embed-menu', null, 3);
        $items = $response['status'] === 200 ? self::clean((array) ($response['body']['data'] ?? [])) : [];
        if ($items === []) {
            Cache::put(self::CACHE, self::fallback(), now()->addMinutes(5));

            return self::fallback();
        }
        Cache::put(self::CACHE, $items, now()->addDay());

        return $items;
    }

    /** The control panel's LorePort section: LorePort's pages, then the addon's Settings. */
    public function addToNav($nav): void
    {
        $icons = ['dashboard' => 'dashboard', 'newsletters' => 'mail', 'subscribers' => 'users', 'books' => 'content-book-open'];
        foreach ($this->items() as $item) {
            $entry = $nav->create($item['label'])
                ->section('LorePort')
                ->url(cp_route('loreport.embedded', $item['key']))
                ->icon($icons[$item['key']] ?? 'mail')
                ->can('view loreport');
            if ($item['children'] !== []) {
                $entry->children(collect($item['children'])
                    ->mapWithKeys(fn ($child) => [$child['label'] => cp_route('loreport.embedded', $child['key'])])
                    ->all());
            }
        }
        $nav->create(__('Settings'))
            ->section('LorePort')
            ->route('loreport.index')
            ->icon('cog')
            ->can('view loreport');
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE);
    }

    /** Every page, flattened: key => [label, LorePort path]. */
    public function pages(): array
    {
        $pages = [];
        foreach ($this->items() as $item) {
            $pages[$item['key']] = [$item['label'], $item['path']];
            foreach ($item['children'] as $child) {
                $pages[$child['key']] = [$child['label'], $child['path']];
            }
        }

        return $pages;
    }

    /** First path segments the frame may open (LorePort checks too). */
    public function sections(): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn (array $page) => explode('/', trim($page[1], '/'))[0],
            $this->pages(),
        ))));
    }

    /** A LorePort path the frame may open: within one of the sections. */
    public function allows(string $path): bool
    {
        $sections = implode('|', array_map(fn ($s) => preg_quote($s, '#'), $this->sections()));

        return $sections !== '' && (bool) preg_match('#^/('.$sections.')(/[A-Za-z0-9/_-]*)?(\?[A-Za-z0-9=&%_.+-]*)?$#', $path);
    }

    /** Only well-formed embedded items from LorePort's answer. */
    private static function clean(array $items, bool $children = true): array
    {
        $clean = [];
        foreach ($items as $item) {
            if (! is_array($item) || empty($item['embedded']) || ! is_string($item['key'] ?? null) || ! is_string($item['label'] ?? null)
                || ! is_string($item['path'] ?? null) || ! preg_match('#^[a-z0-9-]+$#', $item['key']) || ! preg_match('#^/[a-z0-9/_-]*$#', $item['path'])
                || in_array($item['key'], ['settings', 'connect', 'disconnect', 'embed-link'], true)) {
                continue;
            }
            $clean[] = [
                'key' => $item['key'],
                'label' => strip_tags($item['label']),
                'path' => $item['path'],
                'children' => $children ? self::clean((array) ($item['children'] ?? []), false) : [],
            ];
        }

        return $clean;
    }

    private static function fallback(): array
    {
        $item = fn (string $key, string $label, string $path, array $children = []) => ['key' => $key, 'label' => __($label), 'path' => $path, 'children' => $children];

        return [
            $item('dashboard', 'Dashboard', '/dashboard'),
            $item('newsletters', 'Newsletters', '/newsletters', [
                $item('polls', 'Surveys & polls', '/newsletters/polls'),
                $item('sections', 'Sections & layouts', '/newsletters/sections'),
                $item('links', 'Link clicks', '/newsletters/links'),
            ]),
            $item('subscribers', 'Subscribers', '/subscribers', [
                $item('lists', 'Lists', '/lists'),
                $item('signup-links', 'Signup links', '/signup-links'),
            ]),
            $item('books', 'Books', '/books'),
        ];
    }
}
