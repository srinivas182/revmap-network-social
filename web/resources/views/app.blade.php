<!doctype html>
<html lang="en-AU">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#111826">
    <link rel="icon" href="/favicon.ico" sizes="any">
    @isset($seo)
    <meta name="description" content="{{ $seo['description'] }}">
    <link rel="canonical" href="{{ $seo['url'] }}">
    @unless($seo['list'])<meta name="robots" content="noindex">@endunless
    <meta property="og:site_name" content="Social Real Estate">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $seo['title'] }}">
    <meta property="og:description" content="{{ $seo['description'] }}">
    <meta property="og:url" content="{{ $seo['url'] }}">
    <meta property="og:image" content="{{ $seo['picture'] }}">
    <meta name="twitter:card" content="summary_large_image">
    @foreach($seo['data'] as $facts)
    <script type="application/ld+json">{!! json_encode($facts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    @endforeach
    @endisset
    {{-- On a slow line people type and press before the page is ready. Keep it, and do it as soon as the page is ready. Without this the browser would put an email in the address bar. --}}
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    (function () {
        var typed = [], last = null, tries = 0;
        var ready = function (part) { for (var key in part) if (key.indexOf('__reactProps$') === 0) return true; return false; };
        var hold = function (event) {
            if (event.type === 'submit') { if (ready(event.target)) return; event.preventDefault(); last = [event.target, 'submit']; return; }
            if (event.type === 'input') { if (!ready(event.target)) typed.push([event.target, event.target.value, event.target.checked]); return; }
            var button = event.target.closest && event.target.closest('button');
            if (button && !ready(button) && button.type !== 'submit') last = [button, 'click'];
        };
        ['submit', 'input', 'click'].forEach(function (name) { document.addEventListener(name, hold, true); });
        var look = setInterval(function () {
            var root = document.getElementById('app'), first = root && root.querySelector('button, form, a');
            if (++tries > 1200) return clearInterval(look);
            if (!first || !ready(first) || (last && last[0].isConnected && !ready(last[0]))) return;
            clearInterval(look);
            ['submit', 'input', 'click'].forEach(function (name) { document.removeEventListener(name, hold, true); });
            typed.forEach(function (one) {
                var field = one[0], tick = field.type === 'checkbox' || field.type === 'radio';
                if (!field.isConnected || field.type === 'file') return;
                if (tick) { if (field.checked !== one[2] || field.type === 'radio') field.click(); return; }
                var kind = field.tagName === 'TEXTAREA' ? HTMLTextAreaElement : field.tagName === 'SELECT' ? HTMLSelectElement : HTMLInputElement;
                Object.getOwnPropertyDescriptor(kind.prototype, 'value').set.call(field, one[1]);
                if (field._valueTracker) field._valueTracker.setValue(one[1] + ' ');
                field.dispatchEvent(new Event(field.tagName === 'SELECT' ? 'change' : 'input', { bubbles: true }));
            });
            setTimeout(function () { if (!last || !last[0].isConnected) return; if (last[1] === 'click') last[0].click(); else last[0].requestSubmit(); }, 60);
        }, 50);
    })();
    </script>
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.tsx'])
    <x-inertia::head>
        <title>Social Real Estate</title>
    </x-inertia::head>
</head>
<body>
    <x-inertia::app />
</body>
</html>
