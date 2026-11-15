<?php

namespace LorePort\Statamic\Listeners;

use Illuminate\Support\Facades\Cache;
use LorePort\Statamic\Client;
use LorePort\Statamic\Settings;
use LorePort\Statamic\Signups\Signups;
use LorePort\Statamic\Signups\Tags;
use Statamic\Events\SubmissionCreated;

/**
 * A Statamic form was sent (after its own validation and honeypot). If the
 * form is set up in LorePort's settings and the person ticked its consent
 * field, they're signed up to that form's list.
 */
class SubscribeFromForm
{
    public function __construct(private Signups $signups, private Client $client)
    {
    }

    public function handle(SubmissionCreated $event): void
    {
        $submission = $event->submission;
        $form = $submission->form();
        $setup = Settings::forms()[$form?->handle() ?? ''] ?? null;
        if ($setup === null) {
            return;
        }

        $data = collect($submission->data());
        if (! self::ticked($data->get($setup['consent_field']))) {
            return;
        }

        // Once per submission, even if the event fires again (saved later in the control panel).
        if (! Cache::add('loreport.form-signup.'.$submission->id(), true, now()->addDay())) {
            return;
        }

        $request = request();
        $list = $this->client->findList($setup['list']);

        $this->signups->submit([
            'email' => self::text($data->get($setup['email_field'])),
            // "first_name, last_name" joins several fields.
            'name' => self::text(collect(preg_split('/[\s,]+/', $setup['name_field'], -1, PREG_SPLIT_NO_EMPTY))->map(fn ($field) => self::text($data->get($field)))->filter()->implode(' ')),
            'list_id' => $setup['list'],
            'ip' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'source' => 'statamic:form:'.$form->handle(),
            'consent_text' => $list['consent_text'] ?? null,
            'tags' => Tags::clean($setup['tags'], Settings::siteTags()),
        ]);
    }

    /** A checkbox, toggle or "yes" answer. Checkboxes come as a list of the ticked options. */
    private static function ticked(mixed $value): bool
    {
        if (is_array($value)) {
            return $value !== [] && collect($value)->contains(fn ($v) => self::ticked($v) || (is_string($v) && trim($v) !== '' && ! in_array(strtolower(trim($v)), ['0', 'no', 'false', 'off'], true)));
        }
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'yes', 'true', 'on'], true);
    }

    private static function text(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = implode(' ', array_filter($value, 'is_scalar'));
        }

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
