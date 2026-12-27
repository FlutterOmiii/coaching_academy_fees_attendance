<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The admin is an installable app: a manifest that follows the academy name,
 * the head tags on every admin layout, and an "Install app" control on both
 * the login page and the dashboard.
 */
class PwaTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): Admin
    {
        return Admin::create([
            'name' => 'Owner',
            'email' => 'owner@example.com',
            'password' => 'secret-password',
            'role' => Admin::ROLE_OWNER,
            'status' => 'active',
        ]);
    }

    public function test_manifest_is_installable_and_uses_the_software_name(): void
    {
        Setting::put('academy_name', 'Mumbai Cricket Academy');
        Setting::put('software_name', 'MCA Management');

        $response = $this->get('/manifest.webmanifest')->assertOk();

        $this->assertStringContainsString('application/manifest+json', $response->headers->get('Content-Type'));
        $response->assertJson([
            'name' => 'MCA Management', // the app's name — not the academy's
            'short_name' => 'MCA Management',
            'display' => 'standalone',
            'start_url' => '/admin/dashboard',
            'scope' => '/admin/',
        ]);

        $purposes = collect($response->json('icons'))->pluck('purpose')->all();
        $this->assertContains('maskable', $purposes);

        foreach ($response->json('icons') as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
    }

    public function test_pwa_static_files_exist(): void
    {
        foreach (['sw.js', 'offline.html', 'pwa/apple-touch-icon.png'] as $file) {
            $this->assertFileExists(public_path($file));
        }
    }

    public function test_login_page_links_the_manifest_and_offers_install(): void
    {
        $this->get(route('admin.login'))
            ->assertOk()
            ->assertSee('rel="manifest"', false)
            ->assertSee('apple-touch-icon', false)
            ->assertSee('data-pwa-install', false)
            ->assertSee("serviceWorker.register('/sw.js')", false);
    }

    public function test_every_admin_page_has_the_install_row_in_the_user_menu(): void
    {
        // The dashboard's queries are MySQL-only (DATE_FORMAT), so use a page that
        // shares the same header and layout but also runs on the SQLite test DB.
        $response = $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('rel="manifest"', false);

        $this->assertSame(1, substr_count($response->getContent(), '<li data-pwa-install style="display:none"'));
    }

    public function test_install_button_component_renders_each_variant(): void
    {
        $button = \Illuminate\Support\Facades\Blade::render('<x-pwa.install-button class="sm" />');
        $this->assertStringContainsString('data-pwa-install', $button);
        $this->assertStringContainsString('class="pwa-btn sm"', $button);
        $this->assertStringContainsString('Install app', $button);

        $menu = \Illuminate\Support\Facades\Blade::render('<x-pwa.install-button variant="menu" />');
        $this->assertStringContainsString('<li data-pwa-install', $menu);
    }

    public function test_dashboard_heading_includes_the_install_button(): void
    {
        $this->assertStringContainsString(
            '<x-pwa.install-button',
            file_get_contents(resource_path('views/admin/dashboard.blade.php'))
        );
    }
}
