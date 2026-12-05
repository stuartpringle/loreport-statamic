<?php

namespace LorePort\Statamic;

use Illuminate\Support\Facades\Cache;

/**
 * Figures from LorePort for the Settings page and the dashboard widget,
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

        // Kept as ['rows' => ...] so "no permission" or "LorePort is down" is remembered too:
        // a null from the cache would mean asking LorePort again on every dashboard view.
        return Cache::remember(self::RECENT_CACHE.'.'.$count, now()->addMinutes(5), function () use ($count) {
            $response = $this->client->request('GET', 'subscribers?sort=joined&dir=desc&per_page='.$count);
            if ($response['status'] !== 200) {
                return ['rows' => null];
            }
            $names = array_column($this->client->lists(), 'name', 'id');

            return ['rows' => array_map(fn (array $s) => self::summary($s, $names), (array) ($response['body']['data'] ?? []))];
        })['rows'] ?? null;
    }

    private function figures(Client $client): array
    {
        $me = $client->request('GET', 'me');
        if ($me['status'] !== 200) {
            return ['error' => $me['error'] ?? 'LorePort couldn\'t be reached.', 'status' => $me['status']];
        }

        $lists = [];
        foreach ($client->lists(fresh: true) as $list) {
            // GET /lists carries the counts; a LorePort from before that is asked list by list.
            $one = is_array($list['counts'] ?? null)
                ? ['status' => 200, 'body' => ['data' => ['counts' => $list['counts']]]]
                : $client->request('GET', 'lists/'.rawurlencode($list['id']));
            $lists[] = [
                'id' => $list['id'],
                'name' => (string) ($list['name'] ?? ''),
                'color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($list['color'] ?? '')) ? $list['color'] : null,
                'double_opt_in' => (bool) ($list['double_opt_in'] ?? true),
                'counts' => $one['status'] === 200 ? (array) ($one['body']['data']['counts'] ?? []) : null,
            ];
        }

        return [
            'error' => null,
            'account' => (string) ($me['body']['data']['account']['name'] ?? ''),
            'abilities' => array_values(array_filter((array) ($me['body']['data']['key']['abilities'] ?? []), 'is_string')),
            'lists' => $lists,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * A subscriber as one row: their overall status and their lists by name.
     *
     * @param  array<string, string>  $listNames  list ID => name
     */
    public static function summary(array $subscriber, array $listNames = []): array
    {
        $lists = [];
        $statuses = [];
        foreach ((array) ($subscriber['lists'] ?? []) as $membership) {
            $status = (string) ($membership['status'] ?? '');
            $statuses[] = $status;
            $lists[] = [
                'id' => (string) ($membership['list_id'] ?? ''),
                'name' => $listNames[$membership['list_id'] ?? ''] ?? (string) ($membership['list_id'] ?? ''),
                'status' => $status,
            ];
        }

        return [
            'id' => (string) ($subscriber['id'] ?? ''),
            'email' => (string) ($subscriber['email'] ?? ''),
            'name' => isset($subscriber['name']) && $subscriber['name'] !== '' ? (string) $subscriber['name'] : null,
            'status' => in_array('subscribed', $statuses, true) ? 'subscribed' : (in_array('pending', $statuses, true) ? 'pending' : 'unsubscribed'),
            'lists' => $lists,
            'tags' => array_values(array_filter((array) ($subscriber['tags'] ?? []), 'is_string')),
            'opens' => $subscriber['newsletters_opened'] ?? null,
            'clicks' => $subscriber['link_clicks'] ?? null,
            'joined' => $subscriber['created_at'] ?? null,
        ];
    }
}
