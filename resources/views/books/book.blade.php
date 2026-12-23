{{-- One book: cover, title, series, tagline, pitch or blurb, buy buttons. Variables: $book, $featured, $heading (h2|h3), $cssUrl. --}}
@include('loreport::books._css')
@php
    $level = in_array($heading ?? 'h2', ['h2', 'h3'], true) ? ($heading ?? 'h2') : 'h2';
    $link = ($book['link'] ?? '') !== '' && empty($noLink) ? $book['link'] : '';
@endphp
<article class="loreport-book{{ $featured ? ' loreport-book--featured' : '' }}">
    <div class="loreport-book__cover">
        @if ($link)<a href="{{ $link }}">@endif
        @include('loreport::books._cover', ['alt' => ''])
        @if ($link)</a>@endif
    </div>
    <div class="loreport-book__details">
        @if ($book['series_line'] !== '')
            <p class="loreport-book__series">{{ $book['series_line'] }}</p>
        @endif
        <{{ $level }} class="loreport-book__title">@if ($link)<a href="{{ $link }}">{{ $book['title'] }}</a>@else{{ $book['title'] }}@endif</{{ $level }}>
        @if ($book['subtitle'] !== '')
            <p class="loreport-book__subtitle">{{ $book['subtitle'] }}</p>
        @endif
        @if ($book['tagline'] !== '')
            <p class="loreport-book__tagline">{{ $book['tagline'] }}</p>
        @endif
        @if ($book['upcoming'])
            <p class="loreport-book__soon">{{ __('Coming :date', ['date' => \Illuminate\Support\Carbon::parse($book['release_date'])->isoFormat('LL')]) }}</p>
        @endif
        @if ($book['pitch'] !== '' && ! $featured)
            <div class="loreport-book__about">{!! '<p>'.nl2br(e($book['pitch']), false).'</p>' !!}</div>
        @elseif ($book['about_html'] !== '')
            {{-- Filtered to plain formatting tags when it was copied (Books\Html). --}}
            <div class="loreport-book__about">{!! $book['about_html'] !!}</div>
        @endif
        @if ($book['buttons'])
            <p class="loreport-book__buttons">
                @foreach ($book['buttons'] as $button)
                    <a class="loreport-book__button button" href="{{ $button['url'] }}" rel="noopener">{{ $button['label'] }}</a>
                @endforeach
            </p>
        @endif
    </div>
</article>
