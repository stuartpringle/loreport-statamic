{{--
    {{ loreport:book_page }}: the book, then the author's sections in their order (praise, the signup form, the
    sample, the rest of the series, mood boards). Variables: $book, $sections, $form (the signup form's HTML),
    $series (with its books, or null), $cssUrl.
--}}
@include('loreport::books._css')
<div class="loreport-book-page">
    @include('loreport::books.book', ['book' => $book, 'featured' => true, 'heading' => 'h2', 'noLink' => true, 'cssUrl' => null])

    @foreach ($sections as $section)
        @if ($section === 'praise')
            <section class="loreport-book-page__section loreport-book-page__praise">
                <h2>{{ __('Praise for :title', ['title' => $book['title']]) }}</h2>
                @foreach ($book['page']['praise'] as $quote)
                    <figure class="loreport-book-page__quote">
                        <blockquote>{!! '<p>'.nl2br(e($quote['quote']), false).'</p>' !!}</blockquote>
                        @if ($quote['by'] !== '')
                            <figcaption>
                                @if ($quote['url'] !== '')
                                    <a href="{{ $quote['url'] }}" rel="noopener nofollow">{{ $quote['by'] }}</a>
                                @else
                                    {{ $quote['by'] }}
                                @endif
                            </figcaption>
                        @endif
                    </figure>
                @endforeach
            </section>
        @elseif ($section === 'join' && $form !== '')
            <section class="loreport-book-page__section loreport-book-page__join">
                <h2>{{ __('Hear about new books first') }}</h2>
                {!! $form !!}
            </section>
        @elseif ($section === 'sample' && $book['page']['sample'])
            <section class="loreport-book-page__section loreport-book-page__sample">
                <h2>{{ __('Read a sample') }}</h2>
                <details>
                    <summary>{{ $book['page']['sample']['title'] !== '' ? $book['page']['sample']['title'] : __('Read the first chapter') }}</summary>
                    <div class="loreport-book-page__chapter">
                        @if ($book['page']['sample']['title'] !== '')
                            <h3>{{ $book['page']['sample']['title'] }}</h3>
                        @endif
                        {!! $book['page']['sample']['html'] !!}
                    </div>
                </details>
            </section>
        @elseif ($section === 'series' && $series && count($series['books']) > 1)
            @php
                $ids = array_column($series['books'], 'id');
                $position = array_search($book['id'], $ids, true);
                $start = collect($series['books'])->firstWhere('start_here', true);
                $start = $start && $start['id'] !== $book['id'] && $start['link'] !== '' ? $start : null;
            @endphp
            <section class="loreport-book-page__section loreport-book-page__series">
                @if ($position !== false)
                    <p class="loreport-book-page__kicker">{{ __('Book :number of :count', ['number' => $position + 1, 'count' => count($ids)]) }}</p>
                @endif
                <h2>{{ $series['name'] }}</h2>
                @if ($start)
                    <p class="loreport-book-page__start">{{ __('New to the series?') }} <a href="{{ $start['link'] }}">{{ __('Start with :title', ['title' => $start['title']]) }}</a></p>
                @endif
                <ol class="loreport-book-page__series-books">
                    @foreach ($series['books'] as $item)
                        @php
                            $here = $item['id'] === $book['id'];
                            $to = $here ? '' : $item['link'];
                        @endphp
                        <li @if ($here) class="is-here" aria-current="page" @endif>
                            @if ($to)<a href="{{ $to }}">@endif
                            @include('loreport::books._cover', ['book' => $item, 'alt' => ''])
                            <span class="loreport-book-page__series-title">{{ $item['title'] }}</span>
                            @if ($to)</a>@endif
                            @if ($here)
                                <span class="loreport-book-page__note">{{ __('This book') }}</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </section>
        @elseif ($section === 'boards' && $book['mood_boards'])
            <div class="loreport-book-page__section loreport-book-page__boards">
                @include('loreport::books.boards', ['boards' => $book['mood_boards'], 'heading' => 'h2', 'cssUrl' => null])
            </div>
        @endif
    @endforeach
</div>
