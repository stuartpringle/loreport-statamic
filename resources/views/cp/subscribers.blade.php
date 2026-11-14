@extends('statamic::layout')
@section('title', __('Subscribers'))

{{-- Compiled as a Vue template by Statamic: anything from LorePort is in v-pre. --}}
@php
    $statusColor = ['subscribed' => 'green', 'pending' => 'amber', 'unsubscribed' => 'default'];
    $statusText = ['subscribed' => __('Subscribed'), 'pending' => __('Awaiting confirmation'), 'unsubscribed' => __('Unsubscribed')];
    $meta = $result['meta'] ?? [];
    $query = fn (array $extra) => cp_route('loreport.subscribers.index').'?'.http_build_query(array_filter($extra + $filters));
@endphp

@section('content')
    <ui-header title="{{ __('Subscribers') }}" icon="users">
        <ui-button href="{{ cp_route('loreport.index') }}" text="{{ __('Overview') }}"></ui-button>
    </ui-header>

    <div class="space-y-6">
        @if (session('loreport_success'))
            <ui-alert variant="success"><span v-pre>{{ session('loreport_success') }}</span></ui-alert>
        @endif
        @if (session('loreport_error'))
            <ui-alert variant="error"><span v-pre>{{ session('loreport_error') }}</span></ui-alert>
        @endif
        @if ($errors->any())
            <ui-alert variant="error"><span v-pre>{{ $errors->first() }}</span></ui-alert>
        @endif

        @if (! $configured)
            <ui-alert variant="warning" heading="{{ __('Add your LorePort API key') }}">
                <p class="mt-1">{{ __('Add LOREPORT_API_KEY to this site\'s .env file. To see subscribers here, the key needs the "subscribers:read" permission (and "subscribers:write" to make changes).') }}</p>
            </ui-alert>
        @elseif (! $result['ok'])
            <ui-alert variant="error" heading="{{ $result['status'] === 403 ? __('This API key can\'t read subscribers') : __('LorePort didn\'t answer') }}">
                <p class="mt-1" v-pre>{{ $result['status'] === 403 ? __('In LorePort, go to Settings → API and webhooks and give the key the "subscribers:read" permission (and "subscribers:write" to make changes here).') : $result['error'] }}</p>
            </ui-alert>
        @else
            <ui-card-panel heading="{{ __('Find people') }}">
                <form method="GET" action="{{ cp_route('loreport.subscribers.index') }}" class="flex flex-wrap items-end gap-3 p-2">
                    <label class="flex min-w-56 flex-1 flex-col gap-1 text-sm">
                        <span class="font-medium">{{ __('Email or name') }}</span>
                        <input type="search" name="search" value="{{ $filters['search'] }}" class="rounded-lg border border-gray-300 bg-white px-3 py-2 dark:border-gray-700 dark:bg-gray-900" placeholder="{{ __('Search') }}">
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="font-medium">{{ __('List') }}</span>
                        <select v-pre name="list" class="rounded-lg border border-gray-300 bg-white px-3 py-2 dark:border-gray-700 dark:bg-gray-900">
                            <option value="">{{ __('All lists') }}</option>
                            @foreach ($lists as $list)
                                <option value="{{ $list['id'] }}" @selected($filters['list'] === $list['id'])>{{ $list['name'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="font-medium">{{ __('Status') }}</span>
                        <select name="status" class="rounded-lg border border-gray-300 bg-white px-3 py-2 dark:border-gray-700 dark:bg-gray-900">
                            <option value="">{{ __('Any status') }}</option>
                            @foreach ($statusText as $value => $text)
                                <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </label>
                    <ui-button type="submit" variant="primary" text="{{ __('Search') }}"></ui-button>
                    @if (array_filter($filters))
                        <ui-button href="{{ cp_route('loreport.subscribers.index') }}" variant="ghost" text="{{ __('Clear') }}"></ui-button>
                    @endif
                </form>
            </ui-card-panel>

            <ui-card-panel heading="{{ trans_choice(':count person|:count people', (int) ($meta['total'] ?? count($rows)), ['count' => number_format((int) ($meta['total'] ?? count($rows)))]) }}">
                @if (count($rows) === 0)
                    <p class="p-2 text-sm text-gray-600 dark:text-gray-400">{{ array_filter($filters) ? __('Nobody matches.') : __('No subscribers yet.') }}</p>
                @else
                    <ui-table>
                        <ui-table-columns>
                            <ui-table-column>{{ __('Email') }}</ui-table-column>
                            <ui-table-column>{{ __('Lists') }}</ui-table-column>
                            <ui-table-column>{{ __('Status') }}</ui-table-column>
                            <ui-table-column class="text-right">{{ __('Opened') }}</ui-table-column>
                            <ui-table-column class="text-right">{{ __('Clicks') }}</ui-table-column>
                            <ui-table-column>{{ __('Joined') }}</ui-table-column>
                        </ui-table-columns>
                        <ui-table-rows>
                            @foreach ($rows as $row)
                                <ui-table-row>
                                    <ui-table-cell>
                                        <a href="{{ cp_route('loreport.subscribers.show', $row['id']) }}" class="font-medium text-blue-600 hover:underline dark:text-blue-400" v-pre>{{ $row['email'] }}</a>
                                        @if ($row['name'])<div class="text-xs text-gray-600 dark:text-gray-400" v-pre>{{ $row['name'] }}</div>@endif
                                    </ui-table-cell>
                                    <ui-table-cell>
                                        <span class="flex flex-wrap gap-1">
                                            @foreach ($row['lists'] as $membership)
                                                <span class="rounded-full border border-gray-200 px-2 py-0.5 text-xs dark:border-gray-700 {{ $membership['status'] === 'unsubscribed' ? 'line-through opacity-60' : '' }}" title="{{ $statusText[$membership['status']] ?? '' }}" v-pre>{{ $membership['name'] }}</span>
                                            @endforeach
                                        </span>
                                    </ui-table-cell>
                                    <ui-table-cell><ui-badge size="sm" color="{{ $statusColor[$row['status']] }}" text="{{ $statusText[$row['status']] }}"></ui-badge></ui-table-cell>
                                    <ui-table-cell class="text-right tabular-nums">{{ $row['opens'] ?? '—' }}</ui-table-cell>
                                    <ui-table-cell class="text-right tabular-nums">{{ $row['clicks'] ?? '—' }}</ui-table-cell>
                                    <ui-table-cell class="whitespace-nowrap text-sm">{{ $row['joined'] ? \Illuminate\Support\Carbon::parse($row['joined'])->toFormattedDateString() : '' }}</ui-table-cell>
                                </ui-table-row>
                            @endforeach
                        </ui-table-rows>
                    </ui-table>

                    @if ($page > 1 || ($meta['has_more'] ?? false))
                        <div class="flex items-center justify-between px-2 pt-4 text-sm">
                            @if ($page > 1)
                                <ui-button href="{{ $query(['page' => $page - 1]) }}" size="sm" text="← {{ __('Newer') }}"></ui-button>
                            @else
                                <span></span>
                            @endif
                            <span class="text-gray-600 dark:text-gray-400">{{ __('Page :page', ['page' => $page]) }}</span>
                            @if ($meta['has_more'] ?? false)
                                <ui-button href="{{ $query(['page' => $page + 1]) }}" size="sm" text="{{ __('Older') }} →"></ui-button>
                            @else
                                <span></span>
                            @endif
                        </div>
                    @endif
                @endif
            </ui-card-panel>

            @if ($canManage)
                <ui-card-panel heading="{{ __('Add someone') }}">
                    <form method="POST" action="{{ cp_route('loreport.subscribers.store') }}" class="grid gap-4 p-2 text-sm md:grid-cols-3">
                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                        <label class="flex flex-col gap-1">
                            <span class="font-medium">{{ __('Email') }}</span>
                            <input type="email" name="email" required value="{{ old('email') }}" class="rounded-lg border border-gray-300 bg-white px-3 py-2 dark:border-gray-700 dark:bg-gray-900">
                        </label>
                        <label class="flex flex-col gap-1">
                            <span class="font-medium">{{ __('Name') }} <span class="font-normal text-gray-500">{{ __('(optional)') }}</span></span>
                            <input type="text" name="name" value="{{ old('name') }}" class="rounded-lg border border-gray-300 bg-white px-3 py-2 dark:border-gray-700 dark:bg-gray-900">
                        </label>
                        <label class="flex flex-col gap-1">
                            <span class="font-medium">{{ __('List') }}</span>
                            <select v-pre name="list" required class="rounded-lg border border-gray-300 bg-white px-3 py-2 dark:border-gray-700 dark:bg-gray-900">
                                @foreach ($lists as $list)
                                    <option value="{{ $list['id'] }}" @selected(old('list', $defaultList) === $list['id'])>{{ $list['name'] }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div class="space-y-2 md:col-span-3">
                            <label class="flex items-start gap-2">
                                <input type="checkbox" name="consent" value="1" required class="mt-1" @checked(old('consent'))>
                                <span class="font-medium">{{ __('They agreed to receive my emails') }}</span>
                            </label>
                            <input type="text" name="consent_text" required value="{{ old('consent_text') }}" maxlength="1000" placeholder="{{ __('How they agreed, e.g. "Asked to join at the Toronto book fair, Nov 8"') }}" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 dark:border-gray-700 dark:bg-gray-900">
                            <p class="text-gray-600 dark:text-gray-400">{{ __('Canadian (CASL) and EU (GDPR) law need their consent, and a record of how you got it. Don\'t add people from a contact list or a business card unless they asked to join.') }}</p>
                            <label class="flex items-start gap-2">
                                <input type="checkbox" name="confirm" value="1" class="mt-1" @checked(old('confirm'))>
                                <span><span class="font-medium">{{ __('Ask them to confirm by email first') }}</span><br><span class="text-gray-600 dark:text-gray-400">{{ __('They\'re added once they click the link in LorePort\'s confirmation email.') }}</span></span>
                            </label>
                        </div>
                        <div class="md:col-span-3"><ui-button type="submit" variant="primary" text="{{ __('Add') }}"></ui-button></div>
                    </form>
                </ui-card-panel>
            @endif
        @endif
    </div>
@endsection
