<?php

namespace LorePort\Statamic\Listeners;

use Illuminate\Support\Facades\Cache;
use LorePort\Statamic\Client;
use Illuminate\Support\Facades\Log;
use LorePort\Statamic\Settings;
use LorePort\Statamic\Signups\Limits;
use LorePort\Statamic\Signups\Signups;
use LorePort\Statamic\Signups\Tags;
use LorePort\Statamic\Signups\Turnstile;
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
        // With Turnstile on, the form must carry its widget ({{ loreport:turnstile }}) and the
        // reader must pass: the submission is still saved, but nobody is signed up without it.
        if (Turnstile::on() && ! Turnstile::passes($request?->input(Turnstile::FIELD), $request?->ip())) {
            Log::warning('[LorePort] A signup from the form "'.$form->handle().'" wasn\'t sent: Turnstile didn\'t pass. If this form has no {{ loreport:turnstile }} inside it, add it.');

            return;
        }
        $email = (string) self::text($data->get($setup['email_field']));
        // The same limits as the signup form: a form with an opt-in box is just as open to bots.
        if (Limits::sentRecently($email, $setup['list']) !== null) {
            return;
        }
        if (Limits::tooMany($request?->ip())) {
            Log::warning('[LorePort] A signup from the form "'.$form->handle().'" wasn\'t sent: too many signups from this site or visitor just now.');

            return;
        }
        $consentField = $form->blueprint()?->field($setup['consent_field']);
        $status = $this->signups->submit([
            'email' => $email,
            // "first_name, last_name" joins several fields.
            'name' => self::text(collect(preg_split('/[\s,]+/', $setup['name_field'], -1, PREG_SPLIT_NO_EMPTY))->map(fn ($field) => self::text($data->get($field)))->filter()->implode(' ')),
            'list_id' => $setup['list'],
            'ip' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'source' => 'statamic:form:'.$form->handle(),
            // What the reader agreed to: the wording of the box they ticked.
            'consent_text' => self::consentWording($consentField, $data->get($setup['consent_field']))
                ?? ($this->client->findList($setup['list'])['consent_text'] ?? null),
            'tags' => Tags::clean($setup['tags'], Settings::siteTags()),
        ]);
        if (in_array($status, Signups::GOOD, true)) {
            Limits::rememberSent($email, $setup['list'], $status);
        }
    }

    /**
     * The consent field's wording as the reader saw it: its label, a toggle's
     * inline label, and for checkboxes the labels of the options they ticked.
     *
     * @param  \Statamic\Fields\Field|null  $field
     */
    public static function consentWording($field, mixed $value): ?string
    {
        if ($field === null) {
            return null;
        }
        $parts = [trim(strip_tags((string) $field->display()))];
        $parts[] = trim(strip_tags((string) $field->get('inline_label', '')));
        $options = $field->get('options');
        if (is_array($options) && is_array($value)) {
            $labels = [];
            foreach ($options as $key => $option) {
                // Options are "value: label" pairs, or (newer blueprints) a list of {key, value}.
                [$optionKey, $label] = is_array($option) ? [$option['key'] ?? null, $option['value'] ?? null] : [$key, $option];
                if (in_array((string) $optionKey, array_map('strval', $value), true)) {
                    $labels[] = trim(strip_tags((string) ($label ?? $optionKey)));
                }
            }
            $parts[] = implode('; ', $labels);
        }
        $parts = array_values(array_unique(array_filter($parts, fn ($part) => $part !== '')));

        return $parts === [] ? null : mb_substr(implode(': ', $parts), 0, 1000);
    }

    /** A checkbox, toggle or "yes" answer. Checkboxes come as a list of the ticked options. */
    public static function ticked(mixed $value): bool
    {
        if (is_array($value)) {
            return $value !== [] && collect($value)->contains(fn ($v) => self::ticked($v) || (is_string($v) && trim($v) !== '' && ! in_array(strtolower(trim($v)), ['0', 'no', 'false', 'off'], true)));
        }
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'yes', 'true', 'on'], true);
    }

    public static function text(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = implode(' ', array_filter($value, 'is_scalar'));
        }

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
