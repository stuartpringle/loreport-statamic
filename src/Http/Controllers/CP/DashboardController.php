<?php

namespace LorePort\Statamic\Http\Controllers\CP;

use LorePort\Statamic\Client;
use LorePort\Statamic\Settings;
use LorePort\Statamic\Stats;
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
    public function index(Client $client, RetryQueue $queue)
    {
        abort_unless(User::current()?->can('view loreport'), 403);

        $stats = app(Stats::class);
        if (request()->boolean('refresh')) {
            $stats->forget();
        }

        $data = $stats->overview();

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
}
