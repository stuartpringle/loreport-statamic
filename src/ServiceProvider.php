<?php

namespace LorePort\Statamic;

use Illuminate\Console\Scheduling\Schedule;
use LorePort\Statamic\Console\RetrySignups;
use LorePort\Statamic\Fieldtypes\LorePortList;
use LorePort\Statamic\Listeners\SubscribeFromForm;
use LorePort\Statamic\Signups\FormRenderer;
use LorePort\Statamic\Signups\RetryQueue;
use LorePort\Statamic\Signups\Signups;
use LorePort\Statamic\Tags\LorePort;
use Statamic\Events\SubmissionCreated;
use Statamic\Facades\CP\Nav;
use Statamic\Facades\Permission;
use Statamic\Providers\AddonServiceProvider;

class ServiceProvider extends AddonServiceProvider
{
    // The package is "loreport/statamic"; without this, views would be "statamic::...".
    protected $viewNamespace = 'loreport';

    protected $tags = [LorePort::class];

    protected $fieldtypes = [LorePortList::class];

    protected $commands = [RetrySignups::class];

    protected $listen = [
        SubmissionCreated::class => [SubscribeFromForm::class],
    ];

    protected $routes = [
        'actions' => __DIR__.'/../routes/actions.php',
        'cp' => __DIR__.'/../routes/cp.php',
    ];

    public function register(): void
    {
        parent::register();

        $this->app->singleton(Client::class);
        $this->app->singleton(RetryQueue::class);
        $this->app->singleton(Signups::class);
        // One per request, so each form on a page gets its own number.
        $this->app->scoped(FormRenderer::class);
    }

    public function bootAddon(): void
    {
        Permission::extend(function () {
            Permission::register('view loreport')->label('View LorePort lists and newsletters');
        });

        Nav::extend(function ($nav) {
            $nav->create('LorePort')
                ->section('Tools')
                ->route('loreport.index')
                ->icon('mail')
                ->can('view loreport');
        });
    }

    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('loreport:retry')->everyFiveMinutes()->withoutOverlapping();
    }
}
