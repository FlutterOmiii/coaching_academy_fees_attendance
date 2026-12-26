<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Batch;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\Setting;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Settings → Fees: set what each batch charges (and when fees fall due) in one
 * place, and have every billing path pick it up — including bills raised at
 * Rs 0 before any fee existed.
 */
class FeeSettingsTest extends TestCase
{
    use RefreshDatabase;

    private ?Admin $owner = null;

    private function owner(): Admin
    {
        return $this->owner ??= Admin::create([
            'name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'secret-password',
            'role' => Admin::ROLE_OWNER, 'status' => 'active',
        ]);
    }

    private function batchWithStudent(float $fee = 0, array $studentAttrs = []): array
    {
        $batch = Batch::factory()->create(['name' => 'Evening Batch', 'monthly_fee' => $fee, 'status' => 'active']);
        $student = Student::factory()->create($studentAttrs + [
            'first_name' => 'Yash', 'last_name' => 'Jaiswal',
            'guardian_name' => 'Mr Jaiswal', 'guardian_phone' => '9877777777',
        ]);
        $batch->students()->attach($student->id, ['joined_on' => now()->toDateString(), 'status' => 'active']);

        return [$batch, $student];
    }

    private function saveFees(array $fees, array $extra = [])
    {
        return $this->actingAs($this->owner(), 'admin')->put(route('admin.settings.fees'), $extra + [
            'fee_due_day' => 10, 'fee_grace_days' => 3, 'batch_fee' => $fees,
        ]);
    }

    // ------------------------------------------------------------- the panel

    public function test_the_settings_page_lists_every_batch_with_its_fee_and_flags_unbatched_students(): void
    {
        [$batch] = $this->batchWithStudent(0);
        Batch::factory()->create(['name' => 'Weekend Batch', 'monthly_fee' => 3500, 'status' => 'active']);
        Student::factory()->create(); // in no batch

        $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('Monthly fee by batch')
            ->assertSee('Evening Batch')
            ->assertSee('no fee set')
            ->assertSee('Weekend Batch')
            ->assertSee('name="batch_fee['.$batch->id.']"', false)
            ->assertSee('not in any batch');
    }

    public function test_saving_sets_the_batch_fee_and_creates_its_monthly_tuition_structure(): void
    {
        [$batch] = $this->batchWithStudent(0);

        $this->saveFees([$batch->id => '2500'])->assertSessionHasNoErrors();

        $this->assertEquals(2500, (float) $batch->fresh()->monthly_fee);

        $structure = FeeStructure::where('batch_id', $batch->id)->sole();
        $this->assertSame('tuition', $structure->type);
        $this->assertSame('monthly', $structure->frequency);
        $this->assertSame('active', $structure->status);
        $this->assertEquals(2500, (float) $structure->amount);
    }

    public function test_changing_the_fee_again_updates_the_same_structure(): void
    {
        [$batch] = $this->batchWithStudent(0);

        $this->saveFees([$batch->id => '2500']);
        $this->saveFees([$batch->id => '3000']);

        $this->assertSame(1, FeeStructure::where('batch_id', $batch->id)->count());
        $this->assertEquals(3000, (float) FeeStructure::where('batch_id', $batch->id)->value('amount'));
        $this->assertEquals(3000, (float) $batch->fresh()->monthly_fee);
    }

    public function test_a_zero_fee_does_not_invent_a_structure(): void
    {
        [$batch] = $this->batchWithStudent(0);

        $this->saveFees([$batch->id => '0']);

        $this->assertSame(0, FeeStructure::count());
    }

    public function test_due_day_and_grace_days_are_saved(): void
    {
        $this->saveFees([], ['fee_due_day' => 5, 'fee_grace_days' => 7])->assertSessionHasNoErrors();

        $this->assertSame('5', (string) Setting::get('fee_due_day'));
        $this->assertSame(5, FeeInvoice::dueDay());
        $this->assertSame(7, FeeInvoice::graceDays());
    }

    public function test_bad_values_are_rejected(): void
    {
        [$batch] = $this->batchWithStudent(1000);

        $this->saveFees([$batch->id => '-5'])->assertSessionHasErrors('batch_fee.'.$batch->id);
        $this->saveFees([$batch->id => 'lots'])->assertSessionHasErrors('batch_fee.'.$batch->id);
        $this->saveFees([], ['fee_due_day' => 30])->assertSessionHasErrors('fee_due_day');

        $this->assertEquals(1000, (float) $batch->fresh()->monthly_fee);
    }

    public function test_only_people_who_manage_settings_can_change_fees(): void
    {
        [$batch] = $this->batchWithStudent(1000);
        $coach = Admin::create([
            'name' => 'Coach', 'email' => 'coach@example.com', 'password' => 'secret-password',
            'role' => Admin::ROLE_COACH, 'status' => 'active',
        ]);

        $this->actingAs($coach, 'admin')
            ->put(route('admin.settings.fees'), ['fee_due_day' => 10, 'fee_grace_days' => 0, 'batch_fee' => [$batch->id => '1']])
            ->assertForbidden();

        $this->assertEquals(1000, (float) $batch->fresh()->monthly_fee);
    }

