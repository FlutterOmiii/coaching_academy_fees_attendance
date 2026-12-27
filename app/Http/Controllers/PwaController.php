<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Support\PwaIcon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PwaController extends Controller
{
    /**
     * Web app manifest. Built per request so the installed app carries the
     * academy name from Settings instead of a hard-coded string.
     */
    public function manifest(): JsonResponse
    {
        $name = Setting::get('academy_name') ?: config('app.name');

        return response()->json([
            'id' => '/admin/',
            'name' => $name,
            'short_name' => Str::words($name, 2, ''),
            'description' => "{$name} — students, attendance, fees and expenses.",
            'start_url' => '/admin/dashboard',
            'scope' => '/admin/',
            'display' => 'standalone',
            'orientation' => 'any',
            // White, so the launch splash blends into the logo's white icon background.
            'background_color' => '#ffffff',
            'theme_color' => '#4361ee',
            'icons' => [
                ['src' => PwaIcon::url('icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => PwaIcon::url('icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => PwaIcon::url('maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'])
            ->setPublic()
            ->setMaxAge(3600);
    }

    /**
     * A launcher icon drawn from the academy logo in Settings. Links carry a
     * version (?v=) that changes with the logo, so they can be cached for good;
     * anything else gets a short cache. Falls back to the stock static icon.
     */
    public function icon(Request $request, string $name)
    {
        abort_unless(isset(PwaIcon::ICONS[$name]), 404);

        $cache = $request->filled('v') ? 'public, max-age=31536000, immutable' : 'public, max-age=3600';

        if ($png = PwaIcon::png($name)) {
            return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => $cache]);
        }

        return response()->file(public_path('pwa/'.$name), ['Cache-Control' => 'public, max-age=3600']);
    }
}
