<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\FeeInvoice;
use App\Models\Setting;
use App\Models\Student;
use App\Support\AcademyProfile;
use App\Support\Documents\DocumentRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * The academy's real logo on invoices and salary slips: scaled once, trimmed,
 * never squashed into a square, cached, and wrapped in the brand stripe.
 */
class LetterheadLogoTest extends TestCase
{
    use RefreshDatabase;

    /** A PNG with a coloured $cw x $ch mark centred on a wide white margin. */
    private function logoPng(int $cw, int $ch, int $margin = 200, bool $whiteHole = false): string
    {
        $im = imagecreatetruecolor($cw + 2 * $margin, $ch + 2 * $margin);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        imagefilledrectangle($im, $margin, $margin, $margin + $cw - 1, $margin + $ch - 1, imagecolorallocate($im, 0, 116, 188));

        if ($whiteHole) { // a white window in the middle of the mark, like the gaps inside a real logo
            imagefilledrectangle($im, $margin + (int) ($cw * .3), $margin + (int) ($ch * .3), $margin + (int) ($cw * .7), $margin + (int) ($ch * .7), imagecolorallocate($im, 255, 255, 255));
        }

        ob_start();
        imagepng($im);

        return ob_get_clean();
    }

    private function useLogo(string $png, string $path = 'branding/test-logo.png'): string
    {
        Storage::fake('public');
        Storage::disk('public')->put($path, $png);
        Setting::put('academy_logo', $path);

        return $path;
    }

    private function invoice(): FeeInvoice
    {
        $student = Student::factory()->create(['guardian_name' => 'Vivaan Gupta']);

        return FeeInvoice::create([
            'invoice_no' => 'INV-2026-00900', 'student_id' => $student->id,
            'billing_period' => '2026-08-01', 'amount' => 2800, 'discount' => 0, 'late_fee' => 0,
            'total_amount' => 2800, 'paid_amount' => 0, 'issue_date' => '2026-08-01',
            'due_date' => '2026-08-10', 'status' => 'pending',
        ]);
    }

    public function test_a_wide_logo_keeps_its_proportions_and_loses_its_white_margin(): void
    {
        // 1200 x 800 mark inside 200px of white on every side.
        $this->useLogo($this->logoPng(1200, 800));

        $logo = AcademyProfile::get()->letterheadLogo();

        $this->assertEqualsWithDelta(1.5, $logo['width'] / $logo['height'], 0.04, 'the margin was not trimmed or the logo was squashed');
        $this->assertLessThanOrEqual(190, $logo['width']);
        $this->assertLessThanOrEqual(108, $logo['height']);
        $this->assertStringStartsWith('data:image/png;base64,', $logo['src']);
        $this->assertFalse($logo['showName'], 'a wordmark logo should not repeat the academy name');
    }

    public function test_an_oversized_logo_is_shrunk_to_a_small_embeddable_image(): void
    {
        $this->useLogo($this->logoPng(3000, 2400, 100));

        $logo = AcademyProfile::get()->letterheadLogo();

        $bytes = strlen(base64_decode(substr($logo['src'], strlen('data:image/png;base64,'))));
        $this->assertLessThan(120_000, $bytes);

        $size = getimagesizefromstring(base64_decode(substr($logo['src'], strlen('data:image/png;base64,'))));
        $this->assertLessThanOrEqual(460, $size[0]);
    }

    public function test_white_inside_the_logo_stays_pure_white_not_a_tinted_box(): void
    {
        $this->useLogo($this->logoPng(1200, 800, 200, whiteHole: true));

        $src = AcademyProfile::get()->letterheadLogo()['src'];
        $im = imagecreatefromstring(base64_decode(substr($src, strlen('data:image/png;base64,'))));
        $this->assertNotFalse($im);
        imagepalettetotruecolor($im);

        // The middle of the mark is the white window; colour reduction must not tint it.
        $centre = imagecolorat($im, (int) (imagesx($im) / 2), (int) (imagesy($im) / 2)) & 0xFFFFFF;
        $this->assertSame(0xFFFFFF, $centre, sprintf('white became #%06X', $centre));
    }

    public function test_the_built_logo_is_cached_per_upload(): void
    {
        $path = $this->useLogo($this->logoPng(1200, 800));

        AcademyProfile::get()->letterheadLogo();

        $this->assertTrue(Cache::has('letterhead-logo:v1:'.md5($path)));

        // Even if the file disappears, the cached copy keeps documents working.
        Storage::disk('public')->delete($path);
        $this->assertStringStartsWith('data:image/png', AcademyProfile::get()->letterheadLogo()['src']);
    }

    public function test_no_logo_falls_back_to_the_icon_with_the_academy_name_typed_beside_it(): void
    {
        $logo = AcademyProfile::get()->letterheadLogo();

        $this->assertTrue($logo['showName']);
        $this->assertStringStartsWith('data:image/png', $logo['src']);
    }

    public function test_a_corrupt_logo_file_does_not_break_the_document(): void
    {
        $this->useLogo('this is not an image');

        $logo = AcademyProfile::get()->letterheadLogo();

        $this->assertTrue($logo['showName']); // fell back to the icon
        $this->assertSame(200, $this->get(URL::signedRoute('public.invoice', ['invoice' => $this->invoice()->id]))->getStatusCode());
    }

    public function test_the_invoice_prints_the_logo_without_repeating_the_name_unless_asked(): void
    {
        $this->useLogo($this->logoPng(1200, 800));
        Setting::put('academy_name', 'Mumbai Cricket Academy');
        $url = URL::signedRoute('public.invoice', ['invoice' => $this->invoice()->id]);

        $this->get($url)->assertOk()
            ->assertSee('class="logo"', false)
            ->assertDontSee('class="org-name"', false);

        Setting::put('letterhead_show_name', '1');

        $this->get($url)->assertOk()
            ->assertSee('class="org-name"', false)
            ->assertSee('Mumbai Cricket Academy');
    }

    public function test_documents_carry_the_brand_stripe_top_and_bottom(): void
    {
        $html = $this->get(URL::signedRoute('public.invoice', ['invoice' => $this->invoice()->id]))->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'class="stripe"'));
        $this->assertStringContainsString('#e36612', $html); // the logo's orange
    }

    public function test_the_pdf_with_the_logo_is_still_small_and_one_page(): void
    {
        $this->useLogo($this->logoPng(3000, 2400, 100));

        $pdf = DocumentRenderer::invoicePdf($this->invoice())->getContent();

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertLessThan(200_000, strlen($pdf));
        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $pdf));
    }

    public function test_the_name_toggle_is_saved_from_the_settings_page(): void
    {
        $owner = Admin::create([
            'name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'secret-password',
            'role' => Admin::ROLE_OWNER, 'status' => 'active',
        ]);

        $this->actingAs($owner, 'admin')
            ->put(route('admin.settings.documents'), ['letterhead_show_name' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(AcademyProfile::get()->nameBesideLogo);

        // An unticked checkbox sends nothing, which must switch it off again.
        $this->actingAs($owner, 'admin')->put(route('admin.settings.documents'), []);
        $this->assertFalse(AcademyProfile::get()->nameBesideLogo);

        $this->actingAs($owner, 'admin')->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('letterhead_show_name', false);
    }
}
