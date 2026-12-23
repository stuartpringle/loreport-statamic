<?php

namespace LorePort\Statamic\Imports;

use LorePort\Statamic\Client;
use LorePort\Statamic\Listeners\SubscribeFromForm;
use LorePort\Statamic\Settings;
use LorePort\Statamic\Signups\Tags;

/**
 * Sends a Statamic form's past submissions to LorePort: the people who ticked
 * its consent field before the form was connected (Settings → Statamic forms),
 * through LorePort's import (imports:write), so running it twice changes
 * nothing. Readers who never confirmed by email are added as waiting to
 * confirm and aren't emailed, unless the author says the tick was enough.
 */
class FormImport
{
    /** LorePort's batch size for rows. */
    public const BATCH = 500;

    public const STATUSES = ['unconfirmed', 'subscribed'];

    public function __construct(private Client $client)
    {
    }

    /**
     * The forms that can be imported: those set up in Settings → Statamic forms.
     *
     * @return array<string, array{title: string, list: string, list_name: string, people: int}>
     */
    public function forms(): array
    {
        $forms = [];
        foreach (Settings::forms() as $handle => $setup) {
            $form = \Statamic\Facades\Form::find($handle);
            if ($form === null) {
                continue;
            }
            $forms[$handle] = [
                'title' => (string) $form->title(),
                'list' => $setup['list'],
                'list_name' => (string) ($this->client->findList($setup['list'])['name'] ?? $setup['list']),
                'people' => count($this->rows($handle, 'unconfirmed')),
            ];
        }

        return $forms;
    }

    /**
     * One row per address that ticked the consent field (the earliest
     * submission, as when they first agreed), as LorePort's import takes them.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(string $handle, string $status): array
    {
        $setup = Settings::forms()[$handle] ?? null;
        $form = $setup ? \Statamic\Facades\Form::find($handle) : null;
        if ($form === null) {
            return [];
        }
        $tags = Tags::clean($setup['tags'], Settings::siteTags());
        $nameFields = preg_split('/[\s,]+/', $setup['name_field'], -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $rows = [];
        foreach ($form->submissions()->sortBy(fn ($submission) => $submission->date()?->getTimestamp() ?? 0) as $submission) {
            $data = collect($submission->data());
            if (! SubscribeFromForm::ticked($data->get($setup['consent_field']))) {
                continue;
            }
            $email = strtolower((string) SubscribeFromForm::text($data->get($setup['email_field'])));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || isset($rows[$email])) {
                continue;
            }
            $name = collect($nameFields)->map(fn ($field) => SubscribeFromForm::text($data->get($field)))->filter()->implode(' ');
            $rows[$email] = array_filter([
                'email' => $email,
                'name' => $name !== '' ? mb_substr($name, 0, 255) : null,
                'status' => $status,
                'signed_up_at' => $submission->date()?->copy()->utc()->format('Y-m-d H:i:s'),
                'tags' => $tags ?: null,
            ], fn ($value) => $value !== null);
        }

        return array_values($rows);
    }

    /** What these readers agreed to, for their consent record. */
    public function consentStatement(string $handle): string
    {
        $setup = Settings::forms()[$handle] ?? null;
        $form = \Statamic\Facades\Form::find($handle);
        $field = $form && $setup ? $form->blueprint()?->field($setup['consent_field']) : null;
        // Every option's label: a checkboxes field's wording is in its options.
        $options = $field ? $field->get('options') : null;
        $keys = is_array($options) ? array_map(fn ($key, $option) => is_array($option) ? ($option['key'] ?? $key) : $key, array_keys($options), $options) : null;
        $wording = $field ? SubscribeFromForm::consentWording($field, $keys) : null;
        $site = rtrim((string) (config('app.url') ?: url('/')), '/');
        $statement = $wording
            ? sprintf('Ticked "%s" on the %s form on %s.', $wording, $form->title(), $site)
            : sprintf('Ticked the newsletter box on the %s form on %s.', $form?->title() ?? $handle, $site);

        return mb_substr($statement, 0, 1000);
    }

    /**
     * Sends the rows and starts the import.
     *
     * @return array{ok: bool, error: ?string, import: array<string, mixed>, rows: int}
     */
    public function run(string $handle, string $status = 'unconfirmed'): array
    {
        $status = in_array($status, self::STATUSES, true) ? $status : 'unconfirmed';
        $setup = Settings::forms()[$handle] ?? null;
        if ($setup === null) {
            return ['ok' => false, 'error' => __('That form isn\'t set up in Settings → Statamic forms.'), 'import' => [], 'rows' => 0];
        }
        $rows = $this->rows($handle, $status);
        if ($rows === []) {
            return ['ok' => false, 'error' => __('Nobody who sent this form ticked its box.'), 'import' => [], 'rows' => 0];
        }

        $created = $this->client->request('POST', 'imports', [
            'list_id' => $setup['list'],
            'service' => 'other',
            'consent_statement' => $this->consentStatement($handle),
        ], 30);
        $id = (string) ($created['body']['data']['id'] ?? '');
        if ($created['error'] !== null || $id === '') {
            return ['ok' => false, 'error' => self::explain($created), 'import' => [], 'rows' => 0];
        }
        foreach (array_chunk($rows, self::BATCH) as $batch) {
            $sent = $this->client->request('POST', 'imports/'.rawurlencode($id).'/rows', ['rows' => $batch], 60);
            if ($sent['error'] !== null) {
                return ['ok' => false, 'error' => self::explain($sent), 'import' => ['id' => $id], 'rows' => 0];
            }
        }
        $started = $this->client->request('POST', 'imports/'.rawurlencode($id).'/start', [], 30);
        if ($started['error'] !== null) {
            return ['ok' => false, 'error' => self::explain($started), 'import' => ['id' => $id], 'rows' => 0];
        }

        return ['ok' => true, 'error' => null, 'import' => (array) ($started['body']['data'] ?? ['id' => $id]), 'rows' => count($rows)];
    }

    /** @return array<string, mixed> The import as LorePort has it now. */
    public function status(string $id): array
    {
        $answer = $this->client->request('GET', 'imports/'.rawurlencode($id));

        return (array) ($answer['body']['data'] ?? []);
    }

    /** @param  array{status: int, error: ?string, body: array}  $answer */
    private static function explain(array $answer): string
    {
        if ($answer['status'] === 403) {
            return __('The API key needs the "Import" permission (imports:write). Add it to the key in LorePort (Settings → API and webhooks).');
        }
        if ($answer['status'] === 0) {
            return __('LorePort couldn\'t be reached. Please try again in a moment.');
        }

        return (string) $answer['error'];
    }
}
