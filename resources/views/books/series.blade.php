{{-- A series: name, description, buy buttons for the series, its books in reading order with "Start here", its mood boards. Variables: $series, $cssUrl. --}}
@include('loreport::books._css')
<section class="loreport-series">
    <h2 class="loreport-series__name">{{ $series['name'] }}</h2>
    @if ($series['description_html'] !== '')
        <div class="loreport-series__description">{!! $series['description_html'] !!}</div>
    @endif
    @if ($series['buttons'])
        <p class="loreport-book__buttons">
            @foreach ($series['buttons'] as $button)
                <a class="loreport-book__button button" href="{{ $button['url'] }}" rel="noopener">{{ $button['label'] }}</a>
            @endforeach
        </p>
    @endif
    @foreach ($series['books'] as $book)
        @if ($book['start_here'] && count($series['books']) > 1)
            <span class="loreport-series__start">{{ __('Start here') }}</span>
        @endif
        @include('loreport::books.book', ['book' => $book, 'featured' => false, 'heading' => 'h3', 'cssUrl' => null])
    @endforeach
    @if ($series['mood_boards'])
        @include('loreport::books.boards', ['boards' => $series['mood_boards'], 'heading' => 'h3', 'cssUrl' => null])
    @endif
</section>
