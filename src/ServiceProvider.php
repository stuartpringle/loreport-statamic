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
use LorePort\Statamic\Widgets\LorePortWidget;
use Statamic\Events\SubmissionCreated;
use Statamic\Facades\CP\Nav;
use Statamic\Facades\Permission;
use Statamic\Providers\AddonServiceProvider;

class ServiceProvider extends AddonServiceProvider
{
    // The package is "loreport/statamic"; without this, views would be "statamic::...".
    protected $viewNamespace = 'loreport';

    // The same for fieldsets: "loreport::signup_form" for Bard and Replicator sets.
    protected $fieldsetNamespace = 'loreport';

    protected $tags = [LorePort::class];

    protected $fieldtypes = [LorePortList::class];

    protected $widgets = [LorePortWidget::class];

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
        $this->app->singleton(Stats::class);
        // One per request, so each form on a page gets its own number.
        $this->app->scoped(FormRenderer::class);
    }

    public function bootAddon(): void
    {
        // Readers' text in other languages (lang/fr.json). A site's own
        // lang/{locale}.json loads after these, so it can change any of them.
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');

        Permission::extend(function () {
            // The LorePort pages act in LorePort as the person who made the API key.
            Permission::register('view loreport')->label('Use LorePort (subscribers, lists, newsletters)');
        });

        Nav::extend(function ($nav) {
            $nav->create('LorePort')
                ->section('Tools')
                ->route('loreport.embedded', 'subscribers')
                ->icon('mail')
                ->can('view loreport')
                ->children([
                    'Subscribers' => cp_route('loreport.embedded', 'subscribers'),
                    'Lists' => cp_route('loreport.embedded', 'lists'),
                    'Newsletters' => cp_route('loreport.embedded', 'newsletters'),
                    'Settings' => cp_route('loreport.index'),
                ]);
        });
    }

    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('loreport:retry')->everyFiveMinutes()->withoutOverlapping();
    }
}
