<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Student photos are shown on the list and the detail page, and tapping either
 * opens the photo full screen through the shared viewer in layout/admin.
 */
class StudentPhotoZoomTest extends TestCase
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

    public function test_detail_page_photo_is_tappable(): void
    {
        $student = Student::factory()->create(['photo' => 'students/example.jpg']);

        $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.students.show', $student))
            ->assertOk()
            ->assertSee('data-photo-zoom="', false)
            ->assertSee('students/example.jpg', false)
            ->assertSee("className = 'photo-lightbox'", false); // the shared viewer is on the page
    }

    public function test_detail_page_without_a_photo_has_no_tap_target(): void
    {
        $student = Student::factory()->create(['photo' => null]);

        $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.students.show', $student))
            ->assertOk()
            ->assertDontSee('data-photo-zoom="', false);
    }

    public function test_student_list_shows_real_photos_that_open_full_screen(): void
    {
        Student::factory()->create(['first_name' => 'Pia', 'last_name' => 'Photo', 'photo' => 'students/pia.jpg']);
        Student::factory()->create(['first_name' => 'Ian', 'last_name' => 'Initials', 'photo' => null]);

        $response = $this->actingAs($this->owner(), 'admin')
            ->get(route('admin.students.index'))
            ->assertOk();

        // The student with a photo gets a thumbnail wired to the viewer…
        $response->assertSee('data-photo-zoom="', false)
            ->assertSee('students/pia.jpg', false)
            ->assertSee('data-caption="Pia Photo"', false);

        // …and exactly one tap target exists: the one without a photo keeps its initials.
        $this->assertSame(1, substr_count($response->getContent(), 'data-photo-zoom="'));
        $response->assertSee('II'); // Ian Initials
    }

    // -------------------------------------------- avatar beside every student name

    public function test_the_avatar_component_shows_a_tappable_photo_or_initials(): void
    {
        $with = Student::factory()->make(['first_name' => 'Pia', 'last_name' => 'Photo', 'photo' => 'students/pia.jpg']);
        $without = Student::factory()->make(['first_name' => 'Ian', 'last_name' => 'Initials', 'photo' => null]);

        $photo = \Illuminate\Support\Facades\Blade::render('<x-admin.student-avatar :student="$s" size="md" />', ['s' => $with]);
        $this->assertStringContainsString('data-photo-zoom=', $photo);
        $this->assertStringContainsString('students/pia.jpg', $photo);
        $this->assertStringContainsString('sa-md', $photo);

        $plain = \Illuminate\Support\Facades\Blade::render('<x-admin.student-avatar :student="$s" :zoom="false" />', ['s' => $with]);
        $this->assertStringNotContainsString('data-photo-zoom', $plain);
        $this->assertStringContainsString('students/pia.jpg', $plain);

        $initials = \Illuminate\Support\Facades\Blade::render('<x-admin.student-avatar :student="$s" />', ['s' => $without]);
        $this->assertStringNotContainsString('<img', $initials);
        $this->assertStringContainsString('II', $initials);

        // A missing student (deleted record) must not crash a list.
        $this->assertStringContainsString('?', \Illuminate\Support\Facades\Blade::render('<x-admin.student-avatar :student="null" />'));
    }

    public function test_student_photos_appear_on_the_fee_and_roster_lists(): void
    {
        $student = Student::factory()->create(['first_name' => 'Pia', 'last_name' => 'Photo', 'photo' => 'students/pia.jpg']);
        $batch = \App\Models\Batch::factory()->create();
        $batch->students()->attach($student->id, ['joined_on' => now()->toDateString(), 'status' => 'active']);
        \App\Models\FeeInvoice::create([
            'invoice_no' => 'INV-2026-09999', 'student_id' => $student->id, 'batch_id' => $batch->id,
            'billing_period' => now()->startOfMonth()->toDateString(), 'amount' => 1000, 'discount' => 0, 'late_fee' => 0,
            'total_amount' => 1000, 'paid_amount' => 0, 'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(5)->toDateString(), 'status' => 'pending',
        ]);
        $owner = $this->owner();

        foreach ([
            route('admin.fees.invoices'),
            route('admin.batches.show', $batch),
        ] as $url) {
            $this->actingAs($owner, 'admin')->get($url)->assertOk()
                ->assertSee('data-photo-zoom="', false)
                ->assertSee('students/pia.jpg', false);
        }
    }
}
