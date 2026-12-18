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
}
