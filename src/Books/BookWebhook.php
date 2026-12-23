<?php

namespace LorePort\Statamic\Books;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use LorePort\Statamic\Client;

/**
 * LorePort tells the site the moment a book or series changes. The addon adds
 * its own endpoint with its key (POST /webhooks), so the author does nothing
 * more than turn Books on; the address must be on the website set on the key
 * in LorePort. The signing secret is kept encrypted under storage/, like a
 * connected key.
 */
class BookWebhook
{
    public const EVENTS = ['book.created', 'book.updated', 'book.deleted', 'series.created', 'series.updated', 'series.deleted'];

    public function __construct(private Client $client)
    {
    }

    public static function path(): string
    {
        return Books::dir().'/webhook';
    }

    /** Where LorePort posts: this site's public address (APP_URL) under Statamic's action prefix. */
    public static function url(): string
    {
        return rtrim((string) config('app.url'), '/').'/'.trim((string) config('statamic.routes.action', '!'), '/').'/loreport/webhook';
    }

    /** @return array{id: string, url: string, secret: string, error: string} */
    public function stored(): array
    {
        $stored = [];
        if (is_file(self::path())) {
            try {
                $stored = json_decode(Crypt::decryptString((string) file_get_contents(self::path())), true);
            } catch (DecryptException) {
                $stored = []; // The app key changed: registering again makes a new secret.
            }
        }
        $stored = is_array($stored) ? $stored : [];

        return [
            'id' => (string) ($stored['id'] ?? ''),
            'url' => (string) ($stored['url'] ?? ''),
            'secret' => (string) ($stored['secret'] ?? ''),
            'error' => (string) ($stored['error'] ?? ''),
        ];
    }

    private function store(array $hook): void
    {
        if (! is_dir(Books::dir())) {
            mkdir(Books::dir(), 0775, true);
        }
        file_put_contents(self::path(), Crypt::encryptString(json_encode($hook)));
        @chmod(self::path(), 0660);
    }

    /** Whether the site has a working endpoint for its current address. */
    public function registered(): bool
    {
        $hook = $this->stored();

        return $hook['secret'] !== '' && $hook['url'] === self::url();
    }

    /**
     * Adds (or refreshes) the endpoint. On failure the endpoint already
     * registered is kept, with the error noted: a timeout mustn't make every
     * delivery fail its signature.
     */
    public function register(): bool
    {
        $response = $this->client->request('POST', 'webhooks', ['url' => self::url(), 'events' => self::EVENTS]);
        $data = (array) ($response['body']['data'] ?? []);
        $hook = $this->stored();
        if (in_array($response['status'], [200, 201], true) && ! empty($data['secret']) && preg_match(Clean::ID, (string) ($data['id'] ?? ''))) {
            $this->store(['id' => (string) $data['id'], 'url' => self::url(), 'secret' => (string) $data['secret'], 'error' => '']);

            return true;
        }
        $fields = (array) ($response['body']['error']['fields'] ?? []);
        $first = reset($fields);
        $hook['error'] = (string) (is_array($first) ? ($first[0] ?? '') : '') ?: (string) $response['error'];
        $this->store($hook);

        return false;
    }

    /** Asks LorePort to stop (Books turned off, or Disconnect), and forgets the secret. */
    public function unregister(?string $key = null): void
    {
        $hook = $this->stored();
        if (preg_match(Clean::ID, $hook['id'])) {
            ($key !== null ? new Client($key) : $this->client)->request('DELETE', 'webhooks/'.$hook['id'], null, 5);
        }
        @unlink(self::path());
    }

    /**
     * Checks LorePort-Signature: t=<time>,v1=<hex HMAC-SHA256 of "t.body">,
     * within five minutes, in constant time.
     */
    public function verify(string $body, string $header): bool
    {
        $secret = $this->stored()['secret'];
        if ($secret === '' || $header === '') {
            return false;
        }
        $parts = [];
        foreach (explode(',', $header) as $part) {
            [$name, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$name][] = $value;
        }
        $time = (int) ($parts['t'][0] ?? 0);
        if (abs(time() - $time) > 300) {
            return false;
        }
        $expected = hash_hmac('sha256', $time.'.'.$body, $secret);
        foreach ($parts['v1'] ?? [] as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }
}
