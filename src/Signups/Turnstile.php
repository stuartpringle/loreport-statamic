<?php

namespace LorePort\Statamic\Signups;

use Illuminate\Support\Facades\Http;

/**
 * Cloudflare Turnstile on signup forms (optional): the site's own keys, from
 * .env. A bot that loads the page first and posts slowly from many addresses
 * gets past the honeypot, the signed token and the limits; it doesn't get
 * past this. Most readers see nothing: the widget only asks when unsure.
 */
class Turnstile
{
    /** The answer's field, as Cloudflare's widget names it. */
    public const FIELD = 'cf-turnstile-response';

    public const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public const SCRIPT_URL = 'https://challenges.cloudflare.com/turnstile/v0/api.js';

    public static function siteKey(): string
    {
        return trim((string) config('loreport.turnstile.site_key', ''));
    }

    /** On when both keys are set. */
    public static function on(): bool
    {
        return self::siteKey() !== '' && trim((string) config('loreport.turnstile.secret', '')) !== '';
    }

    /** The widget, for inside a form ('' when it's off). */
    public static function widget(): string
    {
        if (! self::on()) {
            return '';
        }

        return '<div class="loreport-signup__turnstile cf-turnstile" data-sitekey="'.e(self::siteKey()).'" data-appearance="interaction-only" data-size="flexible" data-response-field-name="'.self::FIELD.'"></div>'
            .'<script src="'.self::SCRIPT_URL.'" async defer></script>';
    }

    /**
     * Whether the reader passed. If Cloudflare can't be reached, the signup
     * goes ahead (the other checks and limits still apply), rather than
     * turning every reader away while it's down.
     */
    public static function passes(mixed $answer, ?string $ip): bool
    {
        if (! self::on()) {
            return true;
        }
        $answer = is_string($answer) ? trim($answer) : '';
        if ($answer === '' || strlen($answer) > 2048) {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(5)->post(self::VERIFY_URL, array_filter([
                'secret' => (string) config('loreport.turnstile.secret'),
                'response' => $answer,
                'remoteip' => $ip,
            ]));
        } catch (\Throwable) {
            return true;
        }
        if ($response->serverError()) {
            return true;
        }

        return $response->json('success') === true;
    }
}
