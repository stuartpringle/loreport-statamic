<?php

namespace LorePort\Statamic\Http\Controllers\CP;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use LorePort\Statamic\Books\Books;
use LorePort\Statamic\Books\BookSync;
use LorePort\Statamic\Books\BookWebhook;
use LorePort\Statamic\Client;
use LorePort\Statamic\Connection;
use LorePort\Statamic\Settings;
use LorePort\Statamic\Signups\RetryQueue;
use LorePort\Statamic\Stats;
use Statamic\Facades\Addon;
use Statamic\Facades\User;
use Statamic\Http\Controllers\CP\CpController;

/**
 * LorePort → Settings: whether the connection works, how to add forms and the
 * popup, and each list's ID. The other LorePort pages (Dashboard, Newsletters,
 * Subscribers, Books) are LorePort's own pages (EmbedController).
 */
class SettingsController extends CpController
{
    /**
     * A proxy forwards visitors' addresses but Laravel doesn't trust it, so
     * every reader seems to come from the proxy: one bot would use up every
     * visitor's signup limit, and consent records would hold the proxy's address.
     */
    private static function behindUntrustedProxy(\Illuminate\Http\Request $request): bool
    {
        return $request->headers->has('X-Forwarded-For')
            && filter_var((string) $request->ip(), FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    public function index(Client $client, RetryQueue $queue)
    {
        abort_unless(User::current()?->can('view loreport'), 403);

        $stats = app(Stats::class);
        if (request()->boolean('refresh')) {
            $stats->forget();
        }
        $addon = Addon::get(Settings::PACKAGE);

        return view('loreport::cp.settings', [
            'title' => __('LorePort settings'),
            'configured' => $client->configured(),
            'data' => $stats->overview(),
            'waiting' => $queue->count(),
            'settingsUrl' => $addon?->settingsUrl(),
            'canEditSettings' => $addon && User::current()?->can('edit '.Settings::PACKAGE.' settings'),
            'loreportUrl' => $client->baseUrl(),
            'siteUrl' => self::siteUrl(),
            'defaultList' => Settings::defaultList(),
            'source' => Connection::source(),
            'canConnect' => $this->canConnect(),
            'proxyWarning' => self::behindUntrustedProxy(request()),
            'books' => $this->booksStatus(),
            'importForms' => $client->configured() ? app(\LorePort\Statamic\Imports\FormImport::class)->forms() : [],
        ]);
    }

    /** @return array{enabled: bool, state: array, webhook_error: string, registered: bool, webhook_url: string} */
    private function booksStatus(): array
    {
        $books = app(Books::class);
        $webhook = app(BookWebhook::class);

        return [
            'enabled' => $books->enabled(),
            'state' => $books->state(),
            'webhook_error' => $webhook->stored()['error'],
            'registered' => $webhook->registered(),
            'webhook_url' => BookWebhook::url(),
        ];
    }

    /** "Sync now": registers the webhook again (in case it was lost) and copies everything. */
    public function syncBooks(BookSync $sync, BookWebhook $webhook, Books $books): RedirectResponse
    {
        abort_unless(User::current()?->can('view loreport'), 403);
        if (! $books->enabled()) {
            return back()->with('loreport_error', __('Turn Books on in the LorePort settings first.'));
        }
        $webhook->register();
        $result = $sync->sync();
        // Writing progress and the press kit, which LorePort changes without a webhook.
        app(\LorePort\Statamic\Books\Progress::class)->refresh();
        app(\LorePort\Statamic\Books\PressKit::class)->refresh();

        return $result['ok']
            ? back()->with('loreport_success', __('Synced :books books and :series series from LorePort.', ['books' => $result['books'], 'series' => $result['series']]))
            : back()->with('loreport_error', __('Couldn\'t sync the books: :error', ['error' => $result['error']]));
    }

    /** Sends a Statamic form's past submissions (those who ticked its box) to LorePort. */
    public function importForm(Request $request, \LorePort\Statamic\Imports\FormImport $import): RedirectResponse
    {
        abort_unless(User::current()?->can('edit '.Settings::PACKAGE.' settings'), 403);
        $result = $import->run((string) $request->input('form', ''), (string) $request->input('status', 'unconfirmed'));

        return $result['ok']
            ? back()->with('loreport_success', trans_choice('Sent :count person to LorePort. The import is running: its results are on the list\'s Import page in LorePort.|Sent :count people to LorePort. The import is running: its results are on the list\'s Import page in LorePort.', $result['rows'], ['count' => $result['rows']]))
            : back()->with('loreport_error', __('Couldn\'t import: :error', ['error' => $result['error']]));
    }

    /** Connects with a pasted key, after checking it with LorePort. */
    public function connect(Request $request): RedirectResponse
    {
        abort_unless($this->canConnect(), 403);
        $key = trim((string) $request->input('key', ''));

        if (! Connection::looksLikeKey($key)) {
            return back()->with('loreport_error', __('That doesn\'t look like a LorePort API key (they start with lp_).'));
        }
        $response = (new Client($key))->request('GET', 'me');
        if ($response['status'] !== 200) {
            return back()->with('loreport_error', __('LorePort didn\'t accept that key: :error', ['error' => $response['error']]));
        }

        Connection::store($key);
        $this->forgetFigures();

        return back()->with('loreport_success', __('Connected to LorePort as :name.', ['name' => $response['body']['data']['account']['name'] ?? '']));
    }

    /**
     * Disconnects, so the site can be connected to another account: revokes
     * the key in LorePort (unless asked not to), forgets it, every list choice
     * in the settings and any signups still waiting (they belong to the old
     * account). A key in .env can only be removed from .env.
     */
    public function disconnect(Request $request, Client $client, RetryQueue $queue): RedirectResponse
    {
        abort_unless($this->canConnect(), 403);
        if (Connection::source() === 'env') {
            return back()->with('loreport_error', __('This site is connected through LOREPORT_API_KEY in .env: remove it there to disconnect.'));
        }

        $revoked = null;
        if ($client->configured() && $request->boolean('revoke')) {
            $revoked = $client->request('DELETE', 'me')['status'] === 200;
        }

        // Books: LorePort stops sending this site book changes, and the copy (another account's) goes.
        app(BookWebhook::class)->unregister();
        app(Books::class)->clear();
        Connection::forget();
        @unlink($queue->path());
        $addon = Addon::get(Settings::PACKAGE);
        if ($addon) {
            $settings = $addon->settings();
            $values = $settings->raw();
            unset($values['default_list']);
            // List IDs belong to the account: forget every choice of list, so forms don't post to another account's.
            $values['forms'] = array_map(fn ($row) => is_array($row) ? ['list' => null] + $row : $row, (array) ($values['forms'] ?? []));
            $values['site_lists'] = array_map(fn ($row) => is_array($row) ? ['list' => null] + $row : $row, (array) ($values['site_lists'] ?? []));
            $settings->set($values)->save();
        }
        $this->forgetFigures();

        $message = __('Disconnected from LorePort. Signup forms are hidden until you connect again.');
        if ($revoked === true) {
            $message .= ' '.__('The API key was revoked in LorePort.');
        } elseif ($revoked === false) {
            $message .= ' '.__('LorePort couldn\'t be reached to revoke the key: revoke it yourself in LorePort under Settings → API and webhooks.');
        }

        return back()->with('loreport_success', $message);
    }

    /** This site's address as visitors see it (APP_URL; the request can carry a proxy's internal one). */
    public static function siteUrl(): string
    {
        return rtrim((string) (config('app.url') ?: url('/')), '/');
    }

    private function canConnect(): bool
    {
        return (bool) User::current()?->can('edit '.Settings::PACKAGE.' settings');
    }

    private function forgetFigures(): void
    {
        app(Stats::class)->forget();
        app(Client::class)->forgetLists();
        \LorePort\Statamic\Menu::forget();
    }
}
