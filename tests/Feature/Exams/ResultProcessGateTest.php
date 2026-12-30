<?php

namespace Tests\Feature\Exams;

use App\Models\Exam;
use App\Models\ExamShortCode;
use App\Models\ExamSubject;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectComponent;
use App\Models\User;
use App\Support\ResultProcessGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ResultProcessGateTest extends TestCase
{
    use RefreshDatabase;

    private Section $section;

    private Exam $exam;

    private ExamSubject $examSubject;

    private SubjectComponent $component;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $school = School::create([
            'name' => 'Result Gate School',
            'slug' => Str::slug('Result Gate School').'-'.Str::random(5),
            'email' => fake()->unique()->safeEmail(),
            'status' => 'active',
        ]);

        $this->actingAs(User::create([
            'name' => 'School Admin',
            'email' => fake()->unique()->safeEmail(),
            'password' => bcrypt('password'),
            'role' => User::ROLE_SCHOOL_ADMIN,
            'school_id' => $school->id,
        ]));

        $class = SchoolClass::create(['school_id' => $school->id, 'name' => 'Nine']);
        $this->section = Section::create(['school_id' => $school->id, 'school_class_id' => $class->id, 'name' => 'A']);
        $this->exam = Exam::create(['school_id' => $school->id, 'name' => 'Annual', 'status' => 'ongoing']);
        $subject = Subject::create(['school_id' => $school->id, 'name' => 'Bangla']);
        $this->examSubject = ExamSubject::create(['school_id' => $school->id, 'exam_id' => $this->exam->id, 'school_class_id' => $class->id, 'subject_id' => $subject->id, 'full_marks' => 100, 'pass_marks' => 33]);
        $shortCode = ExamShortCode::create(['school_id' => $school->id, 'name' => 'CQ', 'serial' => 1]);
        $this->component = SubjectComponent::create(['school_id' => $school->id, 'subject_id' => $subject->id, 'exam_short_code_id' => $shortCode->id, 'total' => 100, 'pass_mark' => 0, 'acceptance' => 1, 'serial' => 1]);
        $this->student = Student::create(['school_id' => $school->id, 'school_class_id' => $class->id, 'section_id' => $this->section->id, 'name' => 'Rafi', 'roll' => 1, 'status' => 'active']);
    }

    private function enterMark(float $value): void
    {
        $this->put(route('school.mark-input.update', $this->examSubject), [
            'marks' => [$this->student->id => [$this->component->id => $value]],
        ])->assertRedirect();
    }

    private function processResult(): void
    {
        $this->post(route('school.results-process.general-exam.process'), [
            'section_id' => $this->section->id,
            'exam_id' => $this->exam->id,
        ])->assertRedirect();
    }

    private function downloadMarkSheet()
    {
        return $this->get(route('school.mark-sheets.general-exam.download', ['section_id' => $this->section->id, 'exam_id' => $this->exam->id]));
    }

    private function downloadTabulationSheet()
    {
        return $this->get(route('school.exams.tabulation-sheet.download', ['exam_id' => $this->exam->id, 'section_id' => $this->section->id]));
    }

    public function test_entered_marks_do_not_reach_the_mark_sheet_or_tabulation_sheet_before_result_process(): void
    {
        $this->enterMark(80);

        $this->downloadMarkSheet()
            ->assertRedirect(route('school.mark-sheets.general-exam'))
            ->assertSessionHas('error', ResultProcessGate::NOT_PROCESSED);

        $this->downloadTabulationSheet()
            ->assertRedirect(route('school.exams.tabulation-sheet', ['exam_id' => $this->exam->id]))
            ->assertSessionHas('error', ResultProcessGate::NOT_PROCESSED);
    }

    public function test_sheets_download_once_the_result_is_processed(): void
    {
        $this->enterMark(80);
        $this->processResult();

        $this->downloadMarkSheet()->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->downloadTabulationSheet()->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_changing_a_mark_after_processing_blocks_the_sheets_until_processed_again(): void
    {
        $this->enterMark(80);
        $this->processResult();

        $this->travel(5)->minutes();
        $this->enterMark(60);

        $this->downloadMarkSheet()->assertSessionHas('error', ResultProcessGate::CHANGED_SINCE_PROCESSING);
        $this->downloadTabulationSheet()->assertSessionHas('error', ResultProcessGate::CHANGED_SINCE_PROCESSING);

        $this->travel(5)->minutes();
        $this->processResult();

        $this->downloadMarkSheet()->assertOk();
        $this->downloadTabulationSheet()->assertOk();
    }

    public function test_reprocessing_unchanged_results_still_unblocks_the_sheets(): void
    {
        $this->enterMark(80);
        $this->processResult();

        // Edit a mark and change it straight back - the computed result is
        // identical, so re-processing writes no new values, yet it must
        // still count as processed after the edit.
        $this->travel(5)->minutes();
        $this->enterMark(70);
        $this->enterMark(80);

        $this->travel(5)->minutes();
        $this->processResult();

        $this->downloadMarkSheet()->assertOk();
    }
}
