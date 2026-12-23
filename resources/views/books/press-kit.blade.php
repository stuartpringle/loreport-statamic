{{--
    The press kit: bios with Copy buttons, photos, books, talking points and how to get in touch; with the
    author's own kit elsewhere, a link to it. Variables: $kit (see Books\PressKit::clean()), $books (show the
    books), $downloads (show the zip and one-page sheet buttons), $script (the Copy buttons' script, once per page),
    $cssUrl.
--}}
@include('loreport::books._css')
@if ($kit['source'] === 'own')
<p class="loreport-press-kit__own"><a href="{{ $kit['url'] }}">{{ __('Press kit') }}</a></p>
@else
@php
    $lengths = ['line' => __('In one line'), 'short' => __('Short'), 'long' => __('Long')];
    $lists = ['topics' => __('Talking points'), 'questions' => __('Questions to ask'), 'appearances' => __('Heard on')];
@endphp
<div class="loreport-press-kit">
    @if ($kit['facts'])
        <p class="loreport-press-kit__facts">{{ implode(' · ', $kit['facts']) }}</p>
    @endif
    @if ($downloads && ($kit['download_url'] !== '' || $kit['sheet_url'] !== ''))
        <p class="loreport-press-kit__downloads">
            @if ($kit['download_url'] !== '')
                <a class="loreport-press-kit__download" href="{{ $kit['download_url'] }}">{{ __('Download everything (zip)') }}</a>
            @endif
            @if ($kit['sheet_url'] !== '')
                <a href="{{ $kit['sheet_url'] }}">{{ __('One-page sheet (PDF)') }}</a>
            @endif
        </p>
    @endif

    @if ($kit['bios'])
        <section class="loreport-press-kit__section">
            <h2>{{ __('About') }}</h2>
            @foreach ($kit['bios'] as $length => $bio)
                <div class="loreport-press-kit__bio">
                    <p class="loreport-press-kit__bio-head">
                        <strong>{{ $lengths[$length] ?? '' }}</strong>
                        <button type="button" class="loreport-press-kit__copy" data-loreport-copy="{{ $bio }}" data-loreport-copied="{{ __('Copied') }}">{{ __('Copy') }}</button>
                    </p>
                    <p>{!! nl2br(e($bio), false) !!}</p>
                </div>
            @endforeach
        </section>
    @endif

    @if ($kit['photos'])
        <section class="loreport-press-kit__section">
            <h2>{{ __('Photos') }}</h2>
            <div class="loreport-press-kit__photos">
                @foreach ($kit['photos'] as $photo)
                    <figure>
                        <a href="{{ $photo['url'] }}"><img src="{{ $photo['url'] }}" alt="" loading="lazy" decoding="async"></a>
                        <figcaption>@if ($photo['credit'] !== ''){{ $photo['credit'] }} · @endif<a href="{{ $photo['url'] }}" download>{{ __('Full size') }}</a></figcaption>
                    </figure>
                @endforeach
            </div>
        </section>
    @endif

    @if ($books && $kit['books'])
        <section class="loreport-press-kit__section">
            <h2>{{ __('Books') }}</h2>
            @foreach ($kit['books'] as $book)
                <div class="loreport-press-kit__book">
                    @if ($book['cover_url'] !== '')
                        <div class="loreport-press-kit__cover">
                            <img src="{{ $book['cover_url'] }}" alt="" loading="lazy" decoding="async">
                            <a href="{{ $book['cover_url'] }}" download>{{ __('Cover, full size') }}</a>
                        </div>
                    @endif
                    <div>
                        <h3>{{ $book['title'] }}</h3>
                        @php
                            $meta = array_filter([$book['series'], $book['release_date'] !== '' ? \Illuminate\Support\Carbon::parse($book['release_date'])->isoFormat('LL') : '']);
                        @endphp
                        @if ($meta)
                            <p class="loreport-press-kit__meta">{{ implode(' · ', $meta) }}</p>
                        @endif
                        @if ($book['pitch'] !== '')
                            <p><em>{{ $book['pitch'] }}</em></p>
                        @endif
                        @if ($book['blurb_html'] !== '')
                            {{-- Filtered to plain formatting tags when it was copied (Books\Html). --}}
                            <div class="loreport-press-kit__blurb">{!! $book['blurb_html'] !!}</div>
                        @endif
                        @if ($book['comps'] !== '')
                            <p class="loreport-press-kit__meta">{{ __('For fans of :comps', ['comps' => $book['comps']]) }}</p>
                        @endif
                        @if ($book['content_notes'] !== '')
                            <p class="loreport-press-kit__meta">{{ __('Content notes: :notes', ['notes' => $book['content_notes']]) }}</p>
                        @endif
                        @if ($book['isbns'])
                            <p class="loreport-press-kit__meta">ISBN: {{ implode(' · ', $book['isbns']) }}</p>
                        @endif
                        @foreach ($book['praise'] as $quote)
                            <blockquote class="loreport-press-kit__praise">“{{ $quote['quote'] }}”@if ($quote['by'] !== '') <cite>— {{ $quote['by'] }}</cite>@endif</blockquote>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </section>
    @endif

    @foreach ($lists as $key => $heading)
        @if ($kit[$key])
            <section class="loreport-press-kit__section">
                <h2>{{ $heading }}</h2>
                <ul>
                    @foreach ($kit[$key] as $line)
                        {{-- Escaped, then its web addresses made links. --}}
                        <li>{!! \LorePort\Statamic\Books\PressKit::linkify($line) !!}</li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endforeach

    @if ($kit['numbers'])
        <section class="loreport-press-kit__section">
            <h2>{{ __('Newsletter') }}</h2>
            <p>{{ __('About :readers readers', ['readers' => number_format($kit['numbers']['readers'])]) }}@if ($kit['numbers']['open_rate'] !== null)<br>{{ __(':rate% typical open rate', ['rate' => $kit['numbers']['open_rate']]) }}@endif</p>
        </section>
    @endif

    @if ($kit['contact'])
        @php
            // Character references only, so bots reading the page's text don't find the address; it passed
            // FILTER_VALIDATE_EMAIL when the copy was made.
            $address = \LorePort\Statamic\Books\PressKit::obfuscate($kit['contact']['email']);
        @endphp
        <section class="loreport-press-kit__section">
            <h2>{{ __('Get in touch') }}</h2>
            <p><strong>{{ $kit['contact']['label'] !== '' ? $kit['contact']['label'] : __('Contact') }}</strong><br>
            <a href="&#109;&#97;&#105;&#108;&#116;&#111;&#58;{!! $address !!}">{!! $address !!}</a></p>
        </section>
    @endif
</div>
@if ($script)
<script>
document.addEventListener('click', function (e) {
    var button = e.target.closest && e.target.closest('[data-loreport-copy]');
    if (!button || !navigator.clipboard) return;
    var label = button.textContent;
    navigator.clipboard.writeText(button.getAttribute('data-loreport-copy')).then(function () {
        button.textContent = button.getAttribute('data-loreport-copied');
        setTimeout(function () { button.textContent = label; }, 1500);
    });
});
</script>
@endif
@endif
