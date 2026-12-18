<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Batch;
use App\Models\Coach;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\Setting;
use App\Models\Student;
use App\Support\AcademyProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Professional parent invoices and coach salary slips: the signed links people
 * open from WhatsApp, the PDFs, the admin screens, and who may reach them.
 */
class DocumentsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role): Admin
    {
        return Admin::create([
            'name' => ucfirst($role), 'email' => $role.'@example.com',
            'password' => 'secret-password', 'role' => $role, 'status' => 'active',
        ]);
    }

    /** A partly paid ₹2,800 invoice with one ₹1,200 UPI payment. */
    private function invoice(): FeeInvoice
    {
        $student = Student::factory()->create([
            'first_name' => 'Aditya', 'last_name' => 'Gupta',
            'guardian_name' => 'Vivaan Gupta', 'guardian_phone' => '9142385064',
        ]);
        $batch = Batch::factory()->create(['name' => 'Under 14 Development']);

        $invoice = FeeInvoice::create([
            'invoice_no' => 'INV-2026-00761', 'student_id' => $student->id, 'batch_id' => $batch->id,
            'billing_period' => '2026-08-01', 'amount' => 2800, 'discount' => 0, 'late_fee' => 0,
            'total_amount' => 2800, 'paid_amount' => 0, 'issue_date' => '2026-08-01',
            'due_date' => '2026-08-10', 'status' => 'pending',
        ]);

        FeePayment::create([
            'receipt_no' => 'RCP-2026-00665', 'fee_invoice_id' => $invoice->id, 'student_id' => $student->id,
            'amount' => 1200, 'payment_date' => '2026-08-25', 'mode' => 'upi', 'status' => 'completed',
        ]);

        return $invoice->fresh();
    }

    /** A coach paid ₹25,500 + ₹27,000 for August 2026. */
    private function coachWithSalary(): Coach
    {
        $coach = Coach::create([
            'coach_code' => 'COH0009', 'first_name' => 'Anil', 'last_name' => 'Sakpal', 'phone' => '9111111111',
            'specialization' => 'batting', 'joining_date' => '2026-08-03', 'monthly_salary' => 52500, 'status' => 'active',
        ]);
        $category = ExpenseCategory::create(['name' => 'Coach Salary', 'color' => '#805dca', 'status' => 'active']);

        foreach ([['2026-08-19', 25500], ['2026-08-25', 27000]] as [$date, $amount]) {
            Expense::create([
                'expense_category_id' => $category->id, 'coach_id' => $coach->id, 'salary_month' => '2026-08-01',
                'title' => 'Salary', 'amount' => $amount, 'expense_date' => $date, 'payment_method' => 'upi',
            ]);
        }

        return $coach;
    }

    // ------------------------------------------------------------ fee invoice

    public function test_parent_opens_a_professional_invoice_from_the_signed_link(): void
    {
        Setting::put('academy_name', 'Mumbai Cricket Academy');
        Setting::put('payment_instructions', 'UPI: academy@upi');
        $invoice = $this->invoice();

        $this->get(URL::signedRoute('public.invoice', ['invoice' => $invoice->id]))
            ->assertOk()
            ->assertSee('Mumbai Cricket Academy')
            ->assertSee('INV-2026-00761')
            ->assertSee('PARTIALLY PAID')
            ->assertSee('Vivaan Gupta')               // billed to the guardian…
            ->assertSee('Aditya Gupta')               // …for the student
            ->assertSee('Under 14 Development')
            ->assertSee('₹2,800.00')
            ->assertSee('₹1,600.00')                  // balance due
            ->assertSee('Rupees One Thousand Six Hundred Only')
            ->assertSee('RCP-2026-00665')             // payment received
            ->assertSee('UPI: academy@upi')           // how to pay
            ->assertSee('Download PDF');
    }

    public function test_a_fully_paid_invoice_is_stamped_paid_and_hides_payment_instructions(): void
    {
        Setting::put('payment_instructions', 'UPI: academy@upi');
        $invoice = $this->invoice();
        FeePayment::create([
            'receipt_no' => 'RCP-2026-00666', 'fee_invoice_id' => $invoice->id, 'student_id' => $invoice->student_id,
            'amount' => 1600, 'payment_date' => '2026-08-28', 'mode' => 'cash', 'status' => 'completed',
        ]);

        $this->get(URL::signedRoute('public.invoice', ['invoice' => $invoice->id]))
            ->assertOk()
            ->assertSee('class="stamp"', false)
            ->assertSee('Total paid (in words)')
            ->assertSee('Rupees Two Thousand Eight Hundred Only')
            ->assertDontSee('UPI: academy@upi');
    }

    public function test_the_invoice_link_cannot_be_opened_unsigned_or_tampered_with(): void
    {
        $invoice = $this->invoice();

        $this->get(route('public.invoice', ['invoice' => $invoice->id]))->assertForbidden();
        $this->get(route('public.invoice.pdf', ['invoice' => $invoice->id]))->assertForbidden();

        // A signature for invoice 1 must not open another invoice.
        $other = URL::signedRoute('public.invoice', ['invoice' => $invoice->id + 1]);
        $this->get(str_replace('/invoice/'.($invoice->id + 1), '/invoice/'.$invoice->id, $other))->assertForbidden();
    }

    public function test_the_invoice_downloads_as_a_real_pdf(): void
    {
        $invoice = $this->invoice();

        $response = $this->get(URL::signedRoute('public.invoice.pdf', ['invoice' => $invoice->id]))->assertOk();

        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('Invoice-INV-2026-00761.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        // Fonts are subset-embedded, so a PDF stays small enough to send on mobile data.
        $this->assertLessThan(200 * 1024, strlen($response->getContent()));
    }

    public function test_the_admin_can_view_and_download_the_same_invoice(): void
    {
        $invoice = $this->invoice();
        $owner = $this->admin(Admin::ROLE_OWNER);

        $this->actingAs($owner, 'admin')->get(route('admin.fees.invoices.document', $invoice))
            ->assertOk()->assertSee('INV-2026-00761')->assertSee('Send to Parent')->assertSee('Back to invoice');

        $this->actingAs($owner, 'admin')->get(route('admin.fees.invoices.pdf', $invoice))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_coaches_cannot_reach_invoices_or_salary_slips(): void
    {
        $invoice = $this->invoice();
        $coach = $this->coachWithSalary();
        $coachLogin = $this->admin(Admin::ROLE_COACH);

        $this->actingAs($coachLogin, 'admin')->get(route('admin.fees.invoices.document', $invoice))->assertForbidden();
        $this->actingAs($coachLogin, 'admin')->get(route('admin.fees.invoices.pdf', $invoice))->assertForbidden();
        $this->actingAs($coachLogin, 'admin')->get(route('admin.expenses.salaries.slip', [$coach, '2026-08']))->assertForbidden();
        $this->actingAs($coachLogin, 'admin')->get(route('admin.expenses.salaries.slip.pdf', [$coach, '2026-08']))->assertForbidden();
    }

    public function test_the_whatsapp_share_message_links_to_the_invoice(): void
    {
        $message = $this->invoice()->shareMessage();

        $this->assertStringContainsString('INV-2026-00761', $message);
        $this->assertStringContainsString('/invoice/', $message);
        $this->assertStringContainsString('signature=', $message);
        $this->assertStringContainsString('₹1,600.00', $message);
    }

    // ----------------------------------------------------------- salary slip

    public function test_coach_opens_their_salary_slip_from_the_signed_link(): void
    {
        Setting::put('academy_name', 'Mumbai Cricket Academy');
        $coach = $this->coachWithSalary();

        $this->get(URL::signedRoute('public.salary-slip', ['coach' => $coach->id, 'month' => '2026-08']))
            ->assertOk()
            ->assertSee('SALARY SLIP')
            ->assertSee('SAL-202608-COH0009')
            ->assertSee('Anil Sakpal')
            ->assertSee('Batting Coach')
            ->assertSee('August 2026')
            ->assertSee('₹52,500.00')                 // both instalments summed
            ->assertSee('₹25,500.00')
            ->assertSee('₹27,000.00')
            ->assertSee('2 instalments')
            ->assertSee('Rupees Fifty Two Thousand Five Hundred Only')
            ->assertSee('FY 2026–27');
    }

    public function test_a_salary_slip_exists_only_for_a_month_with_payments(): void
    {
        $coach = $this->coachWithSalary();

        $this->get(URL::signedRoute('public.salary-slip', ['coach' => $coach->id, 'month' => '2026-09']))->assertNotFound();
        $this->get(URL::signedRoute('public.salary-slip', ['coach' => $coach->id, 'month' => '2026-13']))->assertNotFound();
        $this->get(route('public.salary-slip', ['coach' => $coach->id, 'month' => '2026-08']))->assertForbidden();
    }

    public function test_a_salary_slip_downloads_as_a_real_pdf(): void
    {
        $coach = $this->coachWithSalary();

        $response = $this->get(URL::signedRoute('public.salary-slip.pdf', ['coach' => $coach->id, 'month' => '2026-08']))
            ->assertOk();

        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('Salary-Slip-SAL-202608-COH0009.pdf', $response->headers->get('Content-Disposition'));
    }

    public function test_the_admin_salary_screens_link_to_the_slip(): void
    {
        $coach = $this->coachWithSalary();
        $owner = $this->admin(Admin::ROLE_OWNER);

        $this->actingAs($owner, 'admin')->get(route('admin.expenses.salaries.slip', [$coach, '2026-08']))
            ->assertOk()->assertSee('SAL-202608-COH0009')->assertSee('Send to Coach')->assertSee('Salary history');

        $this->actingAs($owner, 'admin')->get(route('admin.expenses.salaries.history', $coach))
            ->assertOk()->assertSee(route('admin.expenses.salaries.slip', [$coach, '2026-08']), false);

        $this->actingAs($owner, 'admin')->get(route('admin.expenses.salaries', ['month' => '2026-08']))
            ->assertOk()->assertSee(route('admin.expenses.salaries.slip', [$coach, '2026-08']), false);
    }

    public function test_paying_a_salary_hands_back_the_slip_and_the_coach_message_carries_it(): void
    {
        $coach = Coach::create([
            'coach_code' => 'COH0010', 'first_name' => 'Ravi', 'last_name' => 'Kumar', 'phone' => '9222222222',
            'specialization' => 'bowling', 'joining_date' => '2026-01-01', 'monthly_salary' => 30000, 'status' => 'active',
        ]);

        $response = $this->actingAs($this->admin(Admin::ROLE_OWNER), 'admin')->post(route('admin.expenses.salaries.store'), [
            'coach_id' => $coach->id, 'amount' => 30000, 'salary_month' => '2026-11',
            'expense_date' => '2026-12-01', 'payment_method' => 'upi',
        ]);

        $response->assertRedirect();
        $wa = session('salary_wa');
        $this->assertSame(route('admin.expenses.salaries.slip', [$coach, '2026-11']), $wa['slip']);
        $this->assertStringContainsString('/salary-slip/'.$coach->id.'/2026-11', urldecode($wa['link']));
    }

    // -------------------------------------------------------------- settings

    public function test_document_details_are_saved_and_printed_on_the_letterhead(): void
    {
        Storage::fake('public');
        $owner = $this->admin(Admin::ROLE_OWNER);

        $this->actingAs($owner, 'admin')->put(route('admin.settings.documents'), [
            'academy_address' => 'Sports Complex Road, Pune',
            'academy_phone' => '+91 98765 00000',
            'academy_email' => 'accounts@academy.test',
            'academy_website' => 'www.academy.test',
            'payment_instructions' => "UPI: pay@academy\nIFSC: HDFC0001234",
            'invoice_terms' => 'Fees are non-refundable.',
            'signatory_name' => 'Deepak Patil',
            'signatory_title' => 'Director',
            'signature' => UploadedFile::fake()->image('sign.png', 300, 100),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $academy = AcademyProfile::get();
        $this->assertSame('Sports Complex Road, Pune', $academy->address);
        $this->assertSame('Director', $academy->signatoryTitle);
        $this->assertNotNull($academy->signaturePath);

        $invoice = $this->invoice();
        $this->get(URL::signedRoute('public.invoice', ['invoice' => $invoice->id]))
            ->assertOk()
            ->assertSee('Sports Complex Road, Pune')
            ->assertSee('accounts@academy.test')
            ->assertSee('UPI: pay@academy')
            ->assertSee('Fees are non-refundable.')
            ->assertSee('Deepak Patil')
            ->assertSee('Director');

        // …and the PDF still builds with the signature image embedded.
        $this->get(URL::signedRoute('public.invoice.pdf', ['invoice' => $invoice->id]))->assertOk();
    }

    public function test_only_users_who_manage_settings_can_change_document_details(): void
    {
        $this->actingAs($this->admin(Admin::ROLE_COACH), 'admin')
            ->put(route('admin.settings.documents'), ['academy_address' => 'Nope'])
            ->assertForbidden();
    }

    public function test_a_bad_email_is_rejected(): void
    {
        $this->actingAs($this->admin(Admin::ROLE_OWNER), 'admin')
            ->put(route('admin.settings.documents'), ['academy_email' => 'not-an-email'])
            ->assertSessionHasErrors('academy_email');
    }
}
