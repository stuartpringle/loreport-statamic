{{--
    The author's public Pinterest mood boards: a card for each (its cover, kept by LorePort, linking to Pinterest),
    and the board itself under "Show the board" when the author chose to show it. Nothing loads from Pinterest
    until a reader opens one. Variables: $boards (id, name, url, cover_url, embed_url), $heading (h2|h3), $cssUrl.
--}}
@include('loreport::books._css')
@php
    $level = in_array($heading ?? 'h2', ['h2', 'h3'], true) ? ($heading ?? 'h2') : 'h2';
@endphp
<section class="loreport-boards">
    <{{ $level }} class="loreport-boards__heading">{{ trans_choice('Mood board|Mood boards', count($boards)) }}</{{ $level }}>
    <div class="loreport-boards__grid">
        @foreach ($boards as $board)
            <div class="loreport-boards__board">
                <a class="loreport-boards__card" href="{{ $board['url'] }}" target="_blank" rel="noopener">
                    @if ($board['cover_url'] !== '')
                        <img src="{{ $board['cover_url'] }}" alt="" loading="lazy" decoding="async" width="400" height="300">
                    @else
                        <span class="loreport-boards__nocover" aria-hidden="true"></span>
                    @endif
                    <span class="loreport-boards__name">{{ $board['name'] }}</span>
                    <span class="loreport-boards__where">{{ __('On Pinterest') }}</span>
                </a>
                @if ($board['embed_url'] !== '')
                    <details class="loreport-boards__embed">
                        <summary>{{ __('Show the board') }}</summary>
                        <iframe src="{{ $board['embed_url'] }}" title="{{ $board['name'] }}" loading="lazy" width="100%" height="600" style="border:0" sandbox="allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox"></iframe>
                    </details>
                @endif
            </div>
        @endforeach
    </div>
</section>
