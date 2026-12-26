<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\FeeInvoice;
use App\Models\FeeMatch;
use App\Models\FeePayment;
use App\Models\MatchFee;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * Receipts are the same professional documents as invoices: one template for
 * the parent's WhatsApp link, the PDF and the admin screen, for both monthly
 * fees and match fees.
 */
class ReceiptDocumentTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Admin> */
    private array $admins = [];

    private function admin(string $role = Admin::ROLE_OWNER): Admin
    {
        return $this->admins[$role] ??= Admin::create([
            'name' => ucfirst($role), 'email' => $role.'@example.com', 'password' => 'secret-password',
            'role' => $role, 'status' => 'active',
        ]);
    }

    private function student(): Student
    {
        return Student::factory()->create([
            'first_name' => 'Aditya', 'last_name' => 'Gupta',
            'guardian_name' => 'Vivaan Gupta', 'guardian_phone' => '9142385064',
        ]);
    }

    private function invoice(Student $student, float $total = 2800): FeeInvoice
    {
        return FeeInvoice::create([
            'invoice_no' => 'INV-2026-00761', 'student_id' => $student->id,
            'billing_period' => '2026-08-01', 'amount' => $total, 'discount' => 0, 'late_fee' => 0,
            'total_amount' => $total, 'paid_amount' => 0, 'issue_date' => '2026-08-01',
            'due_date' => '2026-08-10', 'status' => 'pending',
        ]);
    }

    private function pay(FeeInvoice $invoice, float $amount, string $receiptNo, array $extra = []): FeePayment
    {
        return FeePayment::create($extra + [
            'receipt_no' => $receiptNo, 'fee_invoice_id' => $invoice->id, 'student_id' => $invoice->student_id,
            'amount' => $amount, 'payment_date' => '2026-08-25', 'mode' => 'upi', 'status' => 'completed',
        ]);
    }

    private function signed(FeePayment $p): string
    {
        return URL::signedRoute('public.receipt', ['payment' => $p->id]);
    }

    private function matchFee(string $status = 'paid'): MatchFee
    {
        $match = FeeMatch::create([
            'title' => 'SRT Challengers Trophy', 'match_date' => '2026-08-27', 'venue' => 'Bhivandi', 'fee_amount' => 2900,
        ]);

        return MatchFee::create([
            'fee_match_id' => $match->id, 'student_id' => $this->student()->id, 'amount' => 2900,
            'status' => $status, 'payment_date' => '2026-08-25', 'mode' => 'cash', 'receipt_no' => 'MFR-2026-00008',
        ]);
    }

    // ---------------------------------------------------- the parent's link

    public function test_a_parent_opens_a_professional_receipt_from_the_signed_link(): void
    {
        $payment = $this->pay($this->invoice($this->student()), 1200, 'RCP-2026-00665', ['reference_no' => 'UTR778899']);

        $this->get($this->signed($payment))
            ->assertOk()
            ->assertSee('RECEIPT', false)
            ->assertSee('RCP-2026-00665')
            ->assertSee('Vivaan Gupta')              // received from
            ->assertSee('Aditya Gupta')
            ->assertSee('UTR778899')
            ->assertSee('₹1,200.00')
            ->assertSee('Rupees One Thousand Two Hundred Only')
            ->assertSee('class="stripe"', false)     // the brand letterhead, same as the invoice
            ->assertSee('Download PDF')
            ->assertDontSee('masthead', false);      // the old app-style banner is gone
    }

    public function test_the_receipt_link_cannot_be_opened_unsigned_or_tampered_with(): void
    {
        $payment = $this->pay($this->invoice($this->student()), 1200, 'RCP-2026-00665');

        $this->get(route('public.receipt', $payment))->assertForbidden();
        $this->get($this->signed($payment).'x')->assertForbidden();
        $this->get(route('public.receipt.pdf', $payment))->assertForbidden();
    }

    public function test_the_receipt_downloads_as_a_small_real_pdf(): void
    {
        $payment = $this->pay($this->invoice($this->student()), 1200, 'RCP-2026-00665');

        $response = $this->get(URL::signedRoute('public.receipt.pdf', ['payment' => $payment->id]))->assertOk();

        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertLessThan(200_000, strlen($response->getContent()));
        $this->assertStringContainsString('Receipt-RCP-2026-00665.pdf', $response->headers->get('content-disposition'));
    }

    // ------------------------------------------------- the money arithmetic

    public function test_a_part_payment_shows_the_balance_that_remains_and_no_paid_stamp(): void
    {
        $payment = $this->pay($this->invoice($this->student()), 1200, 'RCP-2026-00665');

        $this->get($this->signed($payment))
            ->assertOk()
            ->assertSee('Invoice Total')
            ->assertSee('₹2,800.00')
            ->assertSee('Balance Remaining')
            ->assertSee('₹1,600.00')
            ->assertSee('A balance of ₹1,600.00 remains')
            ->assertDontSee('PAID IN FULL');
    }

    public function test_a_payment_that_settles_the_invoice_is_stamped_paid_in_full(): void
    {
        $payment = $this->pay($this->invoice($this->student()), 2800, 'RCP-2026-00664');

        $this->get($this->signed($payment))
            ->assertOk()
            ->assertSee('PAID IN FULL')
            ->assertSee('₹0.00')
            ->assertSee('settled in full');
    }

    public function test_each_receipt_shows_the_balance_as_it_stood_when_that_payment_was_taken(): void
    {
        $invoice = $this->invoice($this->student());
        $first = $this->pay($invoice, 1000, 'RCP-2026-00001');
        $second = $this->pay($invoice, 1800, 'RCP-2026-00002');

        // Opened AFTER the second payment, the first receipt must still say ₹1,800 was left.
        $this->get($this->signed($first))
            ->assertOk()
            ->assertSee('₹1,800.00')
            ->assertDontSee('Paid Earlier')
            ->assertDontSee('PAID IN FULL');

        $this->get($this->signed($second))
            ->assertOk()
            ->assertSee('Paid Earlier')
            ->assertSee('− ₹1,000.00', false)
            ->assertSee('PAID IN FULL');
    }

    // ----------------------------------------------------------- match fees

    public function test_a_paid_match_fee_has_a_professional_receipt_and_pdf(): void
    {
        $fee = $this->matchFee();

        $this->get(URL::signedRoute('public.match-receipt', ['matchFee' => $fee->id]))
            ->assertOk()
            ->assertSee('MFR-2026-00008')
            ->assertSee('SRT Challengers Trophy')
            ->assertSee('Bhivandi')
            ->assertSee('₹2,900.00')
            ->assertSee('Rupees Two Thousand Nine Hundred Only')
            ->assertSee('class="stripe"', false);

        $pdf = $this->get(URL::signedRoute('public.match-receipt.pdf', ['matchFee' => $fee->id]))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_an_unpaid_match_fee_has_no_receipt(): void
    {
        $fee = $this->matchFee('pending');

        $this->get(URL::signedRoute('public.match-receipt', ['matchFee' => $fee->id]))->assertNotFound();
        $this->get(URL::signedRoute('public.match-receipt.pdf', ['matchFee' => $fee->id]))->assertNotFound();
    }

    // --------------------------------------------------------- admin screens

    public function test_the_admin_receipt_is_the_same_document_with_send_download_and_invoice_buttons(): void
    {
        $payment = $this->pay($this->invoice($this->student()), 1200, 'RCP-2026-00665');

        $this->actingAs($this->admin(), 'admin')
            ->get(route('admin.fees.receipt', $payment))
            ->assertOk()
            ->assertSee('RCP-2026-00665')
            ->assertSee('class="stripe"', false)
            ->assertSee(route('admin.fees.receipt.pdf', $payment), false)
            ->assertSee('Send to Parent')
            ->assertSee('https://wa.me/919142385064?text=', false)
            ->assertSee('View Invoice');

        $this->actingAs($this->admin(), 'admin')
            ->get(route('admin.fees.receipt.pdf', $payment))
            ->assertOk();
    }

    public function test_the_admin_match_receipt_is_the_same_document(): void
    {
        $fee = $this->matchFee();

        $this->actingAs($this->admin(), 'admin')
            ->get(route('admin.fees.matches.receipt', $fee))
            ->assertOk()
            ->assertSee('MFR-2026-00008')
            ->assertSee('class="stripe"', false)
            ->assertSee(route('admin.fees.matches.receipt.pdf', $fee), false)
            ->assertSee('Send to Parent');

        $this->actingAs($this->admin(), 'admin')
            ->get(route('admin.fees.matches.receipt.pdf', $fee))
            ->assertOk();
    }

    public function test_coaches_cannot_open_receipts_in_the_admin(): void
    {
        $payment = $this->pay($this->invoice($this->student()), 1200, 'RCP-2026-00665');
        $coach = $this->admin(Admin::ROLE_COACH);

        $this->actingAs($coach, 'admin')->get(route('admin.fees.receipt', $payment))->assertForbidden();
        $this->actingAs($coach, 'admin')->get(route('admin.fees.receipt.pdf', $payment))->assertForbidden();
    }

    public function test_the_whatsapp_receipt_message_links_to_the_new_document(): void
    {
        $payment = $this->pay($this->invoice($this->student()), 1200, 'RCP-2026-00665');

        preg_match('#https?://\S+/receipt/\d+\?\S+#', $payment->receiptMessage(), $m);
        $this->assertNotEmpty($m, 'the message must carry a signed receipt link');
        $this->get($m[0])->assertOk()->assertSee('class="stripe"', false);
    }

    public function test_the_old_app_style_receipt_template_is_gone(): void
    {
        $this->assertFalse(View::exists('public.document'));
        $this->assertFalse(View::exists('admin.fees.receipt'));
        $this->assertFalse(View::exists('admin.fees.matches.receipt'));
    }
}
