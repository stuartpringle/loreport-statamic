<?php

namespace LorePort\Statamic;

use Illuminate\Console\Scheduling\Schedule;
use LorePort\Statamic\Books\Books;
use LorePort\Statamic\Books\BookSync;
use LorePort\Statamic\Books\BookWebhook;
use LorePort\Statamic\Books\PressKit;
use LorePort\Statamic\Books\Progress;
use LorePort\Statamic\Console\ImportForm;
use LorePort\Statamic\Console\RefreshProgress;
use LorePort\Statamic\Console\RetrySignups;
use LorePort\Statamic\Console\SyncBooks;
use LorePort\Statamic\Fieldtypes\LorePortList;
use LorePort\Statamic\Fieldtypes\LorePortPenName;
use LorePort\Statamic\Listeners\BooksSettingsChanged;
use LorePort\Statamic\Listeners\SubscribeFromForm;
use LorePort\Statamic\Signups\FormRenderer;
use LorePort\Statamic\Signups\RetryQueue;
use LorePort\Statamic\Signups\Signups;
use LorePort\Statamic\Tags\LorePort;
use LorePort\Statamic\Widgets\LorePortWidget;
use Statamic\Events\AddonSettingsSaved;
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

    protected $fieldtypes = [LorePortList::class, LorePortPenName::class];

    protected $widgets = [LorePortWidget::class];

    protected $commands = [RetrySignups::class, SyncBooks::class, RefreshProgress::class, ImportForm::class];

    protected $listen = [
        SubmissionCreated::class => [SubscribeFromForm::class],
        AddonSettingsSaved::class => [BooksSettingsChanged::class],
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
        $this->app->scoped(Books::class); // read once per request
        $this->app->bind(BookSync::class);
        $this->app->bind(BookWebhook::class);
        $this->app->scoped(Progress::class);
        $this->app->scoped(PressKit::class);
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
            Permission::register('view loreport')->label('Use LorePort (dashboard, newsletters, subscribers, books)');
        });

        // A LorePort section in the nav, built from LorePort's own menu (Menu),
        // so new LorePort pages appear without an addon update.
        Nav::extend(fn ($nav) => app(Menu::class)->addToNav($nav));
    }

    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('loreport:retry')->everyFiveMinutes()->withoutOverlapping();
        // A backup for missed webhooks; does nothing while Books is off.
        $schedule->command('loreport:books')->cron('17 */3 * * *')->withoutOverlapping();
        // Writing progress and the press kit change without a webhook: hourly, so cached pages catch up.
        $schedule->command('loreport:progress')->cron('47 * * * *')->withoutOverlapping();
    }
}
