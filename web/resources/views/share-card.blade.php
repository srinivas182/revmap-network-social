<!doctype html>
<html lang="en-AU">
<head>
    <meta charset="utf-8">
    <title>{{ $card['title'] }}</title>
    <meta name="robots" content="noindex">
    <meta name="description" content="{{ $card['words'] }}">
    <meta property="og:site_name" content="Social Real Estate">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $card['title'] }}">
    <meta property="og:description" content="{{ $card['words'] }}">
    <meta property="og:url" content="{{ $address }}">
    <meta property="og:image" content="{{ $card['picture'] }}">
    <meta property="og:image:type" content="image/jpeg">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ $card['title'] }}">
    <meta name="twitter:card" content="summary_large_image">
</head>
<body><p><a href="{{ $card['path'] }}">{{ $card['title'] }}</a></p></body>
</html>
