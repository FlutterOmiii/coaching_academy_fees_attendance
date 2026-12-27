<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Support\PwaIcon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The installed app's launcher icon is the logo uploaded in Settings: drawn on
 * a white square, kept inside the circular-launcher safe zone for the maskable
 * version, and falling back to the stock icon when there is no usable logo.
 */
class PwaIconTest extends TestCase
{
    use RefreshDatabase;

    /** A solid blue 1.2:1 "logo" on a white margin, like the real one's shape. */
    private function useLogo(string $path = 'branding/logo.png'): void
    {
        $im = imagecreatetruecolor(1400, 1200);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        imagefilledrectangle($im, 100, 100, 1299, 1099, imagecolorallocate($im, 0, 116, 188));
        ob_start();
        imagepng($im);
        $png = ob_get_clean();

        Storage::fake('public');
        Storage::disk('public')->put($path, $png);
        Setting::put('academy_logo', $path);
    }

    /** @return array{0: \GdImage, 1: int} */
    private function decode(string $bytes): array
    {
        $im = imagecreatefromstring($bytes);
        imagepalettetotruecolor($im);

        return [$im, imagesx($im)];
    }

    private function px(\GdImage $im, int $x, int $y): int
    {
        return imagecolorat($im, $x, $y) & 0xFFFFFF;
    }

    public function test_the_launcher_icon_is_the_logo_centred_on_white(): void
    {
        $this->useLogo();

        $response = $this->get('/pwa-icon/icon-512.png?v=abc')->assertOk();
        $this->assertSame('image/png', $response->headers->get('Content-Type'));

        [$im, $size] = $this->decode($response->getContent());

        $this->assertSame(512, $size);
        $this->assertSame(512, imagesy($im));
        $this->assertSame(0xFFFFFF, $this->px($im, 3, 3), 'corner should be white');
        $this->assertSame(0xFFFFFF, $this->px($im, 508, 508), 'corner should be white');
        $this->assertNotSame(0xFFFFFF, $this->px($im, 256, 256), 'the logo should fill the middle');
    }

    public function test_each_icon_is_generated_at_its_own_size(): void
    {
        $this->useLogo();

        foreach (['icon-192.png' => 192, 'icon-512.png' => 512, 'maskable-512.png' => 512, 'apple-touch-icon.png' => 180] as $name => $size) {
            [$im] = $this->decode($this->get('/pwa-icon/'.$name)->assertOk()->getContent());
            $this->assertSame($size, imagesx($im), $name);
            $this->assertSame($size, imagesy($im), $name);
        }
    }

    public function test_the_maskable_icon_keeps_the_logo_inside_the_circular_safe_zone(): void
    {
        $this->useLogo();

        [$im, $size] = $this->decode($this->get('/pwa-icon/maskable-512.png')->assertOk()->getContent());

        // A phone may crop to a circle covering the middle 80%: nothing but white
        // may sit outside a circle of radius 40% of the icon (+ 1% for resampling).
        $limit = $size * 0.41;
        $leaks = 0;

        for ($y = 0; $y < $size; $y += 2) {
            for ($x = 0; $x < $size; $x += 2) {
                if (hypot($x - $size / 2, $y - $size / 2) > $limit && $this->px($im, $x, $y) !== 0xFFFFFF) {
                    $leaks++;
                }
            }
        }

        $this->assertSame(0, $leaks, 'logo pixels would be cut off by a round launcher');
        $this->assertNotSame(0xFFFFFF, $this->px($im, 256, 256));
    }

    public function test_the_regular_icon_uses_more_of_the_square_than_the_maskable_one(): void
    {
        $this->useLogo();

        $blue = function (string $name): int {
            [$im, $size] = $this->decode($this->get('/pwa-icon/'.$name)->getContent());
            $n = 0;
            for ($y = 0; $y < $size; $y += 2) {
                for ($x = 0; $x < $size; $x += 2) {
                    $n += $this->px($im, $x, $y) !== 0xFFFFFF ? 1 : 0;
                }
            }

            return $n;
        };

        $this->assertGreaterThan($blue('maskable-512.png') * 1.4, $blue('icon-512.png'));
    }

