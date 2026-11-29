<?php

namespace Tests\Feature\Exams;

use App\Models\ExamShortCode;
use App\Models\ExamShortCodeAssignment;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExamShortCodeClassAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchoolAdmin(): User
    {
        $school = School::create([
            'name' => 'Short Code Class Assignment Test School',
            'slug' => Str::slug('Short Code Class Assignment Test School').'-'.Str::random(5),
            'email' => fake()->unique()->safeEmail(),
            'status' => 'active',
        ]);

        return User::create([
            'name' => 'School Admin',
            'email' => fake()->unique()->safeEmail(),
            'password' => bcrypt('password'),
            'role' => User::ROLE_SCHOOL_ADMIN,
            'school_id' => $school->id,
        ]);
    }

    public function test_checking_short_codes_for_a_class_creates_assignments_with_defaults_copied_from_the_template(): void
    {
        $admin = $this->makeSchoolAdmin();
        $class = SchoolClass::create(['school_id' => $admin->school_id, 'name' => 'Narsari-1']);
        $sc1 = ExamShortCode::create(['school_id' => $admin->school_id, 'name' => 'SC-1', 'serial' => 1, 'default_total' => 100, 'default_pass_mark' => 0, 'default_acceptance' => 1]);
        $sc2 = ExamShortCode::create(['school_id' => $admin->school_id, 'name' => 'SC-2', 'serial' => 2, 'default_total' => 50, 'default_pass_mark' => 17, 'default_acceptance' => 1]);

        $response = $this->actingAs($admin)->post(route('school.exam-short-codes.class-setup'), [
            'school_class_id' => $class->id,
            'short_code_ids' => [$sc1->id, $sc2->id],
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('exam_short_code_assignments', ['school_class_id' => $class->id, 'exam_short_code_id' => $sc1->id, 'title' => 'SC-1', 'total_marks' => 100]);
        $this->assertDatabaseHas('exam_short_code_assignments', ['school_class_id' => $class->id, 'exam_short_code_id' => $sc2->id, 'title' => 'SC-2', 'total_marks' => 50]);
    }

    public function test_unchecking_a_short_code_removes_its_assignment_from_the_class(): void
    {
        $admin = $this->makeSchoolAdmin();
        $class = SchoolClass::create(['school_id' => $admin->school_id, 'name' => 'Narsari-1']);
        $sc1 = ExamShortCode::create(['school_id' => $admin->school_id, 'name' => 'SC-1', 'serial' => 1]);
        $sc2 = ExamShortCode::create(['school_id' => $admin->school_id, 'name' => 'SC-2', 'serial' => 2]);

        $this->actingAs($admin)->post(route('school.exam-short-codes.class-setup'), [
            'school_class_id' => $class->id,
            'short_code_ids' => [$sc1->id, $sc2->id],
        ]);

        $this->actingAs($admin)->post(route('school.exam-short-codes.class-setup'), [
            'school_class_id' => $class->id,
            'short_code_ids' => [$sc1->id],
        ]);

        $this->assertDatabaseHas('exam_short_code_assignments', ['school_class_id' => $class->id, 'exam_short_code_id' => $sc1->id]);
        $this->assertDatabaseMissing('exam_short_code_assignments', ['school_class_id' => $class->id, 'exam_short_code_id' => $sc2->id]);
    }

    public function test_an_assignments_title_can_be_edited_independently_of_the_template(): void
    {
        $admin = $this->makeSchoolAdmin();
        $class = SchoolClass::create(['school_id' => $admin->school_id, 'name' => 'Narsari-1']);
        $sc1 = ExamShortCode::create(['school_id' => $admin->school_id, 'name' => 'SC-1', 'serial' => 1]);
        $assignment = ExamShortCodeAssignment::create([
            'school_id' => $admin->school_id,
            'school_class_id' => $class->id,
            'exam_short_code_id' => $sc1->id,
            'title' => 'SC-1',
            'total_marks' => 100,
            'pass_mark' => 0,
            'acceptance' => 1,
        ]);

        $response = $this->actingAs($admin)->put(route('school.exam-short-code-assignments.update', $assignment), [
            'title' => 'cq',
            'total_marks' => 100,
            'pass_mark' => 0,
            'acceptance' => 1,
        ]);

        $response->assertRedirect();
        $this->assertSame('cq', $assignment->fresh()->title);
        $this->assertSame('SC-1', $sc1->fresh()->name);
    }

    public function test_short_code_tab_shows_checked_boxes_and_the_class_wise_assignment_list(): void
    {
        $admin = $this->makeSchoolAdmin();
        $class = SchoolClass::create(['school_id' => $admin->school_id, 'name' => 'Narsari-1']);
        $sc1 = ExamShortCode::create(['school_id' => $admin->school_id, 'name' => 'SC-1', 'serial' => 1]);
        ExamShortCodeAssignment::create([
            'school_id' => $admin->school_id,
            'school_class_id' => $class->id,
            'exam_short_code_id' => $sc1->id,
            'title' => 'cq',
            'total_marks' => 100,
            'pass_mark' => 0,
            'acceptance' => 1,
        ]);

        $response = $this->actingAs($admin)->get(route('school.exams.settings', ['tab' => 'short-code', 'school_class_id' => $class->id]));

        $response->assertOk()
            ->assertSee('Narsari-1')
            ->assertSee('value="cq"', false);
    }
}
