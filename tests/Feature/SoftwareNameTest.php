<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\FeeInvoice;
use App\Models\Setting;
use App\Models\Student;
use App\Support\Brand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * The software is called "MCA Management" (editable in Settings) wherever staff
 * see the app itself; the academy's own name stays on bills and messages.
 */
class SoftwareNameTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): Admin
    {
        return Admin::create([
            'name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'secret-password',
            'role' => Admin::ROLE_OWNER, 'status' => 'active',
        ]);
    }

    public function test_the_default_software_name_is_mca_management(): void
    {
        $this->assertSame('MCA Management', Brand::software());
    }

    public function test_it_shows_on_the_login_page_tab_and_install_label(): void
    {
        Setting::put('academy_name', 'Mumbai Cricket Academy');

        $this->get(route('admin.login'))
            ->assertOk()
            ->assertSee('<title>Sign in · MCA Management</title>', false)
            ->assertSee('Sign in to your MCA Management dashboard.')
            ->assertSee('name="apple-mobile-web-app-title" content="MCA Management"', false);
    }

    public function test_it_shows_in_the_sidebar_header_and_tab_of_every_admin_page(): void
    {
        Setting::put('academy_name', 'Mumbai Cricket Academy');

        $html = $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('<title>Settings · MCA Management</title>', false)
            ->getContent();

        // Sidebar + mobile header brand text and the sidebar tooltip.
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'MCA Management'));
        $this->assertStringNotContainsString('title="Mumbai Cricket Academy"', $html);
    }

    public function test_the_name_is_editable_in_settings_and_everything_follows_it(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner, 'admin')->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('Software Name')
            ->assertSee('name="software_name"', false)
            ->assertSee('value="MCA Management"', false);

        $this->actingAs($owner, 'admin')->put(route('admin.settings.update'), [
            'software_name' => 'Academy Desk',
            'academy_name' => 'Mumbai Cricket Academy',
            'currency_symbol' => '₹',
            'whatsapp_country_code' => '91',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Academy Desk', Brand::software());
        $this->get('/manifest.webmanifest')->assertJson(['name' => 'Academy Desk', 'short_name' => 'Academy Desk']);

        auth('admin')->logout(); // a signed-in owner would be redirected away from the login page
        $this->get(route('admin.login'))->assertSee('<title>Sign in · Academy Desk</title>', false);
    }

    public function test_a_blank_name_is_rejected_and_an_overlong_one_too(): void
    {
        $owner = $this->owner();
        $base = ['academy_name' => 'Mumbai Cricket Academy', 'currency_symbol' => '₹', 'whatsapp_country_code' => '91'];

        $this->actingAs($owner, 'admin')->put(route('admin.settings.update'), $base + ['software_name' => ''])
            ->assertSessionHasErrors('software_name');
        $this->actingAs($owner, 'admin')->put(route('admin.settings.update'), $base + ['software_name' => str_repeat('x', 61)])
            ->assertSessionHasErrors('software_name');

        $this->assertSame('MCA Management', Brand::software());
    }

    public function test_clearing_the_setting_falls_back_to_the_default(): void
    {
        Setting::put('software_name', 'Academy Desk');
        $this->assertSame('Academy Desk', Brand::software());

        Setting::put('software_name', null);
        $this->assertSame('MCA Management', Brand::software());
    }

    public function test_bills_and_whatsapp_messages_keep_the_academy_name_not_the_software_name(): void
    {
        Setting::put('academy_name', 'Mumbai Cricket Academy');
        $student = Student::factory()->create(['guardian_name' => 'Vivaan Gupta']);
        $invoice = FeeInvoice::create([
            'invoice_no' => 'INV-2026-00900', 'student_id' => $student->id,
            'billing_period' => '2026-08-01', 'amount' => 2800, 'discount' => 0, 'late_fee' => 0,
            'total_amount' => 2800, 'paid_amount' => 0, 'issue_date' => '2026-08-01',
            'due_date' => '2026-08-10', 'status' => 'pending',
        ]);

        $page = $this->get(URL::signedRoute('public.invoice', ['invoice' => $invoice->id]))->assertOk()->getContent();
        $this->assertStringContainsString('Mumbai Cricket Academy', $page);
        $this->assertStringNotContainsString('MCA Management', $page);

        $this->assertStringContainsString('*Mumbai Cricket Academy*', $invoice->fresh('student')->reminderMessage());
        $this->assertStringNotContainsString('MCA Management', $invoice->fresh('student')->reminderMessage());
    }
}
