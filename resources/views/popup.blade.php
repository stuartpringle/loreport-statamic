{{--
    A popup with the signup form. Variables: $popupId, $delay (seconds, 0 = only
    when a button opens it), $exit (on computers, when the pointer leaves the
    window), $touchDelay and $touchViews (phones and tablets: their delay, from
    which page of the visit), $dismissDays (away after a close, 0: not
    remembered), $signedUpDays (away after a signup, 0: for good), $hash (the
    address hash that opens it), $image (url, alt) or null, $note (HTML),
    $label (for screen readers), $form (HTML).
    Whether it opens on its own is decided in the browser (form.js), so it
    works on statically cached pages.
--}}
<dialog id="{{ $popupId }}" class="loreport-popup{{ $image ? ' loreport-popup--art' : '' }}" aria-label="{{ $label }}" data-loreport-hash="{{ $hash }}"{!! $delay > 0 ? ' data-loreport-delay="'.(int) $delay.'"' : '' !!}{!! $exit ? ' data-loreport-exit="1"' : '' !!} data-loreport-touch-delay="{{ $touchDelay }}" data-loreport-touch-views="{{ $touchViews }}" data-loreport-dismiss-days="{{ $dismissDays }}" data-loreport-signed-up-days="{{ $signedUpDays }}">
    <div class="loreport-popup__panel">
        <button type="button" class="loreport-popup__close" data-loreport-close aria-label="{{ __('Close') }}">&times;</button>
        @if ($image)
            <div class="loreport-popup__art"><img class="loreport-popup__image" src="{{ $image['url'] }}" alt="{{ $image['alt'] }}" loading="lazy"></div>
        @endif
        <div class="loreport-popup__body">
            {!! $form !!}
            @if (trim($note) !== '')
                <p class="loreport-popup__note">{!! $note !!}</p>
            @endif
        </div>
    </div>
</dialog>
