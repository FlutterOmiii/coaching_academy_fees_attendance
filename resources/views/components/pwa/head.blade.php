{{-- Installable-app (PWA) tags. Include inside <head>. --}}
<link rel="manifest" href="/manifest.webmanifest">
{{-- The tab icon doubles as the launcher icon in browsers that build a home-screen shortcut
     from the favicon instead of the manifest, so it is the academy logo too. --}}
@if (\App\Models\Setting::get('academy_logo'))
<link rel="icon" type="image/png" sizes="192x192" href="{{ \App\Support\PwaIcon::url('icon-192.png') }}">
@else
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
@endif
<meta name="application-name" content="{{ \App\Support\Brand::software() }}">
<meta name="theme-color" content="#4361ee">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ \App\Support\Brand::software() }}">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="apple-touch-icon" href="{{ \App\Support\PwaIcon::url('apple-touch-icon.png') }}">
