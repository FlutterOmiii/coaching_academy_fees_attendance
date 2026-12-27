{{-- Installable-app (PWA) tags. Include inside <head>. --}}
<link rel="manifest" href="/manifest.webmanifest">
<meta name="theme-color" content="#4361ee">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ \Illuminate\Support\Str::words(\App\Models\Setting::get('academy_name') ?: config('app.name'), 2, '') }}">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="apple-touch-icon" href="{{ \App\Support\PwaIcon::url('apple-touch-icon.png') }}">
