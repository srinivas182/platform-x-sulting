<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0c172b">
    <link rel="icon" href="/brand/icon.png" type="image/png">
    @unless(is_file(public_path('hot')))
    @foreach(App\Support\Fonts::first() as $font)<link rel="preload" href="{{ $font }}" as="font" type="font/woff2" crossorigin>
    @endforeach
    @endunless
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.tsx'])
    @php($meta = $page['props']['meta'] ?? null)
    @if($meta)
    <meta name="description" content="{{ $meta['description'] }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $meta['title'] }}">
    <meta property="og:description" content="{{ $meta['description'] }}">
    <meta property="og:url" content="{{ $meta['url'] }}">
    <meta property="og:image" content="{{ $meta['image'] }}">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="canonical" href="{{ $meta['url'] }}">
    @unless($meta['index'])<meta name="robots" content="noindex">@endunless
    @else
    <meta name="robots" content="noindex">
    @endif
    <x-inertia::head><title data-inertia>{{ $meta['title'] ?? '' }}</title></x-inertia::head>
</head>
<body>
    <x-inertia::app />
</body>
</html>
