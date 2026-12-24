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
