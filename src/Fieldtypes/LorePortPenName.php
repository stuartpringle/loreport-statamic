<?php

namespace LorePort\Statamic\Fieldtypes;

use LorePort\Statamic\Client;

/**
 * "LorePort pen name": one of the account's pen names (Settings → Books, so a
 * site shows only that pen name's books). The value saved is its ID.
 */
class LorePortPenName extends LorePortList
{
    protected static $handle = 'loreport_pen_name';

    protected static $title = 'LorePort pen name';

    protected $icon = 'user';

    protected $keywords = ['loreport', 'pen name', 'author', 'books'];

    protected $selectable = false;

    protected function getOptions(): array
    {
        return collect(app(Client::class)->penNames())
            ->map(fn (array $pen) => ['value' => (string) $pen['id'], 'label' => (string) ($pen['name'] ?? $pen['id'])])
            ->values()
            ->all();
    }
}
