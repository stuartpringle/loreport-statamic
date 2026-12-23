<?php

namespace LorePort\Statamic\Console;

use Illuminate\Console\Command;
use LorePort\Statamic\Books\Books;
use LorePort\Statamic\Books\PressKit;
use LorePort\Statamic\Books\Progress;

/**
 * Refreshes the copies of the writing progress (every run) and the press kit
 * (when it's nearly three hours old), which LorePort changes without a
 * webhook. Scheduled hourly, so statically cached pages get the new numbers:
 * the static cache is cleared when either changes.
 */
class RefreshProgress extends Command
{
    protected $signature = 'loreport:progress {--force : Refresh the press kit too, however new it is}';

    protected $description = 'Refresh your writing progress and press kit from LorePort (when Books is turned on in the LorePort settings)';

    public function handle(Books $books, Progress $progress, PressKit $kit): int
    {
        if (! $books->enabled()) {
            $this->line('Books is turned off in the LorePort settings: nothing to do.');

            return self::SUCCESS;
        }
        if (! app(\LorePort\Statamic\Client::class)->configured()) {
            $this->line('Not connected to LorePort yet: nothing to do.');

            return self::SUCCESS;
        }
        $ok = $progress->refresh();
        $this->line($ok ? 'Writing progress refreshed.' : 'Couldn\'t refresh the writing progress: '.$progress->state()['error']);
        // Ten minutes' leeway, so an hourly run doesn't just miss the three hours.
        $kitOk = $this->option('force') ? $kit->refresh() : $kit->refreshIfOlder(PressKit::MAX_AGE - 600);
        if ($kitOk !== null) {
            $this->line($kitOk ? 'Press kit refreshed.' : 'Couldn\'t refresh the press kit: '.$kit->state()['error']);
        }

        return $ok && $kitOk !== false ? self::SUCCESS : self::FAILURE;
    }
}
