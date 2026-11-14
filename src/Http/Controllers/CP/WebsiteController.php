<?php

namespace LorePort\Statamic\Http\Controllers\CP;

use LorePort\Statamic\Client;
use LorePort\Statamic\Settings;
use LorePort\Statamic\Signups\RetryQueue;
use LorePort\Statamic\Stats;
use Statamic\Facades\Addon;
use Statamic\Facades\User;
use Statamic\Http\Controllers\CP\CpController;

/**
 * LorePort → Website: whether the connection works, how to add forms and the
 * popup, and each list's ID. Subscribers, Lists and Newsletters are LorePort's
 * own pages (EmbedController).
 */
class WebsiteController extends CpController
{
    public function index(Client $client, RetryQueue $queue)
    {
        abort_unless(User::current()?->can('view loreport'), 403);

        $stats = app(Stats::class);
        if (request()->boolean('refresh')) {
            $stats->forget();
        }
        $addon = Addon::get(Settings::PACKAGE);

        return view('loreport::cp.website', [
            'title' => __('LorePort on your website'),
            'configured' => $client->configured(),
            'data' => $stats->overview(),
            'waiting' => $queue->count(),
            'settingsUrl' => $addon?->settingsUrl(),
            'canEditSettings' => $addon && User::current()?->can('edit '.Settings::PACKAGE.' settings'),
            'loreportUrl' => $client->baseUrl(),
            'siteUrl' => url('/'),
            'defaultList' => Settings::defaultList(),
        ]);
    }
}
