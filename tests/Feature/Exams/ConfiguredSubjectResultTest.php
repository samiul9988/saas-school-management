<?php

namespace Tests\Feature\Exams;

use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\FourthSubjectAssignment;
use App\Models\Grade;
use App\Models\Mark;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectAssignment;
use App\Models\User;
use App\Support\ResultCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConfiguredSubjectResultTest extends TestCase
{
    use RefreshDatabase;

    private int $schoolId;

    private SchoolClass $class;

    private Section $section;

    private Exam $exam;

    private int $serial = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $school = School::create(['name' => 'Configured Subjects School', 'slug' => 'cfg-'.Str::random(5), 'email' => fake()->unique()->safeEmail(), 'status' => 'active']);
        $this->schoolId = $school->id;
        $this->actingAs(User::create(['name' => 'Admin', 'email' => fake()->unique()->safeEmail(), 'password' => bcrypt('x'), 'role' => User::ROLE_SCHOOL_ADMIN, 'school_id' => $school->id]));

        $this->class = SchoolClass::create(['school_id' => $school->id, 'name' => 'Nine']);
        $this->section = Section::create(['school_id' => $school->id, 'school_class_id' => $this->class->id, 'name' => 'A']);
        $this->exam = Exam::create(['school_id' => $school->id, 'name' => 'Mid-Terminal Exam', 'status' => 'ongoing']);

        foreach (Grade::STANDARD_GRADES as $name => $band) {
            Grade::create(['school_id' => $school->id, 'school_class_id' => $this->class->id, 'name' => $name, 'min_percent' => $band['min'], 'max_percent' => $band['max'], 'grade_point' => $band['point']]);
        }
    }

    private function subject(string $name, ?string $group = 'Science', string $type = 'Compulsory', int $mergeId = 0, int $fullMarks = 100): ExamSubject
    {
        $subject = Subject::create(['school_id' => $this->schoolId, 'name' => $name]);
        SubjectAssignment::create(['school_id' => $this->schoolId, 'school_class_id' => $this->class->id, 'group_name' => $group, 'subject_id' => $subject->id, 'subject_type' => $type, 'serial' => ++$this->serial, 'merge_id' => $mergeId]);

        return ExamSubject::create(['school_id' => $this->schoolId, 'exam_id' => $this->exam->id, 'school_class_id' => $this->class->id, 'subject_id' => $subject->id, 'full_marks' => $fullMarks, 'pass_marks' => 33]);
    }

    private function student(string $group = 'Science'): Student
    {
        return Student::create(['school_id' => $this->schoolId, 'school_class_id' => $this->class->id, 'section_id' => $this->section->id, 'group_name' => $group, 'name' => 'Shihab', 'roll' => 1, 'status' => 'active']);
    }

    private function mark(ExamSubject $examSubject, Student $student, float $obtained): void
    {
        Mark::create(['school_id' => $this->schoolId, 'exam_subject_id' => $examSubject->id, 'student_id' => $student->id, 'marks_obtained' => $obtained]);
    }

    private function resultFor(Student $student): array
    {
        return ResultCalculator::forExam($this->exam, $this->class->id, collect([$student]))[$student->id];
    }

    public function test_a_student_is_graded_only_on_their_own_groups_subjects(): void
    {
        $physics = $this->subject('Physics', 'Science');
        $this->subject('Geography', 'Humanities');
        $student = $this->student('Science');
        $this->mark($physics, $student, 75);

        $result = $this->resultFor($student);

        $this->assertSame(['Physics'], collect($result['subjects'])->pluck('exam_subject.subject.name')->all());
        $this->assertTrue($result['is_passed']);
        $this->assertSame(0, $result['failed_subjects_count']);
        $this->assertEquals(100, $result['total_full']);
    }

    public function test_merged_papers_get_one_grade_from_their_combined_marks(): void
    {
        $first = $this->subject('Bangla 1st Paper', mergeId: 1);
        $second = $this->subject('Bangla 2nd Paper', mergeId: 1);
        $student = $this->student();
        $this->mark($first, $student, 66);
        $this->mark($second, $student, 62);

        $result = $this->resultFor($student);

        $this->assertCount(1, $result['units']);
        $this->assertSame('A-', $result['units'][0]['grade']->name); // 128 / 200 = 64%
        $this->assertEquals(3.5, $result['gpa']);
    }

    public function test_merged_papers_fail_together_when_either_paper_fails(): void
    {
        $first = $this->subject('English 1st Paper', mergeId: 2);
        $second = $this->subject('English 2nd Paper', mergeId: 2);
        $student = $this->student();
        $this->mark($first, $student, 95);
        $this->mark($second, $student, 20);

        $result = $this->resultFor($student);

        $this->assertSame('F', $result['units'][0]['grade']->name);
        $this->assertFalse($result['is_passed']);
        $this->assertSame(1, $result['failed_subjects_count']);
    }

    public function test_a_failed_fourth_subject_does_not_fail_the_result(): void
    {
        $math = $this->subject('Mathematics');
        $higherMath = $this->subject('Higher Mathematics', type: 'Choosable');
        $student = $this->student();
        FourthSubjectAssignment::create(['school_id' => $this->schoolId, 'school_class_id' => $this->class->id, 'section_id' => $this->section->id, 'group_name' => 'Science', 'student_id' => $student->id, 'subject_id' => $higherMath->subject_id, 'subject_type' => 'Optional']);
        $this->mark($math, $student, 85);
        $this->mark($higherMath, $student, 10);

        $result = $this->resultFor($student);

        $this->assertTrue($result['is_passed']);
        $this->assertEquals(5, $result['gpa']);
        $this->assertEquals(200, $result['total_full']); // the 4th subject still counts towards total marks
        $this->assertTrue(collect($result['subjects'])->firstWhere('exam_subject.id', $higherMath->id)['is_fourth']);
    }

    public function test_a_passed_fourth_subject_adds_its_grade_point_above_two(): void
    {
        $math = $this->subject('Mathematics');
        $physics = $this->subject('Physics');
        $higherMath = $this->subject('Higher Mathematics', type: 'Choosable');
        $student = $this->student();
        FourthSubjectAssignment::create(['school_id' => $this->schoolId, 'school_class_id' => $this->class->id, 'section_id' => $this->section->id, 'group_name' => 'Science', 'student_id' => $student->id, 'subject_id' => $higherMath->subject_id, 'subject_type' => 'Optional']);
        $this->mark($math, $student, 75);    // A, 4
        $this->mark($physics, $student, 55); // B, 3
        $this->mark($higherMath, $student, 85); // A+, 5 -> adds 3

        $result = $this->resultFor($student);

        $this->assertEquals(3.5, $result['gpa_without_fourth']); // (4 + 3) / 2
        $this->assertEquals(5, $result['gpa']);                   // (4 + 3 + 3) / 2, capped at 5
    }

    public function test_a_choosable_subject_the_student_did_not_choose_is_left_out(): void
    {
        $math = $this->subject('Mathematics');
        $this->subject('Agriculture', type: 'Choosable');
        $student = $this->student();
        $this->mark($math, $student, 85);

        $result = $this->resultFor($student);

        $this->assertSame(['Mathematics'], collect($result['subjects'])->pluck('exam_subject.subject.name')->all());
        $this->assertTrue($result['is_passed']);
    }
}
