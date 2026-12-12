<?php

namespace Tests\Feature\Exams;

use App\Models\Exam;
use App\Models\ExamShortCode;
use App\Models\ExamSubject;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\SubjectComponent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MarkConfigurationPageTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchoolAdmin(): User
    {
        $school = School::create([
            'name' => 'Mark Config Test School',
            'slug' => Str::slug('Mark Config Test School').'-'.Str::random(5),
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

    public function test_subject_checkboxes_are_not_checked_by_default_even_when_already_configured(): void
    {
        $admin = $this->makeSchoolAdmin();
        $class = SchoolClass::create(['school_id' => $admin->school_id, 'name' => 'Nine']);
        $subject = Subject::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => 'Bangla']);
        $shortCode = ExamShortCode::create(['school_id' => $admin->school_id, 'name' => 'CQ']);
        SubjectComponent::create([
            'school_id' => $admin->school_id,
            'subject_id' => $subject->id,
            'exam_short_code_id' => $shortCode->id,
            'total' => 70,
            'pass_mark' => 23,
            'acceptance' => 1,
        ]);

        $response = $this->actingAs($admin)->get(route('school.exam-configuration.mark', [
            'school_class_id' => $class->id,
            'group_name' => 'General',
        ]));

        $response->assertOk();
        $this->assertDoesNotMatchRegularExpression(
            '/name="subject_id\[\]" value="'.$subject->id.'" checked/',
            $response->getContent()
        );
    }

    public function test_removing_a_short_code_row_on_save_deletes_it(): void
    {
        $admin = $this->makeSchoolAdmin();
        $class = SchoolClass::create(['school_id' => $admin->school_id, 'name' => 'Nine']);
        $subject = Subject::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => 'Bangla']);
        $exam = Exam::create(['school_id' => $admin->school_id, 'name' => 'Half Yearly']);
        $cq = ExamShortCode::create(['school_id' => $admin->school_id, 'name' => 'CQ']);
        $mcq = ExamShortCode::create(['school_id' => $admin->school_id, 'name' => 'MCQ']);

        SubjectComponent::create([
            'school_id' => $admin->school_id,
            'subject_id' => $subject->id,
            'exam_short_code_id' => $cq->id,
            'total' => 70,
            'pass_mark' => 23,
            'acceptance' => 1,
        ]);
        SubjectComponent::create([
            'school_id' => $admin->school_id,
            'subject_id' => $subject->id,
            'exam_short_code_id' => $mcq->id,
            'total' => 30,
            'pass_mark' => 10,
            'acceptance' => 1,
        ]);

        // Simulate removing the MCQ row in Step 3 before resubmitting: only CQ is sent.
        $response = $this->actingAs($admin)->post(route('school.exam-configuration.mark.store'), [
            'school_class_id' => $class->id,
            'group_name' => 'General',
            'subject_id' => [$subject->id],
            'exam_id' => [$exam->id],
            'exam_short_code_id' => [$cq->id],
            'total' => [70],
            'pass_mark' => [23],
            'acceptance' => [1],
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('subject_components', [
            'subject_id' => $subject->id,
            'exam_short_code_id' => $cq->id,
        ]);
        $this->assertDatabaseMissing('subject_components', [
            'subject_id' => $subject->id,
            'exam_short_code_id' => $mcq->id,
        ]);
    }

    public function test_existing_configuration_view_groups_short_codes_under_one_subject_row(): void
    {
        $admin = $this->makeSchoolAdmin();
        $class = SchoolClass::create(['school_id' => $admin->school_id, 'name' => 'Nine']);
        $subject = Subject::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => 'Bangla']);
        $exam = Exam::create(['school_id' => $admin->school_id, 'name' => 'Half Yearly']);
        $cq = ExamShortCode::create(['school_id' => $admin->school_id, 'name' => 'CQ']);
        $mcq = ExamShortCode::create(['school_id' => $admin->school_id, 'name' => 'MCQ']);

        foreach ([$cq, $mcq] as $shortCode) {
            SubjectComponent::create([
                'school_id' => $admin->school_id,
                'subject_id' => $subject->id,
                'exam_short_code_id' => $shortCode->id,
                'total' => 70,
                'pass_mark' => 23,
                'acceptance' => 1,
            ]);
        }

        ExamSubject::create([
            'school_id' => $admin->school_id,
            'exam_id' => $exam->id,
            'school_class_id' => $class->id,
            'subject_id' => $subject->id,
            'full_marks' => 100,
            'pass_marks' => 33,
        ]);

        $response = $this->actingAs($admin)->get(route('school.exam-configuration.mark', [
            'view_school_class_id' => $class->id,
            'view_group_name' => 'General',
            'view_exam_id' => $exam->id,
        ]));

        $response->assertOk();
        $html = $response->getContent();

        // The subject name cell should appear once (via rowspan), not once per short code row.
        $this->assertSame(1, substr_count($html, 'rowspan="2"'));
        $this->assertSame(1, substr_count($html, '>Bangla<'));
    }
}
