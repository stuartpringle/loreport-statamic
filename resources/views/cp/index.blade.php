@extends('statamic::layout')
@section('title', 'LorePort')

{{--
    Statamic compiles this page's HTML as a Vue template, so anything that
    comes from LorePort (list names, subjects) is wrapped in v-pre: a "{{"
    in a newsletter subject must stay text, not become template code.
--}}
@php
    $fmt = fn ($n) => $n === null ? '—' : number_format((int) $n);
    $statusColor = ['sent' => 'green', 'sending' => 'sky', 'scheduled' => 'amber', 'draft' => 'default'];
    $abilities = $data['abilities'] ?? [];
@endphp

@section('content')
    <ui-header title="LorePort" icon="mail">
        @if ($configured)
            <ui-button href="{{ cp_route('loreport.index') }}?refresh=1" icon="sync" text="{{ __('Refresh') }}"></ui-button>
        @endif
        @if ($canEditSettings && $settingsUrl)
            <ui-button href="{{ $settingsUrl }}" icon="cog" text="{{ __('Settings') }}"></ui-button>
        @endif
        <ui-button href="{{ cp_route('loreport.subscribers.index') }}" icon="users" text="{{ __('Subscribers') }}"></ui-button>
        <ui-button href="{{ $loreportUrl }}/dashboard" target="_blank" variant="primary" icon-append="external-link" text="{{ __('Open LorePort') }}"></ui-button>
    </ui-header>

    <div class="space-y-6">
        @if (! $configured)
            <ui-alert variant="warning" heading="{{ __('Add your LorePort API key') }}">
                <p class="mt-1">{{ __('In LorePort, go to Settings → API and webhooks and create a key with the "lists:read" and "signups:write" permissions (add "newsletters:read" to see newsletter results here). Then add it to this site\'s .env file:') }}</p>
                <pre class="mt-2 rounded bg-gray-100 dark:bg-gray-900 px-3 py-2 font-mono text-sm" v-pre>LOREPORT_API_KEY=lp_...</pre>
            </ui-alert>
        @elseif ($data['error'] ?? null)
            <ui-alert variant="error" heading="{{ __('LorePort didn\'t answer') }}">
                <p class="mt-1" v-pre>{{ $data['error'] }}</p>
                <p class="mt-1">{{ $data['status'] === 401 ? __('Check LOREPORT_API_KEY in .env: the key may have been revoked.') : __('Signups are kept and sent once LorePort is back.') }}</p>
            </ui-alert>
        @endif

        @if ($waiting > 0)
            <ui-alert variant="warning" heading="{{ trans_choice(':count signup is waiting to be sent|:count signups are waiting to be sent', $waiting, ['count' => $waiting]) }}">
                <p class="mt-1">{{ __('LorePort couldn\'t be reached when they came in. They\'re retried automatically for up to a week (run the scheduler, or they go out with the next signup).') }}</p>
            </ui-alert>
        @endif

        @if ($configured && $data && ! ($data['error'] ?? null))
            @if (! $defaultList && $formCount === 0)
                <ui-alert heading="{{ __('Almost ready') }}">
                    <p class="mt-1">{{ __('Choose a default list in Settings, then add a form to a template:') }} <code v-pre>@{{ loreport:form }}</code></p>
                </ui-alert>
            @endif

            <ui-card-panel heading="{{ __('Lists') }}">
                @if ($data['account'] !== '')
                    <p class="px-2 pb-2 text-sm text-gray-600 dark:text-gray-400">{{ __('LorePort account:') }} <span class="font-medium" v-pre>{{ $data['account'] }}</span></p>
                @endif
                @if (count($data['lists']) === 0)
                    <p class="p-2 text-sm text-gray-600 dark:text-gray-400">{{ __('No lists yet. Create one in LorePort.') }}</p>
                @else
                    <ui-table>
                        <ui-table-columns>
                            <ui-table-column>{{ __('List') }}</ui-table-column>
                            <ui-table-column class="text-right">{{ __('Subscribed') }}</ui-table-column>
                            <ui-table-column class="text-right">{{ __('Awaiting confirmation') }}</ui-table-column>
                            <ui-table-column class="text-right">{{ __('Unsubscribed') }}</ui-table-column>
                            <ui-table-column>{{ __('List ID') }}</ui-table-column>
                        </ui-table-columns>
                        <ui-table-rows>
                            @foreach ($data['lists'] as $list)
                                <ui-table-row>
                                    <ui-table-cell>
                                        <span class="inline-flex items-center gap-2">
                                            <span class="inline-block size-3 rounded-full" style="background: {{ $list['color'] ?? '#e5e7eb' }}"></span>
                                            <span class="font-medium" v-pre>{{ $list['name'] }}</span>
                                            @if ($defaultList === $list['id'])
                                                <ui-badge size="sm" color="purple" text="{{ __('Default') }}"></ui-badge>
                                            @endif
                                        </span>
                                    </ui-table-cell>
                                    <ui-table-cell class="text-right tabular-nums">{{ $fmt($list['counts']['subscribed'] ?? null) }}</ui-table-cell>
                                    <ui-table-cell class="text-right tabular-nums">{{ $fmt($list['counts']['pending'] ?? null) }}</ui-table-cell>
                                    <ui-table-cell class="text-right tabular-nums">{{ $fmt($list['counts']['unsubscribed'] ?? null) }}</ui-table-cell>
                                    <ui-table-cell><code class="text-xs text-gray-600 dark:text-gray-400" v-pre>{{ $list['id'] }}</code></ui-table-cell>
                                </ui-table-row>
                            @endforeach
                        </ui-table-rows>
                    </ui-table>
                @endif
            </ui-card-panel>

            <ui-card-panel heading="{{ __('Recent newsletters') }}">
                @if ($data['newsletters'] === null)
                    <p class="p-2 text-sm text-gray-600 dark:text-gray-400">{{ __('To see newsletters and their results here, give the API key the "newsletters:read" permission in LorePort.') }}</p>
                @elseif (count($data['newsletters']) === 0)
                    <p class="p-2 text-sm text-gray-600 dark:text-gray-400">{{ __('No newsletters yet.') }}</p>
                @else
                    <ui-table>
                        <ui-table-columns>
                            <ui-table-column>{{ __('Subject') }}</ui-table-column>
                            <ui-table-column>{{ __('Status') }}</ui-table-column>
                            <ui-table-column class="text-right">{{ __('Sent') }}</ui-table-column>
                            <ui-table-column class="text-right">{{ __('Opened by') }}</ui-table-column>
                            <ui-table-column class="text-right">{{ __('Clicked by') }}</ui-table-column>
                            <ui-table-column class="text-right">{{ __('Unsubscribed') }}</ui-table-column>
                            <ui-table-column class="text-right">{{ __('Bounced') }}</ui-table-column>
                            <ui-table-column class="text-right">{{ __('Spam') }}</ui-table-column>
                        </ui-table-columns>
                        <ui-table-rows>
                            @foreach ($data['newsletters'] as $newsletter)
                                @php
                                    $stats = $newsletter['stats'];
                                    $sent = $stats['sent'] ?? null;
                                    $pct = fn ($n) => $n === null ? '—' : number_format((int) $n).($sent ? ' ('.round(100 * $n / $sent).'%)' : '');
                                @endphp
                                <ui-table-row>
                                    <ui-table-cell>
                                        <div class="font-medium" v-pre>{{ $newsletter['subject'] !== '' ? $newsletter['subject'] : __('(no subject)') }}</div>
                                        <div class="text-xs text-gray-600 dark:text-gray-400" v-pre>{{ collect([$newsletter['list'], $newsletter['date'] ? \Illuminate\Support\Carbon::parse($newsletter['date'])->toFormattedDateString() : null])->filter()->implode(' · ') }}</div>
                                    </ui-table-cell>
                                    <ui-table-cell><ui-badge size="sm" color="{{ $statusColor[$newsletter['status']] ?? 'default' }}" text="{{ ucfirst($newsletter['status']) }}"></ui-badge></ui-table-cell>
                                    <ui-table-cell class="text-right tabular-nums">{{ $fmt($sent) }}</ui-table-cell>
                                    <ui-table-cell class="text-right tabular-nums">{{ $stats ? $pct($stats['opened_by'] ?? null) : '—' }}</ui-table-cell>
                                    <ui-table-cell class="text-right tabular-nums">{{ $stats ? $pct($stats['clicked_by'] ?? null) : '—' }}</ui-table-cell>
                                    <ui-table-cell class="text-right tabular-nums">{{ $stats ? $fmt($stats['unsubscribed'] ?? null) : '—' }}</ui-table-cell>
                                    <ui-table-cell class="text-right tabular-nums">{{ $stats ? $fmt($stats['bounced'] ?? null) : '—' }}</ui-table-cell>
                                    <ui-table-cell class="text-right tabular-nums {{ ($stats['complained'] ?? 0) > 0 ? 'text-red-600' : '' }}">{{ $stats ? $fmt($stats['complained'] ?? null) : '—' }}</ui-table-cell>
                                </ui-table-row>
                            @endforeach
                        </ui-table-rows>
                    </ui-table>
                    <p class="px-2 pt-3 text-xs text-gray-600 dark:text-gray-400">{{ __('"Opened by" shows a dash when open tracking was off for that newsletter.') }}</p>
                @endif
            </ui-card-panel>

            @if ($data['usage'])
                <ui-card-panel heading="{{ __('Plan and usage') }}">
                    <div class="grid gap-4 p-2 sm:grid-cols-3 text-sm">
                        <div>
                            <div class="text-gray-600 dark:text-gray-400">{{ __('Plan') }}</div>
                            <div class="text-lg font-medium" v-pre>{{ $data['usage']['plan']['name'] ?? '—' }}</div>
                        </div>
                        <div>
                            <div class="text-gray-600 dark:text-gray-400">{{ __('Subscribers') }}</div>
                            <div class="text-lg font-medium tabular-nums">{{ $fmt($data['usage']['subscribers']['used'] ?? null) }}@if (isset($data['usage']['subscribers']['limit'])) <span class="text-sm text-gray-500">/ {{ $fmt($data['usage']['subscribers']['limit']) }}</span>@endif</div>
                        </div>
                        <div>
                            <div class="text-gray-600 dark:text-gray-400">{{ __('Emails this month') }}</div>
                            <div class="text-lg font-medium tabular-nums">{{ $fmt($data['usage']['emails_this_month']['used'] ?? null) }}@if (isset($data['usage']['emails_this_month']['limit'])) <span class="text-sm text-gray-500">/ {{ $fmt($data['usage']['emails_this_month']['limit']) }}</span>@endif</div>
                        </div>
                    </div>
                </ui-card-panel>
            @endif

            <ui-card-panel heading="{{ __('Using LorePort on this site') }}">
                <div class="space-y-3 p-2 text-sm">
                    <p>{{ __('A signup form with the default list:') }} <code v-pre>@{{ loreport:form }}</code></p>
                    <p>{{ __('A particular list, in one line, with a heading:') }} <code v-pre>@{{ loreport:form list="LIST_ID" layout="inline" title="Get the next chapter first" }}</code></p>
                    <p>{{ __('A list chosen on each entry: add a "LorePort list" field to the blueprint (say, newsletter_list), then:') }} <code v-pre>@{{ loreport:form :list="newsletter_list" }}</code></p>
                    <p>{{ __('Statamic forms: add a checkbox or toggle field (say, "subscribe") to the form, then pick the form, list and field in Settings. Only people who tick it are signed up.') }}</p>
                    @if (! in_array('newsletters:read', $abilities, true) || ! in_array('signups:write', $abilities, true))
                        <p class="text-gray-600 dark:text-gray-400" v-pre>{{ __('This key has: :abilities.', ['abilities' => implode(', ', $abilities) ?: __('no permissions')]) }}</p>
                    @endif
                    <p class="text-xs text-gray-600 dark:text-gray-400">{{ __('Figures are from') }} {{ \Illuminate\Support\Carbon::parse($data['checked_at'])->diffForHumans() }}.</p>
                </div>
            </ui-card-panel>
        @endif
    </div>
@endsection
