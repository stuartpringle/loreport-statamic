{{-- {{ loreport:books }}: covers in a grid. Variables: $books (see Books::present), $cssUrl. --}}
@include('loreport::books._css')
<div class="loreport-books loreport-books--grid">
    @foreach ($books as $book)
        <div class="loreport-books__item">
            @if ($book['link'] !== '')<a href="{{ $book['link'] }}">@endif
            @include('loreport::books._cover', ['class' => 'loreport-books__cover'])
            <span class="loreport-books__title">{{ $book['title'] }}</span>
            @if ($book['link'] !== '')</a>@endif
            @if ($book['series_line'] !== '')
                <span class="loreport-books__series">{{ $book['series_line'] }}</span>
            @endif
            @if ($book['tagline'] !== '')
                <span class="loreport-books__tagline">{{ $book['tagline'] }}</span>
            @endif
            @if ($book['buttons'])
                <span class="loreport-books__buttons">
                    @foreach ($book['buttons'] as $button)
                        <a class="loreport-books__button" href="{{ $button['url'] }}" rel="noopener">{{ $button['label'] }}</a>
                    @endforeach
                </span>
            @endif
        </div>
    @endforeach
</div>
