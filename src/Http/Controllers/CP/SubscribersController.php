<?php

namespace LorePort\Statamic\Http\Controllers\CP;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use LorePort\Statamic\Client;
use LorePort\Statamic\Settings;
use LorePort\Statamic\Stats;
use LorePort\Statamic\Subscribers;
use Statamic\Facades\User;
use Statamic\Http\Controllers\CP\CpController;

/**
 * Control panel → LorePort → Subscribers: find people, see their lists, add
 * someone, fix a name or email, tag, unsubscribe. Everything goes through
 * LorePort's API; nothing is stored on this site.
 */
class SubscribersController extends CpController
{
    public function index(Request $request, Subscribers $subscribers, Client $client)
    {
        $this->authorizeView();

        $filters = [
            'search' => mb_substr(trim((string) $request->query('search', '')), 0, 100),
            'list' => Settings::listId($request->query('list', '')),
            'status' => in_array($request->query('status'), Subscribers::STATUSES, true) ? $request->query('status') : '',
        ];
        $page = max(1, (int) $request->query('page', 1));
        $result = $client->configured() ? $subscribers->search($filters, $page) : null;
        $lists = $client->lists();
        $names = array_column($lists, 'name', 'id');

        return view('loreport::cp.subscribers', [
            'title' => __('Subscribers'),
            'configured' => $client->configured(),
            'result' => $result,
            'rows' => $result ? array_map(fn ($s) => Subscribers::summary($s, $names), $result['data']) : [],
            'filters' => $filters,
            'page' => $page,
            'lists' => $lists,
            'canManage' => $this->canManage(),
            'defaultList' => Settings::defaultList(),
        ]);
    }

    public function show(string $subscriber, Subscribers $subscribers, Client $client)
    {
        $this->authorizeView();

        $person = $subscribers->find($subscriber);
        abort_if($person === null, 404);
        $lists = $client->lists();

        return view('loreport::cp.subscriber', [
            'title' => $person['email'] ?? __('Subscriber'),
            'person' => Subscribers::summary($person, array_column($lists, 'name', 'id')),
            'raw' => $person,
            'canManage' => $this->canManage(),
            'loreportUrl' => $client->baseUrl(),
        ]);
    }

    public function store(Request $request, Subscribers $subscribers): RedirectResponse
    {
        $this->authorizeManage();
        $data = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'name' => ['nullable', 'string', 'max:255'],
            'list' => ['required', 'string', 'max:64'],
            'consent' => ['accepted'],
            'consent_text' => ['required', 'string', 'max:1000'],
            'confirm' => ['nullable', 'boolean'],
        ], [
            'consent.accepted' => __('You can only add people who agreed to receive your emails.'),
            'consent_text.required' => __('Say how they agreed, for example "Asked to join at the Toronto book fair".'),
        ]);

        $result = $subscribers->add($data['email'], $data['name'] ?? null, Settings::listId($data['list']), $data['consent_text'], (bool) ($data['confirm'] ?? false));
        if ($result['ok']) {
            app(Stats::class)->forget();
        }

        return back()->with($result['ok'] ? 'loreport_success' : 'loreport_error', $result['message'])->withInput($result['ok'] ? [] : $request->except('_token'));
    }

    public function update(Request $request, string $subscriber, Subscribers $subscribers): RedirectResponse
    {
        $this->authorizeManage();
        $data = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        $result = $subscribers->update($subscriber, ['email' => $data['email'], 'name' => $data['name'] ?? '']);

        return back()->with($result['ok'] ? 'loreport_success' : 'loreport_error', $result['message']);
    }

    public function unsubscribe(Request $request, string $subscriber, Subscribers $subscribers): RedirectResponse
    {
        $this->authorizeManage();
        $listId = Settings::listId($request->input('list', ''));

        $result = $subscribers->unsubscribe($subscriber, $listId !== '' ? $listId : null);
        if ($result['ok']) {
            app(Stats::class)->forget();
        }

        return back()->with($result['ok'] ? 'loreport_success' : 'loreport_error', $result['message']);
    }

    public function tag(Request $request, string $subscriber, Subscribers $subscribers): RedirectResponse
    {
        $this->authorizeManage();
        $tag = $request->validate(['tag' => ['required', 'string', 'max:100']])['tag'];

        $result = $subscribers->tag($subscriber, $tag);

        return back()->with($result['ok'] ? 'loreport_success' : 'loreport_error', $result['message']);
    }

    public function untag(Request $request, string $subscriber, Subscribers $subscribers): RedirectResponse
    {
        $this->authorizeManage();
        $tag = $request->validate(['tag' => ['required', 'string', 'max:100']])['tag'];

        $result = $subscribers->untag($subscriber, $tag);

        return back()->with($result['ok'] ? 'loreport_success' : 'loreport_error', $result['message']);
    }

    private function authorizeView(): void
    {
        abort_unless(User::current()?->can('view loreport'), 403);
    }

    private function canManage(): bool
    {
        return (bool) User::current()?->can('manage loreport subscribers');
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403);
    }
}
