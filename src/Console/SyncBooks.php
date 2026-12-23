<?php

namespace LorePort\Statamic\Console;

use Illuminate\Console\Command;
use LorePort\Statamic\Books\Books;
use LorePort\Statamic\Books\BookSync;
use LorePort\Statamic\Books\BookWebhook;

/**
 * Copies the author's books and series from LorePort (Books module). Scheduled
 * every three hours as a backup for missed webhooks; also safe to run by hand.
 */
class SyncBooks extends Command
{
    protected $signature = 'loreport:books';

    protected $description = 'Copy your books and series from LorePort (when Books is turned on in the LorePort settings)';

    public function handle(Books $books, BookSync $sync, BookWebhook $webhook): int
    {
        if (! $books->enabled()) {
            $this->line('Books is turned off in the LorePort settings: nothing to do.');

            return self::SUCCESS;
        }
        // Registered here too, so a site that lost its secret (or changed its address) recovers on its own.
        if (! $webhook->registered()) {
            $webhook->register();
        }
        $result = $sync->sync();
        if (! $result['ok']) {
            $this->error('Couldn\'t sync the books: '.$result['error']);

            return self::FAILURE;
        }
        $this->info("Synced {$result['books']} books and {$result['series']} series from LorePort.".($result['covers_waiting'] ? " {$result['covers_waiting']} covers are copied on the next run." : ''));

        return self::SUCCESS;
    }
}