    public function test_versioned_links_are_cached_for_good_and_bare_ones_briefly(): void
    {
        $this->useLogo();

        $this->assertStringContainsString('immutable', $this->get('/pwa-icon/icon-192.png?v=abc')->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('immutable', $this->get('/pwa-icon/icon-192.png')->headers->get('Cache-Control'));
    }

    public function test_unknown_icon_names_are_not_found(): void
    {
        $this->useLogo();

        $this->get('/pwa-icon/evil.png')->assertNotFound();
        $this->get('/pwa-icon/icon-999.png')->assertNotFound();
        $this->get('/pwa-icon/..%2F.env')->assertNotFound();
    }

    public function test_without_a_logo_the_stock_icon_is_served_and_linked(): void
    {
        $this->assertSame('/pwa/icon-192.png', PwaIcon::url('icon-192.png'));

        $response = $this->get('/pwa-icon/icon-512.png')->assertOk();

        $this->assertSame(file_get_contents(public_path('pwa/icon-512.png')), $response->streamedContent());
    }

    public function test_a_corrupt_logo_falls_back_to_the_stock_icon(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('branding/logo.png', 'not an image');
        Setting::put('academy_logo', 'branding/logo.png');

        $response = $this->get('/pwa-icon/icon-192.png?v=x')->assertOk();

        $this->assertSame(file_get_contents(public_path('pwa/icon-192.png')), $response->streamedContent());
    }

    public function test_the_manifest_points_every_icon_at_the_logo_and_each_one_loads(): void
    {
        $this->useLogo();

        $manifest = $this->get('/manifest.webmanifest')->assertOk();
        $manifest->assertJson(['background_color' => '#ffffff']);

        foreach ($manifest->json('icons') as $icon) {
            $this->assertStringStartsWith('/pwa-icon/', $icon['src']);
            $this->assertMatchesRegularExpression('/\?v=[0-9a-f]{8}$/', $icon['src']);
            $this->get($icon['src'])->assertOk();
        }

        $this->assertContains('maskable', collect($manifest->json('icons'))->pluck('purpose')->all());
    }

    public function test_uploading_a_different_logo_changes_the_icon_address(): void
    {
        $this->useLogo('branding/one.png');
        $before = PwaIcon::url('icon-192.png');

        $this->useLogo('branding/two.png');

        $this->assertNotSame($before, PwaIcon::url('icon-192.png'));
    }

    public function test_the_home_screen_icon_and_install_banner_use_the_logo_icon(): void
    {
        $this->useLogo();

        $html = $this->get(route('admin.login'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#rel="apple-touch-icon" href="/pwa-icon/apple-touch-icon\.png\?v=[0-9a-f]{8}"#', $html);
        $this->assertMatchesRegularExpression('#<img src="/pwa-icon/icon-192\.png\?v=[0-9a-f]{8}"#', $html);
    }

    public function test_the_favicon_is_the_logo_so_favicon_based_shortcuts_get_it_too(): void
    {
        $this->useLogo();

        foreach ([route('admin.login')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertMatchesRegularExpression('#<link rel="icon" type="image/png" sizes="192x192" href="/pwa-icon/icon-192\.png\?v=[0-9a-f]{8}">#', $html);
            $this->assertStringNotContainsString('href="/favicon.svg"', $html);
            $this->assertSame(1, substr_count($html, 'rel="icon"'), 'exactly one favicon link');
            $this->assertStringContainsString('<meta name="application-name" content="MCA Management">', $html);
        }
    }

    public function test_without_a_logo_the_stock_favicon_is_kept(): void
    {
        $html = $this->get(route('admin.login'))->assertOk()->getContent();

        $this->assertStringContainsString('<link rel="icon" type="image/svg+xml" href="/favicon.svg">', $html);
        $this->assertSame(1, substr_count($html, 'rel="icon"'));
    }

    public function test_the_manifest_is_cached_only_briefly_so_a_rename_reaches_devices_quickly(): void
    {
        $this->assertStringContainsString('max-age=300', $this->get('/manifest.webmanifest')->headers->get('Cache-Control'));
    }
}
