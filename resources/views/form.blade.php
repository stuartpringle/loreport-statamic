{{--
    LorePort signup form. Variables: $id, $action, $token, $source, $title,
    $description, $button, $showName, $layout (stacked|inline), $style
    (card|plain), $consent, $status, $class, $formClass, $site, $assets (bool), $cssUrl, $jsUrl.
--}}
@if ($assets)
<link rel="stylesheet" href="{{ $cssUrl }}">
<script src="{{ $jsUrl }}" defer></script>
@endif
@php
    $good = in_array($status, \LorePort\Statamic\Signups\Signups::GOOD, true);
@endphp
<div id="{{ $id }}" class="loreport-signup loreport-signup--{{ $layout }} loreport-signup--{{ $style }}{{ $good ? ' is-done' : '' }}{{ $class !== '' ? ' '.$class : '' }}">
    <form class="loreport-signup__form{{ $formClass !== '' ? ' '.$formClass : '' }}" method="post" action="{{ $action }}">
        @if ($title !== '' || $description !== '')
            <div class="loreport-signup__header">
                @if ($title !== '')<p class="loreport-signup__title">{{ $title }}</p>@endif
                @if ($description !== '')<p class="loreport-signup__description">{{ $description }}</p>@endif
            </div>
        @endif
        <input type="hidden" name="loreport_form" value="{{ $id }}">
        <input type="hidden" name="loreport_token" value="{{ $token }}">
        <input type="hidden" name="loreport_source" value="{{ $source }}">
        @if ($site !== '')<input type="hidden" name="loreport_site" value="{{ $site }}">@endif
        <div class="loreport-signup__fields">
            @if ($showName)
                <p class="loreport-signup__field loreport-signup__field--name">
                    <label for="{{ $id }}-name">{{ __('Name') }} <span class="loreport-signup__optional">{{ __('(optional)') }}</span></label>
                    <input type="text" id="{{ $id }}-name" name="loreport_name" autocomplete="name" maxlength="255" placeholder="{{ $layout === 'inline' ? __('Your name') : '' }}">
                </p>
            @endif
            <p class="loreport-signup__field loreport-signup__field--email">
                <label for="{{ $id }}-email">{{ __('Email') }}</label>
                <input type="email" id="{{ $id }}-email" name="loreport_email" autocomplete="email" required maxlength="254" placeholder="{{ __('you@example.com') }}">
            </p>
            <div class="loreport-signup__trap" aria-hidden="true">
                <label for="{{ $id }}-website">{{ __('Leave this empty') }}</label>
                <input type="text" id="{{ $id }}-website" name="loreport_website" tabindex="-1" autocomplete="off">
            </div>
            <p class="loreport-signup__consent">
                <label class="loreport-optin">
                    <input type="checkbox" name="loreport_consent" value="1" required>
                    <span>{{ $consent }}</span>
                </label>
            </p>
            {!! \LorePort\Statamic\Signups\Turnstile::widget() !!}
            <p class="loreport-signup__submit">
                <button type="submit" class="loreport-signup__button"><span class="loreport-signup__button-text">{{ $button }}</span></button>
            </p>
        </div>
        <div class="loreport-signup__message{{ $status !== '' ? ($good ? ' is-good' : ' is-bad') : '' }}" role="status" aria-live="polite">
            <svg class="loreport-signup__check" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="11" fill="currentColor" opacity=".15"/><path d="M7 12.5l3.2 3.2L17 9" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
            <span class="loreport-signup__message-text">{{ $status !== '' ? \LorePort\Statamic\Signups\Signups::message($status) : '' }}</span>
        </div>
    </form>
</div>
