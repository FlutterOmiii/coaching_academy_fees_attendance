<?php

namespace App\Support;

use App\Models\Setting;

/**
 * The installed app's launcher icon, made from the logo uploaded in Settings.
 *
 * The logo is centred on a white square (the logo itself sits on white), sized
 * per purpose: a normal icon can fill most of the square, but a *maskable* icon
 * is cropped to a circle or squircle by the phone, so its artwork must stay
 * inside the central safe zone or the edges of the logo get cut off.
 *
 * With no logo uploaded (or if it cannot be decoded) the original static
 * cricket-ball icons in public/pwa are used instead.
 */
class PwaIcon
{
    /** name => [pixel size, maskable?] */
    public const ICONS = [
        'icon-192.png' => [192, false],
        'icon-512.png' => [512, false],
        'maskable-512.png' => [512, true],
        'apple-touch-icon.png' => [180, false],
    ];

    /** Largest share of the square the logo may fill (width, height). */
    private const FILL_ANY = [0.88, 0.78];

    // The safe zone is a circle of radius 40% of the icon; a 1.2:1 logo whose
    // corners sit on that circle is ~62% wide and ~51% tall.
    private const FILL_MASKABLE = [0.62, 0.51];

    /**
     * Where to load an icon from. With a logo the URL is versioned by it, so
     * uploading a new logo gives browsers a new address and the icon refreshes.
     */
    public static function url(string $name): string
    {
        $logo = Setting::get('academy_logo');

        return $logo
            ? '/pwa-icon/'.$name.'?v='.substr(md5($logo), 0, 8)
            : '/pwa/'.$name;
    }

    /** PNG bytes for an icon, or null when there is no usable logo. */
    public static function png(string $name): ?string
    {
        if (! isset(self::ICONS[$name]) || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $logo = AcademyProfile::get()->logoImage();

        if (! $logo || ! ($src = @imagecreatefromstring($logo['bytes']))) {
            return null;
        }

        [$size, $maskable] = self::ICONS[$name];
        [$fillW, $fillH] = $maskable ? self::FILL_MASKABLE : self::FILL_ANY;

        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min($size * $fillW / $w, $size * $fillH / $h);
        $dw = max(1, (int) round($w * $scale));
        $dh = max(1, (int) round($h * $scale));

        $canvas = imagecreatetruecolor($size, $size);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled(
            $canvas, $src,
            (int) round(($size - $dw) / 2), (int) round(($size - $dh) / 2),
            0, 0, $dw, $dh, $w, $h
        );

        ob_start();
        imagepng($canvas, null, 9);

        return ob_get_clean() ?: null;
    }
}
