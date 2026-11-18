@extends('statamic::layout')
@section('title', $title)

@section('content')
    @if (! $configured)
        <ui-header title="{{ $title }}" icon="mail"></ui-header>
        <ui-alert variant="warning" heading="{{ __('Connect LorePort first') }}">
            <p class="mt-1">{{ __('Add LOREPORT_API_KEY to this site\'s .env file.') }} <a href="{{ $websiteUrl }}" class="underline">{{ __('How to set it up') }}</a></p>
        </ui-alert>
    @else
        <div class="loreport-frame py-4" id="loreport-frame" v-pre
             data-link="{{ $linkUrl }}" data-token="{{ csrf_token() }}"
             data-path="{{ $path }}" data-origin="{{ $origin }}" data-sections="{{ json_encode($sections) }}">
            <p class="loreport-frame__loading text-sm text-gray-600 dark:text-gray-400">{{ __('Opening LorePort…') }}</p>
            <div class="loreport-frame__error hidden rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-200"></div>
            {{-- The frame is created by the script below, once Statamic's Vue app has mounted: a frame in this
                 markup would be rebuilt by Vue and load the one-use sign-in link twice ("link has expired"). --}}
        </div>
    @endif
@endsection

{{-- Scripts go outside the page body: Statamic compiles the body as a Vue template, which drops <script>. --}}
@section('scripts')
<script>
function loreportEmbed() {
    var box = document.getElementById('loreport-frame');
    if (! box || box.dataset.started) { return; }
    box.dataset.started = '1';
    var frame = document.createElement('iframe');
    frame.title = 'LorePort';
    frame.className = 'hidden w-full rounded-xl border border-gray-200 bg-white dark:border-gray-700';
    frame.style.minHeight = '480px';
    frame.setAttribute('allow', 'clipboard-write');
    box.appendChild(frame);
    var loading = box.querySelector('.loreport-frame__loading');
    var error = box.querySelector('.loreport-frame__error');
    var origin = box.dataset.origin;

    function fit() {
        var top = frame.getBoundingClientRect().top;
        frame.style.height = Math.max(480, window.innerHeight - top - 24) + 'px';
    }

    function fail(message, openUrl) {
        loading.classList.add('hidden');
        error.classList.remove('hidden');
        error.textContent = message;
        if (openUrl) {
            var link = document.createElement('a');
            link.href = openUrl; link.target = '_blank'; link.rel = 'noopener';
            link.className = 'ml-2 underline font-medium';
            link.textContent = 'Open in LorePort ↗';
            error.appendChild(link);
        }
    }

    var signedInAt = 0;

    // Asks for a fresh one-use sign-in link and opens it in the frame.
    function openAt(path) {
        signedInAt = Date.now();
        fetch(box.dataset.link, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': box.dataset.token },
            body: JSON.stringify({ path: path })
        })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, data: j }; }); })
            .then(function (result) {
                if (! result.ok || ! result.data.url) {
                    frame.classList.add('hidden');
                    fail(result.data.message || 'LorePort couldn\'t be opened.', result.data.open);
                    return;
                }
                frame.classList.remove('hidden');
                fit();
                frame.src = result.data.url;
            })
            .catch(function () { fail('LorePort couldn\'t be reached. Please try again in a moment.'); });
    }

    frame.addEventListener('load', function () { loading.classList.add('hidden'); });
    openAt(box.dataset.path);

    window.addEventListener('resize', fit);

    // The frame says which LorePort page it's on: keep this page's address in step.
    window.addEventListener('message', function (event) {
        var data = event.data;
        if (event.origin !== origin || event.source !== frame.contentWindow || ! data || data.source !== 'loreport') { return; }
        var inside = new RegExp('^/(' + JSON.parse(box.dataset.sections || '[]').map(function (s) { return s.replace(/[^a-z0-9_-]/g, ''); }).join('|') + ')(/|$|\\?)');
        // The frame's session ended (a long idle spell, or the key changed): sign in again
        // at the same page. Automatically at most once a minute, so a blocked cookie can't
        // cause a loop; a click on the frame's Refresh button (manual) always goes through.
        if (data.type === 'expired') {
            if (data.manual === true || Date.now() - signedInAt > 60000) {
                var current = new URL(window.location.href).searchParams.get('path');
                openAt(typeof data.path === 'string' && inside.test(data.path) ? data.path : (current || box.dataset.path));
            }
            return;
        }
        if (data.type !== 'navigate') { return; }
        if (typeof data.path !== 'string' || ! inside.test(data.path)) { return; }
        var url = new URL(window.location.href);
        url.searchParams.set('path', data.path);
        window.history.replaceState(window.history.state, '', url.toString());
    });
}

// After Statamic's control panel has mounted (it re-renders the page body).
if (window.Statamic && typeof window.Statamic.booted === 'function') {
    window.Statamic.booted(function () { setTimeout(loreportEmbed, 0); });
}
window.addEventListener('load', function () { setTimeout(loreportEmbed, 300); });
</script>
@endsection
