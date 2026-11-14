@extends('statamic::layout')
@section('title', __('Subscriber'))

{{-- Compiled as a Vue template by Statamic: anything from LorePort is in v-pre. --}}
@php
    $statusColor = ['subscribed' => 'green', 'pending' => 'amber', 'unsubscribed' => 'default'];
    $statusText = ['subscribed' => __('Subscribed'), 'pending' => __('Awaiting confirmation'), 'unsubscribed' => __('Unsubscribed')];
    $byList = collect($raw['lists'] ?? [])->keyBy('list_id');
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->toDayDateTimeString() : null;
    $field = 'rounded-lg border border-gray-300 bg-white px-3 py-2 dark:border-gray-700 dark:bg-gray-900';
@endphp

@section('content')
    <ui-header icon="user">
        <template #title><span v-pre>{{ $person['email'] }}</span></template>
        <ui-button href="{{ cp_route('loreport.subscribers.index') }}" text="← {{ __('Subscribers') }}"></ui-button>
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

        <ui-card-panel heading="{{ __('Lists') }}">
            <ui-table>
                <ui-table-columns>
                    <ui-table-column>{{ __('List') }}</ui-table-column>
                    <ui-table-column>{{ __('Status') }}</ui-table-column>
                    <ui-table-column>{{ __('How they joined') }}</ui-table-column>
                    <ui-table-column>{{ __('Dates') }}</ui-table-column>
                    @if ($canManage)<ui-table-column></ui-table-column>@endif
                </ui-table-columns>
                <ui-table-rows>
                    @foreach ($person['lists'] as $membership)
                        @php
                            $details = $byList->get($membership['id'], []);
                        @endphp
                        <ui-table-row>
                            <ui-table-cell><span class="font-medium" v-pre>{{ $membership['name'] }}</span></ui-table-cell>
                            <ui-table-cell><ui-badge size="sm" color="{{ $statusColor[$membership['status']] ?? 'default' }}" text="{{ $statusText[$membership['status']] ?? $membership['status'] }}"></ui-badge></ui-table-cell>
                            <ui-table-cell class="text-sm">{{ ['form' => __('Signup form'), 'api' => __('Website (API)'), 'import' => __('Import'), 'manual' => __('Added by the author')][$details['consent_source'] ?? ''] ?? '—' }}</ui-table-cell>
                            <ui-table-cell class="text-xs text-gray-600 dark:text-gray-400">
                                @if ($date($details['consented_at'] ?? null))<div>{{ __('Agreed') }}: {{ $date($details['consented_at']) }}</div>@endif
                                @if ($date($details['confirmed_at'] ?? null))<div>{{ __('Confirmed') }}: {{ $date($details['confirmed_at']) }}</div>@endif
                                @if ($date($details['unsubscribed_at'] ?? null))<div>{{ __('Unsubscribed') }}: {{ $date($details['unsubscribed_at']) }}</div>@endif
                            </ui-table-cell>
                            @if ($canManage)
                                <ui-table-cell class="text-right">
                                    @if ($membership['status'] !== 'unsubscribed')
                                        <form method="POST" action="{{ cp_route('loreport.subscribers.unsubscribe', $person['id']) }}" onsubmit="return confirm('{{ __('Unsubscribe them from this list?') }}')">
                                            <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                            <input type="hidden" name="list" value="{{ $membership['id'] }}">
                                            <ui-button type="submit" size="sm" variant="ghost" text="{{ __('Unsubscribe') }}"></ui-button>
                                        </form>
                                    @endif
                                </ui-table-cell>
                            @endif
                        </ui-table-row>
                    @endforeach
                </ui-table-rows>
            </ui-table>
            <p class="px-2 pt-3 text-xs text-gray-600 dark:text-gray-400">
                {{ __('Opened :opens newsletters, clicked :clicks links.', ['opens' => $person['opens'] ?? '—', 'clicks' => $person['clicks'] ?? '—']) }}
                {{ __('Joined') }} {{ $date($person['joined']) }}.
            </p>
        </ui-card-panel>

        @if ($canManage)
            <div class="grid gap-6 md:grid-cols-2">
                <ui-card-panel heading="{{ __('Details') }}">
                    <form method="POST" action="{{ cp_route('loreport.subscribers.update', $person['id']) }}" class="space-y-3 p-2 text-sm">
                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                        <label class="flex flex-col gap-1">
                            <span class="font-medium">{{ __('Email') }}</span>
                            <input type="email" name="email" required value="{{ $person['email'] }}" class="{{ $field }}">
                            <span class="text-xs text-gray-600 dark:text-gray-400">{{ __('For the same person only (a typo or their new address): they keep their lists and consent.') }}</span>
                        </label>
                        <label class="flex flex-col gap-1">
                            <span class="font-medium">{{ __('Name') }}</span>
                            <input type="text" name="name" value="{{ $person['name'] }}" class="{{ $field }}">
                        </label>
                        <ui-button type="submit" variant="primary" text="{{ __('Save') }}"></ui-button>
                    </form>
                </ui-card-panel>

                <ui-card-panel heading="{{ __('Tags') }}">
                    <div class="space-y-3 p-2 text-sm">
                        <div class="flex flex-wrap gap-2">
                            @forelse ($person['tags'] as $tag)
                                <form method="POST" action="{{ cp_route('loreport.subscribers.untag', $person['id']) }}" class="inline-flex items-center gap-1 rounded-full border border-gray-200 py-0.5 pl-2.5 pr-1 dark:border-gray-700">
                                    <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                    <input type="hidden" name="tag" value="{{ $tag }}">
                                    <span v-pre>{{ $tag }}</span>
                                    <button type="submit" class="rounded-full px-1.5 text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-800" aria-label="{{ __('Remove tag') }}">&times;</button>
                                </form>
                            @empty
                                <span class="text-gray-600 dark:text-gray-400">{{ __('No tags.') }}</span>
                            @endforelse
                        </div>
                        <form method="POST" action="{{ cp_route('loreport.subscribers.tag', $person['id']) }}" class="flex gap-2">
                            <input type="hidden" name="_token" value="{{ csrf_token() }}">
                            <input type="text" name="tag" required maxlength="100" placeholder="{{ __('Add a tag, e.g. ARC reader') }}" class="{{ $field }} flex-1">
                            <ui-button type="submit" text="{{ __('Add') }}"></ui-button>
                        </form>
                    </div>
                </ui-card-panel>
            </div>

            @if ($person['status'] !== 'unsubscribed')
                <form method="POST" action="{{ cp_route('loreport.subscribers.unsubscribe', $person['id']) }}" onsubmit="return confirm('{{ __('Unsubscribe them from every list?') }}')">
                    <input type="hidden" name="_token" value="{{ csrf_token() }}">
                    <ui-button type="submit" variant="danger" text="{{ __('Unsubscribe from every list') }}"></ui-button>
                </form>
            @endif
        @endif

        <p class="text-xs text-gray-600 dark:text-gray-400">{{ __('Their full history (each newsletter, opens and clicks) is on their page in LorePort.') }} <a href="{{ $loreportUrl }}/subscribers/{{ $person['id'] }}" target="_blank" class="text-blue-600 hover:underline dark:text-blue-400">{{ __('Open in LorePort') }} ↗</a></p>
    </div>
@endsection
