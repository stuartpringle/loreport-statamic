<?php

namespace LorePort\Statamic\Console;

use Illuminate\Console\Command;
use LorePort\Statamic\Imports\FormImport;

/**
 * Sends a Statamic form's past submissions (the people who ticked its box)
 * to LorePort, as "People who sent a form before it was connected" does in
 * the control panel.
 */
class ImportForm extends Command
{
    protected $signature = 'loreport:import-form
        {form : The form\'s handle, as set up in Settings → Statamic forms}
        {--subscribed : Add them as subscribed (ticking the box was enough), not as waiting to confirm}
        {--dry-run : Only count them}';

    protected $description = 'Import the people who ticked a Statamic form\'s newsletter box into its LorePort list';

    public function handle(FormImport $import): int
    {
        $form = (string) $this->argument('form');
        $status = $this->option('subscribed') ? 'subscribed' : 'unconfirmed';
        $rows = $import->rows($form, $status);
        $this->line(count($rows).' '.(count($rows) === 1 ? 'person' : 'people').' ticked the box on "'.$form.'".');
        if ($this->option('dry-run') || $rows === []) {
            return self::SUCCESS;
        }
        $this->line('Consent record: '.$import->consentStatement($form));

        $result = $import->run($form, $status);
        if (! $result['ok']) {
            $this->error((string) $result['error']);

            return self::FAILURE;
        }
        $this->info('Sent '.$result['rows'].' to LorePort (import '.($result['import']['id'] ?? '?').'). Its results are on the list\'s Import page in LorePort.');

        return self::SUCCESS;
    }
}
