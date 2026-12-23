@extends('statamic::layout')
@section('title', __('LorePort settings'))

{{--
    Statamic compiles this page's HTML as a Vue template, so anything from
    LorePort (list names) and every Antlers example is in v-pre.
--}}
@php
    $abilities = $data['abilities'] ?? [];
    $needs = array_values(array_diff(['lists:read', 'signups:write', 'dashboard:embed'], $abilities));
@endphp

@section('content')
    <ui-header title="{{ __('LorePort settings') }}" icon="mail">
        @if ($configured)
            <ui-button href="{{ cp_route('loreport.index') }}?refresh=1" icon="sync" text="{{ __('Refresh') }}"></ui-button>
        @endif
        @if ($canEditSettings && $settingsUrl)
            <ui-button href="{{ $settingsUrl }}" icon="cog" text="{{ __('Edit settings') }}"></ui-button>
        @endif
        <ui-button href="{{ $loreportUrl }}/dashboard" target="_blank" variant="primary" icon-append="external-link" text="{{ __('Open LorePort') }}"></ui-button>
    </ui-header>

    <div class="space-y-6">
        @if (session('loreport_success'))
            <ui-alert variant="success"><span v-pre>{{ session('loreport_success') }}</span></ui-alert>
        @endif
        @if (session('loreport_error'))
            <ui-alert variant="error"><span v-pre>{{ session('loreport_error') }}</span></ui-alert>
        @endif

        @if (! $configured)
            <ui-card-panel heading="{{ __('Connect LorePort') }}">
                <div class="space-y-3 p-2 text-sm">
                    <p>{{ __('In LorePort, go to Settings → API and webhooks and create a key. Give it "Read pen names, lists and tags" and "Send signups", plus "Show your Dashboard, Newsletters, Subscribers and Books inside your website" with this site\'s address (:url) to manage everything from here.', ['url' => $siteUrl]) }}</p>
                    @if ($canConnect)
                        <form method="POST" action="{{ cp_route('loreport.connect') }}" class="flex flex-wrap items-center gap-2">
                            <input type="hidden" name="_token" value="{{ csrf_token() }}">
                            <input type="password" name="key" required autocomplete="off" placeholder="lp_..." class="min-w-72 flex-1 rounded-lg border border-gray-300 bg-white px-3 py-2 font-mono dark:border-gray-700 dark:bg-gray-900">
                            <ui-button type="submit" variant="primary" text="{{ __('Connect') }}"></ui-button>
                        </form>
                        <p class="text-gray-600 dark:text-gray-400">{{ __('The key is checked with LorePort, then stored encrypted on this server (not in git). Or put it in .env as LOREPORT_API_KEY.') }}</p>
                    @else
                        <p class="text-gray-600 dark:text-gray-400">{{ __('Ask someone who can edit LorePort\'s settings to connect it.') }}</p>
                    @endif
                </div>
            </ui-card-panel>
        @elseif ($data['error'] ?? null)
            <ui-alert variant="error" heading="{{ __('LorePort didn\'t answer') }}">
                <p class="mt-1" v-pre>{{ $data['error'] }}</p>
                <p class="mt-1">{{ ($data['status'] ?? 0) === 401 ? __('The key may have been revoked: disconnect below and connect with a new one.') : __('Signups are kept and sent once LorePort is back.') }}</p>
            </ui-alert>
        @else
            <ui-card-panel heading="{{ __('Connection') }}">
                <div class="space-y-2 p-2 text-sm">
                    <p>{{ __('Connected to LorePort account') }} <strong v-pre>{{ $data['account'] ?? '' }}</strong>.</p>
                    @if ($needs)
                        <p class="text-amber-700 dark:text-amber-400" v-pre>{{ __('This key is missing: :list. Add them to the key in LorePort (Settings → API and webhooks).', ['list' => implode(', ', $needs)]) }}</p>
                    @endif
                    @if (in_array('dashboard:embed', $abilities, true))
                        <p class="text-gray-600 dark:text-gray-400" v-pre>{{ __('Dashboard, Newsletters, Subscribers and Books (in the LorePort section of the nav) are LorePort\'s own pages. The key\'s website in LorePort must be :url.', ['url' => $siteUrl]) }}</p>
                    @endif
                </div>
            </ui-card-panel>
        @endif

        @if ($configured && $canConnect)
            <ui-card-panel heading="{{ __('Disconnect') }}">
                <div class="space-y-3 p-2 text-sm">
                    @if ($source === 'env')
                        <p>{{ __('This site is connected through LOREPORT_API_KEY in .env. To disconnect, remove it from .env (and revoke the key in LorePort under Settings → API and webhooks).') }}</p>
                    @else
                        <p>{{ __('To connect this site to a different LorePort account or pen name. The key and the list choices in Settings are removed, and signups still waiting to reach LorePort are dropped (they belong to this account). Forms and the popup are hidden until you connect again.') }}</p>
                        <form method="POST" action="{{ cp_route('loreport.disconnect') }}" onsubmit="return confirm('{{ __('Disconnect this site from LorePort?') }}')" class="space-y-3">
                            <input type="hidden" name="_token" value="{{ csrf_token() }}">
                            <label class="flex items-center gap-2"><input type="checkbox" name="revoke" value="1" checked> {{ __('Also revoke this key in LorePort, so it stops working everywhere') }}</label>
                            <ui-button type="submit" variant="danger" text="{{ __('Disconnect from LorePort') }}"></ui-button>
                        </form>
                    @endif
                </div>
            </ui-card-panel>
        @endif

        @if ($proxyWarning)
            <ui-alert variant="warning" heading="{{ __('Readers\' addresses can\'t be seen') }}">
                <p class="mt-1">{{ __('This site is behind a proxy that Laravel doesn\'t trust, so every reader seems to come from the proxy\'s address. Signup limits then apply to all readers together, and consent records hold the proxy\'s address. Trust the proxy in bootstrap/app.php, for example ->withMiddleware(fn ($middleware) => $middleware->trustProxies(at: \'*\')) if only the proxy can reach the site.') }}</p>
            </ui-alert>
        @endif

        @if ($waiting > 0)
            <ui-alert variant="warning" heading="{{ trans_choice(':count signup is waiting to be sent|:count signups are waiting to be sent', $waiting, ['count' => $waiting]) }}">
                <p class="mt-1">{{ __('LorePort couldn\'t be reached when they came in. They\'re retried automatically for up to a week (run the scheduler, or they go out with the next signup).') }}</p>
            </ui-alert>
        @endif

        <ui-card-panel heading="{{ __('Signup forms') }}">
            <div class="space-y-3 p-2 text-sm">
                <p>{{ __('A form with the default list (chosen in Settings):') }} <code v-pre>@{{ loreport:form }}</code></p>
                <p>{{ __('A particular list, on one line, with a heading:') }} <code v-pre>@{{ loreport:form list="LIST_ID" layout="inline" title="Get the next chapter first" }}</code></p>
                <p>{{ __('A list chosen on each entry: add a "LorePort list" field to the blueprint (say, newsletter_list), then:') }} <code v-pre>@{{ loreport:form :list="newsletter_list" }}</code></p>
                <p>{{ __('Tag the readers who sign up there (the book page, say):') }} <code v-pre>@{{ loreport:form tags="Starling Gambit page" }}</code></p>
                <p>{{ __('Let editors place forms in the content: in a Bard or Replicator field, add a set that imports the "LorePort signup form" fieldset, then show it in the field\'s loop with') }} <code v-pre>@{{ loreport:set }}</code></p>
                <p class="text-gray-600 dark:text-gray-400">{{ __('Other options: description, button, name="false", style="plain", class. Readers tick a consent box with the list\'s wording; the form works without JavaScript and on cached pages.') }}</p>
            </div>
        </ui-card-panel>

        <ui-card-panel heading="{{ __('Popup') }}">
            <div class="space-y-3 p-2 text-sm">
                <p>{{ __('Put the popup in your layout once:') }} <code v-pre>@{{ loreport:popup }}</code></p>
                <p>{{ __('Open it from any button or link:') }} <code v-pre>@{{ loreport:popup_button text="Get the newsletter" }}</code> <code v-pre>&lt;button data-loreport-open&gt;</code> <code v-pre>&lt;a href="#loreport-popup"&gt;</code></p>
                <p>{{ __('Its heading, description and delay come from Settings (Popup), or from the tag:') }} <code v-pre>@{{ loreport:popup title="Join the newsletter" delay="20" }}</code></p>
                <p class="text-gray-600 dark:text-gray-400">{{ __('With a delay (or "when they move to leave") it opens on its own: phones and tablets wait longer and never on the first page, and it stays away a week after someone closes it and a year after they sign up (all set in Settings → Popup). hash="newsletter" opens it at /#newsletter. It takes its background from your page; set --loreport-popup-bg to choose one. To see it, add ?loreport_popup=preview to any page\'s address.') }}</p>
            </div>
        </ui-card-panel>

        <ui-card-panel heading="{{ __('Statamic forms') }}">
            <div class="space-y-2 p-2 text-sm">
                <p>{{ __('Add a checkbox or toggle (say, "subscribe") to any form, then choose the form, its list and that field in Settings. Only people who tick it are signed up.') }}</p>
                @if (\LorePort\Statamic\Signups\Turnstile::on())
                    <p class="text-amber-700 dark:text-amber-400">{{ __('Turnstile is on: put') }} <code v-pre>@{{ loreport:turnstile }}</code> {{ __('inside each of these forms, or nobody is signed up from them.') }}</p>
                @endif
                @if ($importForms !== [] && $canEditSettings)
                    <p class="font-medium">{{ __('People who sent a form before it was connected') }}</p>
                    <p class="text-gray-600 dark:text-gray-400">{{ __('Sends everyone who ticked the box to the form\'s list in LorePort (the key needs the "Import" permission). Running it again changes nothing for people already there.') }}</p>
                    @foreach ($importForms as $handle => $importForm)
                        <form method="POST" action="{{ cp_route('loreport.forms.import') }}" class="flex flex-wrap items-center gap-2">
                            <input type="hidden" name="_token" value="{{ csrf_token() }}">
                            <input type="hidden" name="form" value="{{ $handle }}">
                            <span v-pre>{{ trans_choice(':form: :count person ticked the box (list: :list)|:form: :count people ticked the box (list: :list)', $importForm['people'], ['form' => $importForm['title'], 'count' => $importForm['people'], 'list' => $importForm['list_name']]) }}</span>
                            @if ($importForm['people'] > 0)
                                <select name="status" class="rounded border border-gray-300 px-2 py-1 text-sm dark:border-gray-700 dark:bg-gray-900">
                                    <option value="unconfirmed">{{ __('Add them as waiting to confirm (no email is sent)') }}</option>
                                    <option value="subscribed">{{ __('Add them as subscribed: ticking the box was enough') }}</option>
                                </select>
                                <ui-button type="submit" size="sm" text="{{ __('Import') }}"></ui-button>
                            @endif
                        </form>
                    @endforeach
                @endif
            </div>
        </ui-card-panel>

        <ui-card-panel heading="{{ __('Books') }}">
            <div class="space-y-3 p-2 text-sm">
                @if (! $books['enabled'])
                    <p>{{ __('Show your books and series from LorePort on this site, kept up to date as you edit them in LorePort: turn on "Show my books" in Settings (Books).') }}</p>
                @else
                    @php
                        $state = $books['state'];
                    @endphp
                    @if ($state['synced_at'])
                        <p v-pre>{{ __(':books books and :series series from LorePort, last copied :when.', ['books' => $state['books'], 'series' => $state['series'], 'when' => \Illuminate\Support\Carbon::createFromTimestamp($state['synced_at'])->diffForHumans()]) }}</p>
                    @else
                        <p>{{ __('Not copied yet.') }}</p>
                    @endif
                    @if ($state['error'] !== '')
                        <p class="text-red-700 dark:text-red-400" v-pre>{{ __('The last check failed: :error', ['error' => $state['error']]) }}</p>
                    @endif
                    @if ($books['registered'])
                        <p class="text-gray-600 dark:text-gray-400">{{ __('Changes reach this site within moments, and everything is checked every three hours (with the scheduler running).') }}</p>
                    @else
                        <p class="text-amber-700 dark:text-amber-400" v-pre>{{ __('LorePort can\'t tell this site about changes yet:') }} {{ $books['webhook_error'] ?: __('not registered.') }} {{ __('The key\'s website in LorePort must be :url, and LorePort must be able to reach :address. Until then the books are checked every three hours.', ['url' => $siteUrl, 'address' => $books['webhook_url']]) }}</p>
                    @endif
                    <form method="POST" action="{{ cp_route('loreport.books.sync') }}">
                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                        <ui-button type="submit" text="{{ __('Sync now') }}"></ui-button>
                    </form>
                    <p>{{ __('Every book, as a grid of covers:') }} <code v-pre>@{{ loreport:books }}</code> <code v-pre>@{{ loreport:books series="the-drowned-coast" limit="3" link="/books/[slug]" }}</code></p>
                    <p>{{ __('One book, the featured one, or a book\'s whole page (praise, signup form, sample, series and mood boards, as set up in LorePort):') }} <code v-pre>@{{ loreport:book slug="the-starling-gambit" }}</code> <code v-pre>@{{ loreport:featured_book }}</code> <code v-pre>@{{ loreport:book_page :slug="segment_2" }}</code></p>
                    <p>{{ __('A series, or every series:') }} <code v-pre>@{{ loreport:series slug="the-drowned-coast" }}</code> <code v-pre>@{{ loreport:all_series }}</code></p>
                    <p>{{ __('Progress bars for the books you share how they\'re going (checked every hour), and your press kit (every three hours):') }} <code v-pre>@{{ loreport:progress }}</code> <code v-pre>@{{ loreport:progress book="the-ember-crown" words="true" }}</code> <code v-pre>@{{ loreport:press_kit }}</code></p>
                    <p class="text-gray-600 dark:text-gray-400">{{ __('Use any of them as a pair for your own markup, for example') }} <code v-pre>@{{ loreport:books }}&lt;h3&gt;@{{ title }}&lt;/h3&gt;@{{ /loreport:books }}</code>. {{ __('Pages show this site\'s own copy and never wait on LorePort.') }}</p>
                @endif
            </div>
        </ui-card-panel>

        @if (! empty($data['lists']))
            <ui-card-panel heading="{{ __('Your lists') }}">
                <ui-table>
                    <ui-table-columns>
                        <ui-table-column>{{ __('List') }}</ui-table-column>
                        <ui-table-column class="text-right">{{ __('Subscribed') }}</ui-table-column>
                        <ui-table-column>{{ __('List ID (for list="...")') }}</ui-table-column>
                    </ui-table-columns>
                    <ui-table-rows>
                        @foreach ($data['lists'] as $list)
                            <ui-table-row>
                                <ui-table-cell>
                                    <span class="font-medium" v-pre>{{ $list['name'] }}</span>
                                    @if ($defaultList === $list['id'])
                                        <ui-badge size="sm" color="purple" text="{{ __('Default') }}"></ui-badge>
                                    @endif
                                </ui-table-cell>
                                <ui-table-cell class="text-right tabular-nums">{{ isset($list['counts']['subscribed']) ? number_format((int) $list['counts']['subscribed']) : '—' }}</ui-table-cell>
                                <ui-table-cell><code class="text-xs" v-pre>{{ $list['id'] }}</code></ui-table-cell>
                            </ui-table-row>
                        @endforeach
                    </ui-table-rows>
                </ui-table>
            </ui-card-panel>
        @endif
    </div>
@endsection
