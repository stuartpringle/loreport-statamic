<?php

namespace LorePort\Statamic\Widgets;

use LorePort\Statamic\Client;
use LorePort\Statamic\Stats;
use Statamic\Facades\User;
use Statamic\Widgets\Widget;

/**
 * Dashboard widget: list totals and the newest subscribers. Add it in
 * config/statamic/cp.php:  'widgets' => [['type' => 'loreport', 'width' => 50]]
 * Options: 'count' (subscribers shown, default 8).
 */
class LorePortWidget extends Widget
{
    protected static $handle = 'loreport';

    public function html()
    {
        if (! User::current()?->can('view loreport')) {
            return '';
        }

        $stats = app(Stats::class);
        $count = in_array((int) $this->config('count', 8), [5, 8, 10], true) ? (int) $this->config('count', 8) : 8;

        return view('loreport::widget', [
            'configured' => app(Client::class)->configured(),
            'overview' => $stats->overview(),
            'recent' => $stats->recentSubscribers($count),
            'pageUrl' => cp_route('loreport.embedded', 'subscribers'),
            'subscribersUrl' => cp_route('loreport.embedded', 'subscribers'),
        ]);
    }
}
