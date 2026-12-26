<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\FeeInvoice;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every student on the Pending Fees page must get a WhatsApp reminder button —
 * including those the academy has not billed yet, who used to get a blank cell.
 */
class PendingFeesWhatsAppTest extends TestCase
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

    /** Pull the decoded WhatsApp message out of the wa.me link for a phone number. */
    private function messageFor(string $html, string $number): ?string
    {
        if (! preg_match('#https://wa\.me/'.$number.'\?text=([^"\s]+)#', html_entity_decode($html), $m)) {
            return null;
        }

        return rawurldecode($m[1]);
    }

    public function test_an_unbilled_pending_student_still_gets_a_whatsapp_reminder(): void
    {
        Student::factory()->create([
            'first_name' => 'Una', 'last_name' => 'Billed',
            'guardian_name' => 'Mrs Billed', 'guardian_phone' => '9811111111',
        ]);

        $html = $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.fees.pending'))
            ->assertOk()
            ->assertSee('rel="noopener"', false) // the per-row wa.me anchor
            ->assertDontSee('No mobile')
            ->getContent();

        $message = $this->messageFor($html, '919811111111');

        $this->assertNotNull($message, 'no wa.me link was rendered for the unbilled student');
        $this->assertStringContainsString('Dear Mrs Billed', $message);
        $this->assertStringContainsString('Una Billed', $message);
        $this->assertStringContainsString(now()->format('F Y'), $message);
    }

    public function test_an_unbilled_student_is_not_logged_against_a_missing_invoice(): void
    {
        Student::factory()->create(['guardian_phone' => '9822222222']);

        // Logging needs an invoice, so the unbilled button must not call the logger.
        $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.fees.pending'))
            ->assertOk()
            ->assertDontSee('onclick="feeWaLog(', false);
    }

    public function test_a_billed_student_gets_the_invoice_reminder_and_it_is_logged(): void
    {
        $student = Student::factory()->create([
            'guardian_name' => 'Mr Invoiced', 'guardian_phone' => '9833333333',
        ]);

        $invoice = FeeInvoice::create([
            'invoice_no' => 'INV-TEST-00001',
            'student_id' => $student->id,
            'billing_period' => now()->startOfMonth()->toDateString(),
            'amount' => 1500, 'discount' => 0, 'late_fee' => 0, 'total_amount' => 1500, 'paid_amount' => 0,
            'issue_date' => now()->startOfMonth()->toDateString(),
            'due_date' => now()->addDays(5)->toDateString(), 'status' => 'pending',
        ]);

        $response = $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.fees.pending'))
            ->assertOk()
            ->assertSee('onclick="feeWaLog('.$invoice->id.')"', false);

        $message = $this->messageFor($response->getContent(), '919833333333');

        $this->assertNotNull($message);
        $this->assertStringContainsString('Dear Mr Invoiced', $message);
        $this->assertStringContainsString('1,500', $message);
        $this->assertStringContainsString('/invoice/'.$invoice->id, $message); // signed invoice link
    }

    public function test_a_student_with_no_valid_mobile_is_flagged_instead_of_left_blank(): void
    {
        Student::factory()->create(['guardian_phone' => '123']);

        $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.fees.pending'))
            ->assertOk()
            ->assertSee('No mobile')
            ->assertDontSee('https://wa.me/', false);
    }

    public function test_an_overdue_unbilled_message_does_not_ask_to_pay_before_a_past_date(): void
    {
        Student::factory()->create(['guardian_phone' => '9844444444']);

        // Last month's due date is long gone.
        $month = now()->subMonth()->startOfMonth()->format('Y-m');

        $html = $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.fees.pending', ['month' => $month]))
            ->assertOk()
            ->getContent();

        $message = $this->messageFor($html, '919844444444');

        $this->assertNotNull($message);
        $this->assertStringContainsString('was due on', $message);
        $this->assertStringContainsString('still remaining', $message);
        $this->assertStringNotContainsString('please pay before', $message);
    }
}
