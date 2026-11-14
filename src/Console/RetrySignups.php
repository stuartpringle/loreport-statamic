<?php

namespace LorePort\Statamic\Console;

use Illuminate\Console\Command;
use LorePort\Statamic\Signups\Signups;

/**
 * Sends signups that couldn't reach LorePort when they came in. Scheduled
 * every five minutes; also safe to run by hand.
 */
class RetrySignups extends Command
{
    protected $signature = 'loreport:retry';

    protected $description = 'Send LorePort signups that are waiting because LorePort couldn\'t be reached';

    public function handle(Signups $signups): int
    {
        $result = $signups->retryWaiting();
        $this->info("Sent {$result['sent']}, still waiting {$result['waiting']}, given up {$result['dropped']}.");

        return self::SUCCESS;
    }
}
