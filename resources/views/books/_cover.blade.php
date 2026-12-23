@if ($book['cover_url'] !== '')
<img class="{{ $class ?? '' }}" src="{{ $book['cover_url'] }}" alt="{{ $alt ?? __('Cover of :title', ['title' => $book['title']]) }}" loading="lazy" decoding="async" @if ($book['cover_width']) width="{{ $book['cover_width'] }}" height="{{ $book['cover_height'] }}" @endif>
@else
<span class="{{ $class ?? '' }} loreport-books__nocover" aria-hidden="true"></span>
@endif
