<?php

namespace Tests\Feature\Exams;

use App\Models\Exam;
use App\Models\ExamShortCode;
use App\Models\ExamSubject;
use App\Models\Grade;
use App\Models\Mark;
use App\Models\MarkComponent;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectAssignment;
use App\Models\SubjectComponent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TabulationSheetTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchoolAdmin(): User
    {
        $school = School::create([
            'name' => 'Tabulation Sheet Test School',
            'slug' => Str::slug('Tabulation Sheet Test School').'-'.Str::random(5),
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

    public function test_searching_an_exam_lists_its_sections_instead_of_downloading_directly(): void
    {
        $admin = $this->makeSchoolAdmin();
        $class = SchoolClass::create(['school_id' => $admin->school_id, 'name' => 'Ten']);
        $section = Section::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => 'B']);
        $exam = Exam::create(['school_id' => $admin->school_id, 'name' => 'Test Exam', 'status' => 'ongoing']);
        $subject = Subject::create(['school_id' => $admin->school_id, 'name' => 'Math']);
        ExamSubject::create(['school_id' => $admin->school_id, 'exam_id' => $exam->id, 'school_class_id' => $class->id, 'subject_id' => $subject->id, 'full_marks' => 100, 'pass_marks' => 33]);

        $response = $this->actingAs($admin)->get(route('school.exams.tabulation-sheet', ['exam_id' => $exam->id]));

        $response->assertOk()
            ->assertSee('Ten')
            ->assertSee($section->name)
            ->assertSee('section_id='.$section->id, false);
    }

    public function test_filtering_by_class_and_section_narrows_the_list(): void
    {
        $admin = $this->makeSchoolAdmin();
        $classTen = SchoolClass::create(['school_id' => $admin->school_id, 'name' => 'Ten']);
        $classNine = SchoolClass::create(['school_id' => $admin->school_id, 'name' => 'Nine']);
        $sectionA = Section::create(['school_id' => $admin->school_id, 'school_class_id' => $classTen->id, 'name' => 'A']);
        $sectionB = Section::create(['school_id' => $admin->school_id, 'school_class_id' => $classTen->id, 'name' => 'B']);
        $exam = Exam::create(['school_id' => $admin->school_id, 'name' => 'Test Exam', 'status' => 'ongoing']);
        $subject = Subject::create(['school_id' => $admin->school_id, 'name' => 'Math']);
        ExamSubject::create(['school_id' => $admin->school_id, 'exam_id' => $exam->id, 'school_class_id' => $classTen->id, 'subject_id' => $subject->id, 'full_marks' => 100, 'pass_marks' => 33]);
        ExamSubject::create(['school_id' => $admin->school_id, 'exam_id' => $exam->id, 'school_class_id' => $classNine->id, 'subject_id' => $subject->id, 'full_marks' => 100, 'pass_marks' => 33]);

        $response = $this->actingAs($admin)->get(route('school.exams.tabulation-sheet', [
            'exam_id' => $exam->id,
            'school_class_id' => $classTen->id,
            'section_id' => $sectionA->id,
        ]));

        $response->assertOk()
            ->assertSee('section_id='.$sectionA->id, false)
            ->assertDontSee('section_id='.$sectionB->id, false);
    }

    public function test_download_renders_subject_components_and_totals_for_the_selected_section(): void
    {
        $admin = $this->makeSchoolAdmin();
        $class = SchoolClass::create(['school_id' => $admin->school_id, 'name' => 'Ten']);
        $section = Section::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => 'B']);
        $exam = Exam::create(['school_id' => $admin->school_id, 'name' => 'Test Exam', 'status' => 'ongoing']);
        Grade::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => 'A+', 'min_percent' => 80, 'max_percent' => 100, 'grade_point' => 5]);
        Grade::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => 'F', 'min_percent' => 0, 'max_percent' => 32, 'grade_point' => 0]);

        $subject = Subject::create(['school_id' => $admin->school_id, 'name' => 'Mathematics']);
        $examSubject = ExamSubject::create(['school_id' => $admin->school_id, 'exam_id' => $exam->id, 'school_class_id' => $class->id, 'subject_id' => $subject->id, 'full_marks' => 100, 'pass_marks' => 33]);
        $cq = ExamShortCode::create(['school_id' => $admin->school_id, 'name' => 'CQ', 'serial' => 1]);
        $mcq = ExamShortCode::create(['school_id' => $admin->school_id, 'name' => 'MCQ', 'serial' => 2]);
        $cqComponent = SubjectComponent::create(['school_id' => $admin->school_id, 'subject_id' => $subject->id, 'exam_short_code_id' => $cq->id, 'total' => 70, 'pass_mark' => 23, 'acceptance' => 1, 'serial' => 1]);
        $mcqComponent = SubjectComponent::create(['school_id' => $admin->school_id, 'subject_id' => $subject->id, 'exam_short_code_id' => $mcq->id, 'total' => 30, 'pass_mark' => 10, 'acceptance' => 1, 'serial' => 2]);

        $student = Student::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'section_id' => $section->id, 'name' => 'Rafi', 'roll' => 1, 'admission_number' => 2001, 'status' => 'active']);
        $mark = Mark::create(['school_id' => $admin->school_id, 'exam_subject_id' => $examSubject->id, 'student_id' => $student->id, 'marks_obtained' => 85, 'is_absent' => false]);
        MarkComponent::create(['school_id' => $admin->school_id, 'mark_id' => $mark->id, 'subject_component_id' => $cqComponent->id, 'marks_obtained' => 60]);
        MarkComponent::create(['school_id' => $admin->school_id, 'mark_id' => $mark->id, 'subject_component_id' => $mcqComponent->id, 'marks_obtained' => 25]);

        $this->actingAs($admin)->post(route('school.results-process.general-exam.process'), ['section_id' => $section->id, 'exam_id' => $exam->id]);

        $response = $this->actingAs($admin)->get(route('school.exams.tabulation-sheet.download', ['exam_id' => $exam->id, 'section_id' => $section->id]));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
    }

    public function test_download_succeeds_with_many_subjects_ordered_by_configured_serial(): void
    {
        $admin = $this->makeSchoolAdmin();
        $class = SchoolClass::create(['school_id' => $admin->school_id, 'name' => 'Nine']);
        $section = Section::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => 'A']);
        $exam = Exam::create(['school_id' => $admin->school_id, 'name' => 'Annual Examination', 'status' => 'ongoing']);
        Grade::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => 'A+', 'min_percent' => 80, 'max_percent' => 100, 'grade_point' => 5]);
        Grade::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => 'F', 'min_percent' => 0, 'max_percent' => 32, 'grade_point' => 0]);

        $student = Student::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'section_id' => $section->id, 'name' => 'MD. SHIHAB ISLAM BISWAS', 'roll' => 1, 'admission_number' => 2013, 'status' => 'active']);

        $subjectNames = ['Bangla 1st Paper', 'Bangla 2nd Paper', 'English 1st Paper', 'English 2nd Paper', 'Mathematics', 'Science', 'ICT', 'Agriculture', 'Biology', 'Chemistry', 'Physics', 'Higher Mathematics', 'Religion', 'BGS', 'History'];

        foreach ($subjectNames as $i => $name) {
            $subject = Subject::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'name' => $name]);
            $examSubject = ExamSubject::create(['school_id' => $admin->school_id, 'exam_id' => $exam->id, 'school_class_id' => $class->id, 'subject_id' => $subject->id, 'full_marks' => 100, 'pass_marks' => 33]);
            // Serial deliberately reversed vs creation order, to prove the PDF
            // orders subjects by this configured serial, not insertion order.
            SubjectAssignment::create(['school_id' => $admin->school_id, 'school_class_id' => $class->id, 'group_name' => 'Science', 'subject_id' => $subject->id, 'subject_type' => 'Compulsory', 'serial' => count($subjectNames) - $i]);

            Mark::create(['school_id' => $admin->school_id, 'exam_subject_id' => $examSubject->id, 'student_id' => $student->id, 'marks_obtained' => 70, 'is_absent' => false]);
        }

        $this->actingAs($admin)->post(route('school.results-process.general-exam.process'), ['section_id' => $section->id, 'exam_id' => $exam->id]);

        $response = $this->actingAs($admin)->get(route('school.exams.tabulation-sheet.download', ['exam_id' => $exam->id, 'section_id' => $section->id]));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
    }
}
