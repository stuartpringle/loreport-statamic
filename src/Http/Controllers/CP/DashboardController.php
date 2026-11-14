<?php

namespace LorePort\Statamic\Http\Controllers\CP;

use Illuminate\Support\Facades\Cache;
use LorePort\Statamic\Client;
use LorePort\Statamic\Settings;
use LorePort\Statamic\Signups\RetryQueue;
use Statamic\Facades\Addon;
use Statamic\Facades\User;
use Statamic\Http\Controllers\CP\CpController;

/**
 * Control panel → LorePort: each list's subscribers, recent newsletters and
 * their results, and whether the connection works. Figures are cached for
 * five minutes so the page stays quick.
 */
class DashboardController extends CpController
{
    private const CACHE = 'loreport.dashboard';

    public function index(Client $client, RetryQueue $queue)
    {
        abort_unless(User::current()?->can('view loreport'), 403);

        if (request()->boolean('refresh')) {
            Cache::forget(self::CACHE);
            $client->forgetLists();
        }

        $data = $client->configured()
            ? Cache::remember(self::CACHE, now()->addMinutes(5), fn () => $this->figures($client))
            : null;

        $addon = Addon::get(Settings::PACKAGE);

        return view('loreport::cp.index', [
            'title' => 'LorePort',
            'configured' => $client->configured(),
            'data' => $data,
            'waiting' => $queue->count(),
            'settingsUrl' => $addon?->settingsUrl(),
            'canEditSettings' => $addon && User::current()?->can('edit '.Settings::PACKAGE.' settings'),
            'loreportUrl' => $client->baseUrl(),
            'defaultList' => Settings::defaultList(),
            'formCount' => count(Settings::forms()),
        ]);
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
