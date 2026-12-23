<?php

namespace LorePort\Statamic\Listeners;

use LorePort\Statamic\Books\Books;
use LorePort\Statamic\Books\BookSync;
use LorePort\Statamic\Books\BookWebhook;
use LorePort\Statamic\Settings;
use Statamic\Events\AddonSettingsSaved;

/**
 * Books turned on, off, or another pen name chosen in the addon's settings:
 * registers or removes LorePort's webhook and fills or empties the copy, after
 * the page has been sent so saving the settings never waits on LorePort.
 */
class BooksSettingsChanged
{
    public function handle(AddonSettingsSaved $event): void
    {
        if ($event->settings->addon()->package() !== Settings::PACKAGE) {
            return;
        }
        $on = (bool) $event->settings->get('books_enabled', false);
        $penName = Settings::listId($event->settings->get('books_pen_name'));
        $books = app(Books::class);
        $had = $books->data()['state']['pen_name'] ?? null;
        $webhook = app(BookWebhook::class);

        if (! $on) {
            if ($webhook->stored()['id'] !== '' || is_file(Books::path())) {
                app()->terminating(function () use ($webhook, $books) {
                    $webhook->unregister();
                    $books->clear();
                });
            }

            return;
        }
        if ($had === $penName && $webhook->registered()) {
            return;
        }
        app()->terminating(function () use ($webhook) {
            $webhook->register();
            app(BookSync::class)->sync();
        });
    }
}
