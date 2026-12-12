<?php

namespace Tests\Feature\Exams;

use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class FourthSubjectAssignPageTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchoolAdmin(): User
    {
        $school = School::create([
            'name' => 'Fourth Subject Test School',
            'slug' => Str::slug('Fourth Subject Test School').'-'.Str::random(5),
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

    private function makeSection(User $admin): Section
    {
        $class = SchoolClass::create(['school_id' => $admin->school_id, 'name' => 'Nine']);

        return Section::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => 'A']);
    }

    public function test_only_choosable_subjects_are_offered_in_the_assign_modal(): void
    {
        $admin = $this->makeSchoolAdmin();
        $section = $this->makeSection($admin);

        $compulsory = Subject::create(['school_id' => $admin->school_id, 'school_class_id' => $section->school_class_id, 'name' => 'Bangla']);
        $choosable = Subject::create(['school_id' => $admin->school_id, 'school_class_id' => $section->school_class_id, 'name' => 'Agriculture']);

        SubjectAssignment::create([
            'school_id' => $admin->school_id,
            'school_class_id' => $section->school_class_id,
            'group_name' => 'Science',
            'subject_id' => $compulsory->id,
            'subject_type' => 'Compulsory',
        ]);
        SubjectAssignment::create([
            'school_id' => $admin->school_id,
            'school_class_id' => $section->school_class_id,
            'group_name' => 'Science',
            'subject_id' => $choosable->id,
            'subject_type' => 'Choosable',
        ]);

        Student::create([
            'school_id' => $admin->school_id,
            'school_class_id' => $section->school_class_id,
            'section_id' => $section->id,
            'name' => 'Student One',
            'roll' => '1',
            'group_name' => 'Science',
        ]);

        $response = $this->actingAs($admin)->get(route('school.exam-configuration.fourth-subject', [
            'tab' => 'assign',
            'section_id' => $section->id,
            'group_name' => 'Science',
        ]));

        $response->assertOk()
            ->assertSee('Agriculture')
            ->assertDontSee('Bangla');
    }

    public function test_assigning_marks_the_selected_subjects_as_compulsory_or_optional(): void
    {
        $admin = $this->makeSchoolAdmin();
        $section = $this->makeSection($admin);

        $subject = Subject::create(['school_id' => $admin->school_id, 'school_class_id' => $section->school_class_id, 'name' => 'Agriculture']);
        SubjectAssignment::create([
            'school_id' => $admin->school_id,
            'school_class_id' => $section->school_class_id,
            'group_name' => 'Science',
            'subject_id' => $subject->id,
            'subject_type' => 'Choosable',
        ]);

        $student = Student::create([
            'school_id' => $admin->school_id,
            'school_class_id' => $section->school_class_id,
            'section_id' => $section->id,
            'name' => 'Student One',
            'roll' => '1',
            'group_name' => 'Science',
        ]);

        $response = $this->actingAs($admin)->post(route('school.exam-configuration.fourth-subject.store'), [
            'section_id' => $section->id,
            'group_name' => 'Science',
            'student_ids' => [$student->id],
            'optional_subject_ids' => [$subject->id],
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('fourth_subject_assignments', [
            'student_id' => $student->id,
            'subject_id' => $subject->id,
            'subject_type' => 'Optional',
        ]);
    }
}
