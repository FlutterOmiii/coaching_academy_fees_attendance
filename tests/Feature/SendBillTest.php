<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Batch;
use App\Models\FeeInvoice;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fee Collection rows get a "Send Bill" button that opens WhatsApp to the
 * guardian with the invoice link ready — billing the student on the spot when
 * no invoice exists yet — and the History popup actually opens.
 */
class SendBillTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = Admin::ROLE_OWNER): Admin
    {
        return Admin::create([
            'name' => ucfirst($role),
            'email' => $role.'@example.com',
            'password' => 'secret-password',
            'role' => $role,
            'status' => 'active',
        ]);
    }

    /** An active student in a batch that charges $fee a month. */
    private function student(float $fee = 2800, array $attrs = []): Student
    {
        $student = Student::factory()->create($attrs + [
            'first_name' => 'Sia', 'last_name' => 'Sharma',
            'guardian_name' => 'Mrs Sharma', 'guardian_phone' => '9855555555',
        ]);

        if ($fee > 0) {
            $batch = Batch::factory()->create(['monthly_fee' => $fee]);
            $batch->students()->attach($student->id, ['joined_on' => now()->toDateString(), 'status' => 'active']);
        }

        return $student;
    }

    private function messageFrom(string $waUrl): string
    {
        $this->assertMatchesRegularExpression('#^https://wa\.me/\d+\?text=#', $waUrl);

        return rawurldecode(explode('?text=', $waUrl, 2)[1]);
    }

    // ------------------------------------------------------------ the page

    public function test_an_unbilled_student_gets_a_send_bill_form(): void
    {
        $student = $this->student(2800);

        $this->actingAs($this->admin(), 'admin')
            ->get(route('admin.fees.index'))
            ->assertOk()
            ->assertSee('Send Bill')
            ->assertSee(route('admin.fees.send-bill', $student), false);
    }

    public function test_a_billed_student_gets_a_direct_whatsapp_link_with_the_invoice(): void
    {
        $student = $this->student(2800);
        $invoice = FeeInvoice::create([
            'invoice_no' => 'INV-TEST-00042', 'student_id' => $student->id,
            'billing_period' => now()->startOfMonth()->toDateString(),
            'amount' => 2800, 'discount' => 0, 'late_fee' => 0, 'total_amount' => 2800, 'paid_amount' => 0,
            'issue_date' => now()->startOfMonth()->toDateString(),
            'due_date' => now()->startOfMonth()->addDays(9)->toDateString(), 'status' => 'pending',
        ]);

        $html = $this->actingAs($this->admin(), 'admin')
            ->get(route('admin.fees.index'))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('#href="(https://wa\.me/919855555555\?text=[^"]+)"#', $html);
        preg_match('#href="(https://wa\.me/919855555555\?text=[^"]+)"#', $html, $m);

        $message = $this->messageFrom(html_entity_decode($m[1]));
        $this->assertStringContainsString('Dear Mrs Sharma', $message);
        $this->assertStringContainsString('INV-TEST-00042', $message);
        $this->assertStringContainsString('/invoice/'.$invoice->id, $message);
    }

    public function test_students_with_nothing_to_bill_or_nobody_to_send_to_are_flagged(): void
    {
        $this->student(0, ['first_name' => 'Nofee', 'guardian_phone' => '9866666666']);
        $this->student(1500, ['first_name' => 'Nophone', 'guardian_phone' => '12']);

        $this->actingAs($this->admin(), 'admin')
            ->get(route('admin.fees.index'))
            ->assertOk()
            ->assertSee('No fee set')
            ->assertSee('No mobile')
            ->assertDontSee('Send Bill'); // neither can be billed
    }

    public function test_coaches_do_not_see_send_bill(): void
    {
        $this->student(2800);

        // Coaches hold no finance abilities; the whole screen is closed to them.
        $this->actingAs($this->admin(Admin::ROLE_COACH), 'admin')
            ->get(route('admin.fees.index'))
            ->assertForbidden();
    }

    // ----------------------------------------------------------- the action

    public function test_send_bill_bills_the_student_and_opens_whatsapp(): void
    {
        $student = $this->student(2800);
        $month = now()->format('Y-m');

        $response = $this->actingAs($this->admin(), 'admin')
            ->post(route('admin.fees.send-bill', $student), ['month' => $month]);

        $invoice = FeeInvoice::where('student_id', $student->id)->sole();
        $this->assertEquals(2800, (float) $invoice->total_amount);
        $this->assertSame(now()->startOfMonth()->toDateString(), $invoice->billing_period->toDateString());

        $response->assertRedirectContains('https://wa.me/919855555555?text=');
        $message = $this->messageFrom($response->headers->get('Location'));
        $this->assertStringContainsString('Dear Mrs Sharma', $message);
        $this->assertStringContainsString($invoice->invoice_no, $message);
        $this->assertStringContainsString('/invoice/'.$invoice->id, $message);
        $this->assertStringContainsString('2,800', $message);
    }

    public function test_sending_the_bill_twice_does_not_create_a_second_invoice(): void
    {
        $student = $this->student(2800);
        $admin = $this->admin();
        $month = now()->format('Y-m');

        $this->actingAs($admin, 'admin')->post(route('admin.fees.send-bill', $student), ['month' => $month]);
        $this->actingAs($admin, 'admin')->post(route('admin.fees.send-bill', $student), ['month' => $month]);

        $this->assertSame(1, FeeInvoice::where('student_id', $student->id)->count());
    }

    public function test_a_paid_invoice_can_still_be_sent_and_says_so(): void
    {
        $student = $this->student(2800);
        $month = now()->format('Y-m');
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->post(route('admin.fees.send-bill', $student), ['month' => $month]);
        $invoice = FeeInvoice::where('student_id', $student->id)->sole();
        $invoice->forceFill(['paid_amount' => 2800, 'status' => 'paid'])->save(); // balance is a generated column

        $response = $this->actingAs($admin, 'admin')->post(route('admin.fees.send-bill', $student), ['month' => $month]);

        $this->assertStringContainsString('fully paid', $this->messageFrom($response->headers->get('Location')));
    }

    public function test_a_student_with_no_fee_is_not_billed(): void
    {
        $student = $this->student(0);

        $this->actingAs($this->admin(), 'admin')
            ->from(route('admin.fees.index'))
            ->post(route('admin.fees.send-bill', $student), ['month' => now()->format('Y-m')])
            ->assertRedirect(route('admin.fees.index'))
            ->assertSessionHas('error');

        $this->assertSame(0, FeeInvoice::count());
    }

    public function test_a_student_with_no_mobile_is_not_billed(): void
    {
        $student = $this->student(2800, ['guardian_phone' => '12']);

        $this->actingAs($this->admin(), 'admin')
            ->from(route('admin.fees.index'))
            ->post(route('admin.fees.send-bill', $student), ['month' => now()->format('Y-m')])
            ->assertRedirect(route('admin.fees.index'))
            ->assertSessionHas('error');

        $this->assertSame(0, FeeInvoice::count());
    }

    public function test_coaches_cannot_send_bills(): void
    {
        $student = $this->student(2800);

        $this->actingAs($this->admin(Admin::ROLE_COACH), 'admin')
            ->post(route('admin.fees.send-bill', $student), ['month' => now()->format('Y-m')])
            ->assertForbidden();

        $this->assertSame(0, FeeInvoice::count());
    }

    // ------------------------------------------------------ History popup

    /**
     * Regression: the popup's body used <template x-if="!loading">. history()
     * changes hist and loading in the same tick, which made Alpine tear that
     * block down mid-flush and skip the modal's own show effect — so tapping
     * History did nothing. The body must stay in the DOM and toggle with x-show.
     */
    public function test_the_history_popup_body_is_not_an_x_if_block(): void
    {
        $this->student(2800);

        $html = $this->actingAs($this->admin(), 'admin')
            ->get(route('admin.fees.index'))
            ->assertOk()
            ->assertSee('History')
            ->getContent();

        $this->assertStringNotContainsString('x-if="!loading"', $html);
        $this->assertStringContainsString('x-show="!loading"', $html);
    }
}
