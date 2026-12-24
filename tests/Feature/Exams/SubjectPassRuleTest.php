<?php

namespace Tests\Feature\Exams;

use App\Models\Exam;
use App\Models\ExamShortCode;
use App\Models\ExamSubject;
use App\Models\Grade;
use App\Models\Mark;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectComponent;
use App\Models\User;
use App\Support\ResultCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubjectPassRuleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private SchoolClass $class;

    private Section $section;

    private Exam $exam;

    private ExamSubject $examSubject;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $school = School::create([
            'name' => 'Pass Rule Test School',
            'slug' => Str::slug('Pass Rule Test School').'-'.Str::random(5),
            'email' => fake()->unique()->safeEmail(),
            'status' => 'active',
        ]);

        $this->admin = User::create([
            'name' => 'School Admin',
            'email' => fake()->unique()->safeEmail(),
            'password' => bcrypt('password'),
            'role' => User::ROLE_SCHOOL_ADMIN,
            'school_id' => $school->id,
        ]);

        $this->actingAs($this->admin);

        $this->class = SchoolClass::create(['school_id' => $school->id, 'name' => 'Nine']);
        $this->section = Section::create(['school_id' => $school->id, 'school_class_id' => $this->class->id, 'name' => 'A']);
        $this->exam = Exam::create(['school_id' => $school->id, 'name' => 'Annual', 'status' => 'ongoing']);
        $this->subject = Subject::create(['school_id' => $school->id, 'school_class_id' => $this->class->id, 'name' => 'Bangla 1st Paper']);
        $this->examSubject = ExamSubject::create([
            'school_id' => $school->id,
            'exam_id' => $this->exam->id,
            'school_class_id' => $this->class->id,
            'subject_id' => $this->subject->id,
            'full_marks' => 100,
            'pass_marks' => 33,
        ]);

        Grade::create(['school_id' => $school->id, 'school_class_id' => $this->class->id, 'name' => 'A', 'min_percent' => 70, 'max_percent' => 79, 'grade_point' => 4]);
        Grade::create(['school_id' => $school->id, 'school_class_id' => $this->class->id, 'name' => 'B', 'min_percent' => 50, 'max_percent' => 59, 'grade_point' => 3]);
        Grade::create(['school_id' => $school->id, 'school_class_id' => $this->class->id, 'name' => 'C', 'min_percent' => 33, 'max_percent' => 49, 'grade_point' => 2]);
        Grade::create(['school_id' => $school->id, 'school_class_id' => $this->class->id, 'name' => 'F', 'min_percent' => 0, 'max_percent' => 32, 'grade_point' => 0]);
    }

    /**
     * @return array{0: SubjectComponent, 1: SubjectComponent}
     */
    private function addCqAndMcq(float $cqPassMark, float $mcqPassMark): array
    {
        $cq = ExamShortCode::create(['school_id' => $this->admin->school_id, 'name' => 'CQ', 'serial' => 1]);
        $mcq = ExamShortCode::create(['school_id' => $this->admin->school_id, 'name' => 'MCQ', 'serial' => 2]);

        return [
            SubjectComponent::create(['school_id' => $this->admin->school_id, 'subject_id' => $this->subject->id, 'exam_short_code_id' => $cq->id, 'total' => 70, 'pass_mark' => $cqPassMark, 'acceptance' => 1, 'serial' => 1]),
            SubjectComponent::create(['school_id' => $this->admin->school_id, 'subject_id' => $this->subject->id, 'exam_short_code_id' => $mcq->id, 'total' => 30, 'pass_mark' => $mcqPassMark, 'acceptance' => 1, 'serial' => 2]),
        ];
    }

    private function studentWithMarks(int $roll, SubjectComponent $cqComponent, float $cq, SubjectComponent $mcqComponent, float $mcq): Student
    {
        $student = Student::create(['school_id' => $this->admin->school_id, 'section_id' => $this->section->id, 'school_class_id' => $this->class->id, 'name' => "Student {$roll}", 'roll' => (string) $roll, 'status' => 'active']);

        $this->put(route('school.mark-input.update', $this->examSubject), [
            'marks' => [$student->id => [$cqComponent->id => $cq, $mcqComponent->id => $mcq]],
        ])->assertRedirect();

        return $student;
    }

    private function subjectGradeFor(Student $student, SubjectComponent ...$components): ?string
    {
        $mark = Mark::with('components')->where('exam_subject_id', $this->examSubject->id)->where('student_id', $student->id)->first();

        return ResultCalculator::subjectGrade($this->examSubject, $mark, collect($components), $this->class->id)?->name;
    }

    public function test_failing_any_component_with_a_pass_mark_fails_the_subject(): void
    {
        [$cq, $mcq] = $this->addCqAndMcq(22, 10);

        $failsMcqOnly = $this->studentWithMarks(1, $cq, 60, $mcq, 9);
        $failsCqOnly = $this->studentWithMarks(2, $cq, 21, $mcq, 30);

        $this->assertSame('F', $this->subjectGradeFor($failsMcqOnly, $cq, $mcq));
        $this->assertSame('F', $this->subjectGradeFor($failsCqOnly, $cq, $mcq));
    }

    public function test_passing_every_component_with_a_pass_mark_passes_the_subject(): void
    {
        [$cq, $mcq] = $this->addCqAndMcq(22, 10);

        $student = $this->studentWithMarks(1, $cq, 49, $mcq, 26);

        $this->assertSame('A', $this->subjectGradeFor($student, $cq, $mcq));
    }

    public function test_without_component_pass_marks_the_combined_total_must_reach_33(): void
    {
        [$cq, $mcq] = $this->addCqAndMcq(0, 0);

        $passes = $this->studentWithMarks(1, $cq, 30, $mcq, 3);
        $fails = $this->studentWithMarks(2, $cq, 30, $mcq, 2);

        $this->assertSame('C', $this->subjectGradeFor($passes, $cq, $mcq));
        $this->assertSame('F', $this->subjectGradeFor($fails, $cq, $mcq));
    }

    public function test_mark_update_grade_column_shows_this_subjects_grade_not_the_overall_exam_result(): void
    {
        [$cq, $mcq] = $this->addCqAndMcq(22, 10);

        // A second subject in the same exam with no marks yet - the overall
        // exam result is a fail, but that must not leak into this subject's grade.
        $otherSubject = Subject::create(['school_id' => $this->admin->school_id, 'school_class_id' => $this->class->id, 'name' => 'English']);
        ExamSubject::create(['school_id' => $this->admin->school_id, 'exam_id' => $this->exam->id, 'school_class_id' => $this->class->id, 'subject_id' => $otherSubject->id, 'full_marks' => 100, 'pass_marks' => 33]);

        $student = $this->studentWithMarks(1, $cq, 49, $mcq, 25);

        $this->get(route('school.mark-update.index', [
            'section_id' => $this->section->id,
            'exam_id' => $this->exam->id,
            'subject_id' => $this->subject->id,
        ]))->assertOk()->assertSee('<td class="py-2 px-4">A</td>', false);

        $this->assertFalse(ResultCalculator::forExam($this->exam, $this->class->id, collect([$student]))[$student->id]['is_passed']);
    }

    public function test_overall_result_fails_a_subject_whose_component_is_below_its_pass_mark(): void
    {
        [$cq, $mcq] = $this->addCqAndMcq(22, 10);

        // 69 total is well above the subject's 33 pass marks, but MCQ (5) misses its pass mark of 10.
        $student = $this->studentWithMarks(1, $cq, 64, $mcq, 5);

        $result = ResultCalculator::forExam($this->exam, $this->class->id, collect([$student]))[$student->id];

        $this->assertFalse($result['is_passed']);
        $this->assertSame(1, $result['failed_subjects_count']);
    }
}
