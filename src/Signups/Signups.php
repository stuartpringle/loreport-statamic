<?php

namespace LorePort\Statamic\Signups;

use Illuminate\Support\Facades\Log;
use LorePort\Statamic\Client;

/**
 * Sends signups to LorePort's POST /signups, which treats them like its own
 * signup forms (double opt-in, consent record with the reader's IP address).
 * When LorePort can't be reached, the signup waits in the retry queue.
 *
 * Plain Laravel, no Statamic: LorePort's own author sites reuse it.
 */
class Signups
{
    /** Outcomes the reader sees as a success. */
    public const GOOD = ['pending', 'subscribed', 'already', 'queued'];

    /** Every outcome a form can show. */
    public const STATUSES = ['pending', 'subscribed', 'already', 'queued', 'refused', 'invalid', 'consent', 'limited', 'expired', 'robot', 'error'];

    public function __construct(
        private Client $client,
        private RetryQueue $queue,
    ) {
    }

    /**
     * Sends one signup.
     *
     * @param  array{email: string, list_id: string, name?: string|null, ip?: string|null, user_agent?: string|null, source?: string|null, consent_text?: string|null, tags?: list<string>}  $signup
     * @return string pending, subscribed, already, refused, invalid, queued or error; retry when it
     *                wasn't queued but is worth trying again
     */
    public function submit(array $signup, bool $queueOnFailure = true): string
    {
        $signup = self::clean($signup);
        if (! isset($signup['email']) || ! filter_var($signup['email'], FILTER_VALIDATE_EMAIL)) {
            return 'invalid';
        }
        if (! isset($signup['list_id'])) {
            return 'error';
        }

        $response = $this->client->request('POST', 'signups', $signup);
        $status = $response['status'];

        if ($status === 200 || $status === 201) {
            // LorePort is answering: a good moment to send any waiting signups too.
            $this->retryWaiting(limit: 10);

            return [
                'pending_confirmation' => 'pending',
                'subscribed' => 'subscribed',
            ][$response['body']['outcome'] ?? ''] ?? 'already';
        }

        if ($status === 422) {
            $fields = (array) ($response['body']['error']['fields'] ?? []);

            // LorePort refuses addresses on its suppression list with an email-only error.
            return isset($fields['email']) && count($fields) === 1 ? 'refused' : 'invalid';
        }

        if ($status === 404) {
            // The list doesn't exist (any more): a settings problem, not worth retrying.
            Log::warning("[LorePort] The list {$signup['list_id']} wasn't found in LorePort. Check which list the form uses.");

            return 'error';
        }

        // Unreachable, rate-limited, a LorePort error, or a key problem: keep it and try again later.
        Log::warning('[LorePort] Signup will be retried: '.$response['error']);
        if (! $queueOnFailure) {
            return 'retry';
        }

        return $this->queue->push($signup) ? 'queued' : 'error';
    }

    /**
     * Sends waiting signups whose time has come. Called by the scheduler
     * (loreport:retry) and after a successful signup, so sites without a
     * scheduler still catch up.
     *
     * @return array{sent: int, waiting: int, dropped: int}
     */
    public function retryWaiting(int $limit = PHP_INT_MAX): array
    {
        static $running = false;
        if ($running) {
            return ['sent' => 0, 'waiting' => $this->queue->count(), 'dropped' => 0];
        }

        $running = true;
        try {
            // Done with it unless it's worth another try (a deleted list, say, isn't).
            return $this->queue->retry(fn (array $signup) => $this->submit($signup, false) !== 'retry', $limit);
        } finally {
            $running = false;
        }
    }

    /** What to tell the reader. */
    public static function message(string $outcome): string
    {
        return match ($outcome) {
            'pending' => __('Almost done: check your inbox and click the link to confirm.'),
            'subscribed' => __('You\'re subscribed. Thank you!'),
            'already' => __('You\'re already subscribed. Thank you!'),
            'queued' => __('Thank you! Your signup is on its way. If you need to confirm it, the email may take a little while.'),
            'refused' => __('Sorry, that address can\'t be signed up. Please get in touch if you think that\'s a mistake.'),
            'invalid' => __('Please enter a valid email address.'),
            'consent' => __('Please tick the box to agree to the emails.'),
            'limited' => __('Please wait a few minutes and try again.'),
            'expired' => __('This form is out of date. Please reload the page and try again.'),
            'robot' => __('We couldn\'t check that you\'re not a robot. Please try again.'),
            default => __('Sorry, something went wrong. Please try again later.'),
        };
    }

    /**
     * What the reader ticks to agree: the list's consent statement in LorePort,
     * or a plain one naming the site (the current site's name on a multi-site
     * install, passed in; the app's name otherwise).
     */
    public static function consentText(?array $list, ?string $siteName = null): string
    {
        $text = trim((string) ($list['consent_text'] ?? ''));

        return $text !== '' ? $text : __('Yes, email me news and updates from :site. I can unsubscribe at any time.', ['site' => $siteName ?: config('app.name')]);
    }

    /** Trims, limits lengths and drops empty values, as the API expects. */
    public static function clean(array $signup): array
    {
        $text = fn ($value, int $max) => is_scalar($value) && trim((string) $value) !== '' ? mb_substr(trim(strip_tags((string) $value)), 0, $max) : null;
        $ip = $signup['ip'] ?? null;

        return array_filter([
            'email' => $text($signup['email'] ?? null, 254),
            'name' => $text($signup['name'] ?? null, 255),
            'list_id' => $text($signup['list_id'] ?? null, 64),
            'ip' => is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null,
            'user_agent' => $text($signup['user_agent'] ?? null, 500),
            'source' => $text($signup['source'] ?? null, 100),
            'consent_text' => $text($signup['consent_text'] ?? null, 1000),
            'tags' => Tags::clean($signup['tags'] ?? []) ?: null,
        ], fn ($value) => $value !== null);
    }
}
