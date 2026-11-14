<?php

namespace LorePort\Statamic\Fieldtypes;

use LorePort\Statamic\Client;
use LorePort\Statamic\Settings;
use Statamic\Fieldtypes\Select;

use function Statamic\trans as __;

/**
 * "LorePort list": pick one of the account's lists, for example so each book
 * page can sign readers up to its own series list. Uses Statamic's own select
 * field in the control panel; the value saved is the list's ID.
 *
 * In templates: {{ loreport:form :list="newsletter_list" }}
 */
class LorePortList extends Select
{
    protected static $handle = 'loreport_list';

    protected static $title = 'LorePort list';

    protected $component = 'select';

    protected $indexComponent = 'text';

    protected $icon = 'mail';

    protected $categories = ['relationship'];

    protected $keywords = ['loreport', 'newsletter', 'list', 'mailing', 'signup'];

    protected $selectableInForms = false;

    protected function configFieldItems(): array
    {
        return [
            [
                'display' => __('Appearance'),
                'fields' => [
                    'placeholder' => [
                        'display' => __('Placeholder'),
                        'type' => 'text',
                        'default' => 'Default list (from LorePort settings)',
                        'width' => '50',
                    ],
                    'clearable' => [
                        'display' => __('Clearable'),
                        'type' => 'toggle',
                        'default' => true,
                        'width' => '50',
                    ],
                ],
            ],
        ];
    }

    /** The lists, from LorePort (cached for ten minutes). */
    protected function getOptions(): array
    {
        return collect(app(Client::class)->lists())
            ->map(fn (array $list) => ['value' => (string) $list['id'], 'label' => (string) ($list['name'] ?? $list['id'])])
            ->values()
            ->all();
    }

    public function config(?string $key = null, $fallback = null)
    {
        // A single list, always searchable; the options come from LorePort.
        $forced = ['multiple' => false, 'searchable' => true, 'taggable' => false, 'cast_booleans' => false];

        if ($key === null) {
            return array_merge((array) parent::config(), $forced);
        }

        return array_key_exists($key, $forced) ? $forced[$key] : parent::config($key, $fallback);
    }

    public function preProcessIndex($value)
    {
        $id = Settings::listId($value);

        return $id === '' ? null : collect($this->getOptions())->firstWhere('value', $id)['label'] ?? $id;
    }

    /** Templates get the list ID itself, so pages don't wait on LorePort to show it. */
    public function augment($value)
    {
        $id = Settings::listId($value);

        return $id === '' ? null : $id;
    }

    public function process($value)
    {
        $id = Settings::listId($value);

        return $id === '' ? null : $id;
    }
}
