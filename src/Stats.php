<?php

namespace LorePort\Statamic;

use Illuminate\Support\Facades\Cache;

/**
 * Figures from LorePort for the control panel page and the dashboard widget,
 * cached for five minutes so neither waits on LorePort every time.
 */
class Stats
{
    private const CACHE = 'loreport.dashboard';

    private const RECENT_CACHE = 'loreport.recent-subscribers';

    public function __construct(private Client $client)
    {
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE);
        foreach ([5, 8, 10] as $count) {
            Cache::forget(self::RECENT_CACHE.'.'.$count);
        }
        $this->client->forgetLists();
    }

    /** Lists with counts, recent newsletters with results, usage; or ['error' => ...]. */
    public function overview(): ?array
    {
        if (! $this->client->configured()) {
            return null;
        }

        return Cache::remember(self::CACHE, now()->addMinutes(5), fn () => $this->figures($this->client));
    }

    /**
     * The newest subscribers (needs "subscribers:read"); null without that permission.
     *
     * @return list<array{id: string, email: string, name: string|null, status: string, lists: list<string>, joined: string|null}>|null
     */
    public function recentSubscribers(int $count = 8): ?array
    {
        if (! $this->client->configured()) {
            return null;
        }

        return Cache::remember(self::RECENT_CACHE.'.'.$count, now()->addMinutes(5), function () use ($count) {
            $response = $this->client->request('GET', 'subscribers?sort=joined&dir=desc&per_page='.$count);
            if ($response['status'] !== 200) {
                return null;
            }
            $names = array_column($this->client->lists(), 'name', 'id');

            return array_map(fn (array $s) => Subscribers::summary($s, $names), (array) ($response['body']['data'] ?? []));
        });
    }

    private function figures(Client $client): array
    {
        $me = $client->request('GET', 'me');
        if ($me['status'] !== 200) {
            return ['error' => $me['error'] ?? 'LorePort couldn\'t be reached.', 'status' => $me['status']];
        }

        $lists = [];
        foreach ($client->lists(fresh: true) as $list) {
            $one = $client->request('GET', 'lists/'.rawurlencode($list['id']));
            $lists[] = [
                'id' => $list['id'],
                'name' => (string) ($list['name'] ?? ''),
                'color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($list['color'] ?? '')) ? $list['color'] : null,
                'double_opt_in' => (bool) ($list['double_opt_in'] ?? true),
                'counts' => $one['status'] === 200 ? (array) ($one['body']['data']['counts'] ?? []) : null,
            ];
        }

        $names = array_column($lists, 'name', 'id');
        $newsletters = null;
        $response = $client->request('GET', 'newsletters?per_page=5');
        if ($response['status'] === 200) {
            $newsletters = [];
            foreach (array_slice((array) ($response['body']['data'] ?? []), 0, 5) as $newsletter) {
                $stats = null;
                if (($newsletter['status'] ?? '') === 'sent') {
                    $one = $client->request('GET', 'newsletters/'.rawurlencode((string) $newsletter['id']));
                    $stats = $one['status'] === 200 ? (array) ($one['body']['data']['stats'] ?? []) : null;
                }
                $newsletters[] = [
                    'subject' => (string) ($newsletter['subject'] ?? ''),
                    'status' => (string) ($newsletter['status'] ?? ''),
                    'list' => $names[$newsletter['list_id'] ?? ''] ?? null,
                    'date' => $newsletter['finished_at'] ?? $newsletter['scheduled_at'] ?? $newsletter['created_at'] ?? null,
                    'stats' => $stats,
                ];
            }
        }

        $usage = $client->request('GET', 'usage');

        return [
            'error' => null,
            'account' => (string) ($me['body']['data']['account']['name'] ?? ''),
            'abilities' => array_values(array_filter((array) ($me['body']['data']['key']['abilities'] ?? []), 'is_string')),
            'lists' => $lists,
            'newsletters' => $newsletters,
            'usage' => $usage['status'] === 200 ? (array) ($usage['body']['data'] ?? []) : null,
            'checked_at' => now()->toIso8601String(),
        ];
    }
}
