<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\JsonResponse;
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
            'background_color' => '#fafafa',
            'theme_color' => '#4361ee',
            'icons' => [
                ['src' => '/pwa/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/pwa/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/pwa/maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'])
            ->setPublic()
            ->setMaxAge(3600);
    }
}
