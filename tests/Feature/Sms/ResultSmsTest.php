<?php

namespace Tests\Feature\Sms;

use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\Grade;
use App\Models\Mark;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolSmsWallet;
use App\Models\Section;
use App\Models\SmsGatewaySetting;
use App\Models\SmsSendRequest;
use App\Models\SmsTemplate;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ResultSmsTest extends TestCase
{
    use RefreshDatabase;

    private function setupClassWithResults(int $walletBalance = 10): array
    {
        $school = School::create([
            'name' => 'Result SMS Test School',
            'slug' => Str::slug('Result SMS Test School').'-'.Str::random(5),
            'email' => fake()->unique()->safeEmail(),
            'status' => 'active',
        ]);

        $admin = User::create([
            'name' => 'School Admin',
            'email' => fake()->unique()->safeEmail(),
            'password' => bcrypt('password'),
            'role' => User::ROLE_SCHOOL_ADMIN,
            'school_id' => $school->id,
        ]);

        $academicYear = AcademicYear::create(['school_id' => $school->id, 'name' => '2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31']);
        $class = SchoolClass::create(['school_id' => $school->id, 'name' => 'Six']);
        $exam = Exam::create(['school_id' => $school->id, 'academic_year_id' => $academicYear->id, 'name' => 'Final Exam', 'status' => 'ongoing']);
        Grade::create(['school_id' => $school->id, 'school_class_id' => $class->id, 'name' => 'A+', 'min_percent' => 80, 'max_percent' => 100, 'grade_point' => 5]);
        Grade::create(['school_id' => $school->id, 'school_class_id' => $class->id, 'name' => 'F', 'min_percent' => 0, 'max_percent' => 32, 'grade_point' => 0]);

        $subject = Subject::create(['school_id' => $school->id, 'name' => 'Math']);
        $examSubject = ExamSubject::create(['school_id' => $school->id, 'exam_id' => $exam->id, 'school_class_id' => $class->id, 'subject_id' => $subject->id, 'full_marks' => 100, 'pass_marks' => 33]);

        $topStudent = Student::create(['school_id' => $school->id, 'school_class_id' => $class->id, 'name' => 'Top Student', 'roll' => 1, 'guardian_phone' => '01700000001', 'status' => 'active']);
        $lowStudent = Student::create(['school_id' => $school->id, 'school_class_id' => $class->id, 'name' => 'Low Student', 'roll' => 2, 'guardian_phone' => '01700000002', 'status' => 'active']);

        Mark::create(['school_id' => $school->id, 'exam_subject_id' => $examSubject->id, 'student_id' => $topStudent->id, 'marks_obtained' => 90, 'is_absent' => false]);
        Mark::create(['school_id' => $school->id, 'exam_subject_id' => $examSubject->id, 'student_id' => $lowStudent->id, 'marks_obtained' => 10, 'is_absent' => false]);

        SchoolSmsWallet::withoutGlobalScope('school')->create(['school_id' => $school->id, 'balance' => $walletBalance]);
        SmsGatewaySetting::current()->update(['api_key' => 'test-key', 'sender_id' => 'TEST', 'central_balance' => 1000]);

        return [$admin, $class, $exam, $topStudent, $lowStudent, $academicYear];
    }

    public function test_page_has_no_sms_content_box_and_shows_position_column(): void
    {
        [$admin, $class, $exam, , , $academicYear] = $this->setupClassWithResults();

        $response = $this->actingAs($admin)->get(route('school.sms-send.result.index', [
            'academic_year_id' => $academicYear->id,
            'school_class_id' => $class->id,
            'exam_id' => $exam->id,
        ]));

        $response->assertOk()
            ->assertDontSee('SMS Content')
            ->assertDontSee('name="content"', false)
            ->assertSee('Position');
    }

    public function test_sending_includes_actual_total_marks_grade_gpa_and_position(): void
    {
        [$admin, $class, $exam, $topStudent, $lowStudent, $academicYear] = $this->setupClassWithResults();

        Http::fake(['*' => Http::response(['response_code' => 202])]);

        $this->actingAs($admin)->post(route('school.sms-send.result.store'), [
            'student_ids' => [$topStudent->id, $lowStudent->id],
            'academic_year_id' => $academicYear->id,
            'exam_id' => $exam->id,
            'school_class_id' => $class->id,
        ]);

        $messages = SmsSendRequest::withoutGlobalScope('school')->where('context', 'result_sms')->pluck('message');

        $this->assertTrue($messages->contains(fn ($m) => str_contains($m, 'NAME : Top Student') && str_contains($m, 'TOTAL: 90/100') && str_contains($m, 'GRADE: A+') && str_contains($m, 'SECTION POSITION: 1')));
        $this->assertTrue($messages->contains(fn ($m) => str_contains($m, 'NAME : Low Student') && str_contains($m, 'TOTAL: 10/100') && str_contains($m, 'GRADE: F')));
    }

    public function test_sending_uses_the_configured_default_result_template_when_present(): void
    {
        [$admin, $class, $exam, $topStudent, , $academicYear] = $this->setupClassWithResults();
        SmsTemplate::create(['school_id' => $admin->school_id, 'category' => 'result', 'title' => 'Custom', 'content' => 'Result: {{student_name}} got GPA {{gpa}}', 'is_default' => true]);

        Http::fake(['*' => Http::response(['response_code' => 202])]);

        $this->actingAs($admin)->post(route('school.sms-send.result.store'), [
            'student_ids' => [$topStudent->id],
            'academic_year_id' => $academicYear->id,
            'exam_id' => $exam->id,
            'school_class_id' => $class->id,
        ]);

        $message = SmsSendRequest::withoutGlobalScope('school')->where('context', 'result_sms')->first();
        $this->assertSame('Result: Top Student got GPA 5.00', $message->message);
    }

    public function test_default_message_matches_the_reference_format_exactly(): void
    {
        [$admin, $class, $exam, $topStudent, , $academicYear] = $this->setupClassWithResults();
        $section = Section::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => 'A']);
        $topStudent->update(['section_id' => $section->id, 'admission_number' => '1001']);

        Http::fake(['*' => Http::response(['response_code' => 202])]);

        $this->actingAs($admin)->post(route('school.sms-send.result.store'), [
            'student_ids' => [$topStudent->id],
            'academic_year_id' => $academicYear->id,
            'exam_id' => $exam->id,
            'school_class_id' => $class->id,
            'section_id' => $section->id,
        ]);

        $message = SmsSendRequest::withoutGlobalScope('school')->where('context', 'result_sms')->first();
        $this->assertSame(
            'EXAM: Final Exam, ID: 1001, NAME : Top Student, CLASS: Six-A, ROLL: 1, TOTAL: 90/100, GPA: 5.00, GRADE: A+, SECTION POSITION: 1, FROM: Result SMS Test School',
            $message->message
        );
    }

    public function test_filtering_by_section_only_shows_that_sections_students(): void
    {
        [$admin, $class, $exam, $topStudent, $lowStudent, $academicYear] = $this->setupClassWithResults();
        $sectionA = Section::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => 'A']);
        $sectionB = Section::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => 'B']);
        $topStudent->update(['section_id' => $sectionA->id]);
        $lowStudent->update(['section_id' => $sectionB->id]);

        $response = $this->actingAs($admin)->get(route('school.sms-send.result.index', [
            'academic_year_id' => $academicYear->id,
            'school_class_id' => $class->id,
            'section_id' => $sectionA->id,
            'exam_id' => $exam->id,
        ]));

        $response->assertOk()->assertSee('Top Student')->assertDontSee('Low Student');
    }

    public function test_section_dropdown_is_tagged_with_its_class_for_client_side_filtering(): void
    {
        [$admin, $class, , , , $academicYear] = $this->setupClassWithResults();
        $section = Section::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => 'A']);

        $response = $this->actingAs($admin)->get(route('school.sms-send.result.index', ['academic_year_id' => $academicYear->id]));

        $response->assertOk()->assertSee('data-class-id="'.$class->id.'"', false);
    }
}
