{{--
    Writing progress: each book's title, a bar with its percent (when it has a word goal), and the line LorePort
    shows readers ("62% drafted", "In editing"); then the author's writing events (50K November).
    Variables: $items (title, line, percent or null, words, word_goal or null, link, event), $events (heading, line,
    percent or null, won), $words (show the word count), $showTitle, $cssUrl.
--}}
@include('loreport::books._css')
<div class="loreport-progress">
    @foreach ($items as $item)
        <div class="loreport-progress__book">
            @if ($showTitle)
                <p class="loreport-progress__title">@if ($item['link'] !== '')<a href="{{ $item['link'] }}">{{ $item['title'] }}</a>@else{{ $item['title'] }}@endif</p>
            @endif
            @if ($item['percent'] !== null)
                <div class="loreport-progress__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $item['percent'] }}" aria-label="{{ $item['title'] }}"><span style="width: {{ (int) $item['percent'] }}%"></span></div>
            @endif
            <p class="loreport-progress__line">{{ $item['line'] }}@if ($words && $item['word_goal'])<span class="loreport-progress__words">{{ __(':words of :goal words', ['words' => number_format($item['words']), 'goal' => number_format($item['word_goal'])]) }}</span>@endif</p>
            @if ($item['event'] !== '')
                <p class="loreport-progress__event">{{ $item['event'] }}</p>
            @endif
        </div>
    @endforeach
    @foreach ($events as $event)
        <div class="loreport-progress__book loreport-progress__book--event{{ $event['won'] ? ' loreport-progress__book--won' : '' }}">
            <p class="loreport-progress__title">{{ $event['heading'] }}</p>
            @if ($event['percent'] !== null)
                <div class="loreport-progress__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $event['percent'] }}" aria-label="{{ $event['heading'] }}"><span style="width: {{ (int) $event['percent'] }}%"></span></div>
            @endif
            <p class="loreport-progress__line">{{ $event['line'] }}</p>
        </div>
    @endforeach
</div>
