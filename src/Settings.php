<?php

namespace LorePort\Statamic;

use Statamic\Facades\Addon;
use Statamic\Facades\Site;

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
        if (! $addon) {
            return $default;
        }
        $missing = new \stdClass;
        $value = $addon->setting($key, $missing);
        if ($value !== $missing) {
            return $value;
        }

        return array_key_exists($key, $file = self::savedFile()) ? $file[$key] : $default;
    }

    /**
     * Statamic before 6.34 looked for an addon's settings under its package
     * name (resources/addons/statamic.yaml) while saving them under its slug
     * (resources/addons/loreport.yaml), so every setting read as empty. Read
     * the saved file directly when Statamic found nothing.
     *
     * @return array<string, mixed>
     */
    private static function savedFile(): array
    {
        static $cache = [];
        $path = resource_path('addons/loreport.yaml');
        if (! is_file($path)) {
            return [];
        }
        // Keyed by the contents (a small file): a save within the same second keeps its mtime.
        $contents = (string) file_get_contents($path);
        $stamp = md5($contents);
        if (! isset($cache[$stamp])) {
            $parsed = \Statamic\Facades\YAML::parse($contents);
            $cache = [$stamp => is_array($parsed) ? $parsed : []];
        }

        return $cache[$stamp];
    }

    /** The current site's own default list (multi-site), or the default list. */
    public static function defaultList(?string $site = null): string
    {
        $site ??= Site::current()?->handle();
        foreach ((array) self::get('site_lists', []) as $row) {
            $handle = is_array($row) ? ($row['site'] ?? null) : null;
            $handle = is_array($handle) ? ($handle[0] ?? null) : $handle;
            if ($site !== null && $handle === $site && ($list = self::listId($row['list'] ?? null)) !== '') {
                return $list;
            }
        }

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
