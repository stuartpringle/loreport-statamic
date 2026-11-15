<?php

namespace LorePort\Statamic\Http\Controllers\CP;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LorePort\Statamic\Client;
use Statamic\Facades\User;
use Statamic\Http\Controllers\CP\CpController;

/**
 * Subscribers, Lists and Newsletters: LorePort's own pages in a frame. Each
 * page load asks LorePort for a one-use sign-in link (POST /embed-sessions),
 * which needs the key's "Show … inside your website" permission and this
 * site's address on the key.
 */
class EmbedController extends CpController
{
    public const PATH = '#^/(subscribers|lists|newsletters)(/[A-Za-z0-9/_-]*)?(\?[A-Za-z0-9=&%_.+-]*)?$#';

    public function show(Request $request, string $section, Client $client)
    {
        abort_unless(User::current()?->can('view loreport'), 403);

        $path = (string) $request->query('path', '');
        if (! preg_match(self::PATH, $path) || ! str_starts_with($path, '/'.$section)) {
            $path = '/'.$section;
        }

        return view('loreport::cp.embedded', [
            'title' => ['subscribers' => __('Subscribers'), 'lists' => __('Lists'), 'newsletters' => __('Newsletters')][$section],
            'configured' => $client->configured(),
            'path' => $path,
            'origin' => $client->baseUrl(),
            'linkUrl' => cp_route('loreport.embed-link'),
            'websiteUrl' => cp_route('loreport.index'),
        ]);
    }

    /** A fresh one-use sign-in link for the frame. */
    public function link(Request $request, Client $client): JsonResponse
    {
        abort_unless(User::current()?->can('view loreport'), 403);

        $path = (string) $request->input('path', '/subscribers');
        $path = preg_match(self::PATH, $path) ? $path : '/subscribers';

        $response = $client->request('POST', 'embed-sessions', ['path' => $path]);
        if ($response['status'] === 201 && ! empty($response['body']['data']['url'])) {
            return response()->json(['url' => (string) $response['body']['data']['url']]);
        }

        $code = (string) ($response['body']['error']['code'] ?? '');

        return response()->json([
            'message' => match (true) {
                $code === 'no_website' => __('In LorePort, go to Settings → API and webhooks and add this site\'s address (:url) to the key. Only that site can show LorePort\'s pages.', ['url' => SettingsController::siteUrl()]),
                $response['status'] === 403 && $code !== 'plan_has_no_api' => __('This API key can\'t show LorePort\'s pages here yet. In LorePort, go to Settings → API and webhooks: give the key the "Show Subscribers, Lists and Newsletters inside your website" permission, and add this site\'s address to it.'),
                $response['status'] === 0 => __('LorePort couldn\'t be reached. Please try again in a moment.'),
                default => (string) $response['error'],
            },
            'open' => $client->baseUrl().$path,
        ], 400);
    }
}