    // ------------------------------------------- the fee reaches every bill

    public function test_after_setting_the_fee_send_bill_bills_the_student(): void
    {
        [$batch, $student] = $this->batchWithStudent(0);

        // Before: nothing to bill.
        $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.fees.index'))->assertOk()->assertSee('No fee set');

        $this->saveFees([$batch->id => '2500']);

        $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.fees.index'))->assertOk()->assertSee('Send Bill');

        $this->actingAs($this->owner(), 'admin')
            ->post(route('admin.fees.send-bill', $student), ['month' => now()->format('Y-m')])
            ->assertRedirectContains('https://wa.me/919877777777');

        $this->assertEquals(2500, (float) FeeInvoice::where('student_id', $student->id)->sole()->total_amount);
    }

    public function test_bulk_generate_invoices_uses_the_fee_set_in_settings(): void
    {
        [$batch, $student] = $this->batchWithStudent(0);
        $this->saveFees([$batch->id => '2500']);

        $this->actingAs($this->owner(), 'admin')
            ->post(route('admin.fees.invoices.generate'), ['billing_period' => now()->startOfMonth()->toDateString()])
            ->assertSessionHasNoErrors();

        $this->assertEquals(2500, (float) FeeInvoice::where('student_id', $student->id)->sole()->total_amount);
    }

    // -------------------------------------------- bills raised at Rs 0 earlier

    private function zeroInvoice(Student $student): FeeInvoice
    {
        return FeeInvoice::create([
            'invoice_no' => 'INV-ZERO-1', 'student_id' => $student->id,
            'billing_period' => now()->startOfMonth()->toDateString(),
            'amount' => 0, 'discount' => 0, 'late_fee' => 0, 'total_amount' => 0, 'paid_amount' => 0,
            'issue_date' => now()->startOfMonth()->toDateString(),
            'due_date' => now()->startOfMonth()->addDays(9)->toDateString(), 'status' => 'paid',
        ]);
    }

    public function test_a_zero_invoice_is_shown_as_no_fee_set_not_as_paid(): void
    {
        [, $student] = $this->batchWithStudent(0);
        $this->zeroInvoice($student);

        $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.fees.index'))
            ->assertOk()
            ->assertSee('No fee set')
            ->assertDontSee('Cleared')
            ->assertDontSee('text-sm font-bold">🟢 Paid</span>', false); // the row badge (the filter chip also says Paid)
    }

    public function test_a_zero_invoice_is_repriced_once_the_fee_is_set(): void
    {
        [$batch, $student] = $this->batchWithStudent(0);
        $zero = $this->zeroInvoice($student);

        $this->saveFees([$batch->id => '2800']);

        $response = $this->actingAs($this->owner(), 'admin')
            ->post(route('admin.fees.send-bill', $student), ['month' => now()->format('Y-m')]);

        // Same invoice, now a real bill — not a second one.
        $this->assertSame(1, FeeInvoice::where('student_id', $student->id)->count());
        $invoice = $zero->fresh();
        $this->assertEquals(2800, (float) $invoice->amount);
        $this->assertEquals(2800, (float) $invoice->total_amount);
        $this->assertEquals(2800, (float) $invoice->balance_amount);
        $this->assertNotSame('paid', $invoice->status);

        $message = rawurldecode(explode('?text=', $response->headers->get('Location'), 2)[1]);
        $this->assertStringContainsString('2,800', $message);
        $this->assertStringNotContainsString('fully paid', $message);
    }

    public function test_a_full_scholarship_invoice_stays_paid_and_is_never_repriced(): void
    {
        [$batch, $student] = $this->batchWithStudent(2800);

        $scholarship = FeeInvoice::create([
            'invoice_no' => 'INV-SCHOL-1', 'student_id' => $student->id,
            'billing_period' => now()->startOfMonth()->toDateString(),
            'amount' => 2800, 'discount' => 2800, 'late_fee' => 0, 'total_amount' => 0, 'paid_amount' => 0,
            'issue_date' => now()->startOfMonth()->toDateString(),
            'due_date' => now()->startOfMonth()->addDays(9)->toDateString(), 'status' => 'paid',
        ]);

        $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.fees.index'))
            ->assertOk()
            ->assertSee('Cleared')
            ->assertDontSee('No fee set');

        $this->actingAs($this->owner(), 'admin')
            ->post(route('admin.fees.send-bill', $student), ['month' => now()->format('Y-m')]);

        $this->assertEquals(0, (float) $scholarship->fresh()->total_amount);
        $this->assertSame(1, FeeInvoice::where('student_id', $student->id)->count());
    }
}
