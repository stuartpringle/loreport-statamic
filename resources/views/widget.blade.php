{{-- Dashboard widget. Text from LorePort is in v-pre: the widget is compiled as a Vue template. --}}
@php
    $statusColor = ['subscribed' => 'green', 'pending' => 'amber', 'unsubscribed' => 'default'];
    $statusText = ['subscribed' => __('Subscribed'), 'pending' => __('Awaiting confirmation'), 'unsubscribed' => __('Unsubscribed')];
    $lists = $overview['lists'] ?? [];
    $total = fn ($key) => array_sum(array_map(fn ($l) => (int) ($l['counts'][$key] ?? 0), $lists));
@endphp
<ui-widget title="{{ __('Newsletter') }}" icon="mail" href="{{ $pageUrl }}">
    <div class="px-4.5 py-3 text-sm">
        @if (! $configured)
            <p class="text-gray-600 dark:text-gray-400">{{ __('Add LOREPORT_API_KEY to .env to connect LorePort.') }}</p>
        @elseif ($overview['error'] ?? null)
            <p class="text-red-600" v-pre>{{ __('LorePort didn\'t answer:') }} {{ $overview['error'] }}</p>
        @else
            <div class="grid grid-cols-2 gap-3 pb-3">
                <div>
                    <div class="text-2xl font-medium tabular-nums">{{ number_format($total('subscribed')) }}</div>
                    <div class="text-xs text-gray-600 dark:text-gray-400">{{ trans_choice('subscribed on :count list|subscribed across :count lists', count($lists), ['count' => count($lists)]) }}</div>
                </div>
                <div>
                    <div class="text-2xl font-medium tabular-nums">{{ number_format($total('pending')) }}</div>
                    <div class="text-xs text-gray-600 dark:text-gray-400">{{ __('awaiting confirmation') }}</div>
                </div>
            </div>

            @if ($recent === null)
                <p class="border-t border-gray-200 pt-3 text-xs text-gray-600 dark:border-gray-700 dark:text-gray-400">{{ __('To see the newest subscribers here, give the API key the "subscribers:read" permission in LorePort.') }}</p>
            @elseif (count($recent) === 0)
                <p class="border-t border-gray-200 pt-3 text-gray-600 dark:border-gray-700 dark:text-gray-400">{{ __('No subscribers yet.') }}</p>
            @else
                <div class="border-t border-gray-200 pt-2 dark:border-gray-700">
                    <div class="pb-1 text-xs font-medium text-gray-600 dark:text-gray-400">{{ __('Newest subscribers') }}</div>
                    <ul class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($recent as $person)
                            <li class="flex items-center justify-between gap-3 py-1.5">
                                <span class="min-w-0">
                                    <span class="block truncate" v-pre>{{ $person['email'] }}</span>
                                    <span class="block truncate text-xs text-gray-500" v-pre>{{ collect($person['lists'])->pluck('name')->implode(', ') }}</span>
                                </span>
                                <span class="flex shrink-0 items-center gap-2">
                                    <ui-badge size="sm" color="{{ $statusColor[$person['status']] ?? 'default' }}" text="{{ $statusText[$person['status']] ?? $person['status'] }}"></ui-badge>
                                    <span class="text-xs text-gray-500 tabular-nums">{{ $person['joined'] ? \Illuminate\Support\Carbon::parse($person['joined'])->diffForHumans(short: true) : '' }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    <a href="{{ $subscribersUrl }}" class="mt-2 inline-block text-xs text-blue-600 hover:underline dark:text-blue-400">{{ __('All subscribers') }} →</a>
                </div>
            @endif
        @endif
    </div>
</ui-widget>
