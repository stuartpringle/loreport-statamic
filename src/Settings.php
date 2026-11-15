<?php

namespace LorePort\Statamic;

use Statamic\Facades\Addon;

/**
 * The addon's settings (control panel → Addons → LorePort → Settings).
 * The API key isn't here: it lives in .env (config/loreport.php).
 */
class Settings
{
    public const PACKAGE = 'loreport/statamic';

    public static function get(string $key, mixed $default = null): mixed
    {
        $addon = Addon::get(self::PACKAGE);

        return $addon ? $addon->setting($key, $default) : $default;
    }

    public static function defaultList(): string
    {
        return self::listId(self::get('default_list'));
    }

    /**
     * Tags added to everyone who signs up on this site (Settings → Signup
     * forms), on top of the form's own.
     *
     * @return list<string>
     */
    public static function siteTags(): array
    {
        return Signups\Tags::clean(self::get('signup_tags'));
    }

    /**
     * Statamic forms that sign people up, keyed by form handle.
     *
     * @return array<string, array{list: string, consent_field: string, email_field: string, name_field: string, tags: list<string>}>
     */
    public static function forms(): array
    {
        $forms = [];
        foreach ((array) self::get('forms', []) as $row) {
            if (! is_array($row) || ($row['enabled'] ?? true) === false) {
                continue;
            }
            $form = $row['form'] ?? null;
            $form = is_array($form) ? ($form[0] ?? null) : $form;
            $list = self::listId($row['list'] ?? null);
            // Without a consent checkbox nobody signs up: a contact form alone isn't consent.
            $consent = trim((string) ($row['consent_field'] ?? ''));
            if (! is_string($form) || $form === '' || $list === '' || $consent === '') {
                continue;
            }
            $forms[$form] = [
                'list' => $list,
                'consent_field' => $consent,
                'email_field' => trim((string) ($row['email_field'] ?? '')) ?: 'email',
                'name_field' => trim((string) ($row['name_field'] ?? '')) ?: 'name',
                'tags' => Signups\Tags::clean($row['tags'] ?? null),
            ];
        }

        return $forms;
    }

    /** A list ID from a setting or fieldtype value (a string, or Statamic's labelled value). */
    public static function listId(mixed $value): string
    {
        if (is_array($value)) {
            $value = $value['value'] ?? $value[0] ?? null;
        }
        if (is_object($value) && method_exists($value, 'value')) {
            $value = $value->value();
        }
        $value = is_scalar($value) || $value instanceof \Stringable ? trim((string) $value) : '';

        return preg_match('/^[A-Za-z0-9_-]{1,64}$/', $value) ? $value : '';
    }
}
