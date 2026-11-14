{{--
    A popup with the signup form. Variables: $popupId, $delay (seconds, 0 = only
    when a button opens it), $label (for screen readers), $form (HTML).
--}}
<dialog id="{{ $popupId }}" class="loreport-popup" aria-label="{{ $label }}"@if ($delay > 0) data-loreport-delay="{{ $delay }}"@endif>
    <div class="loreport-popup__panel">
        <button type="button" class="loreport-popup__close" data-loreport-close aria-label="{{ __('Close') }}">&times;</button>
        {!! $form !!}
    </div>
</dialog>
