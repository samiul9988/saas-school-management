<?php

namespace Tests\Feature\Exams;

use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\Mark;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class GeneralExamMarkSheetPhotoTest extends TestCase
{
    use RefreshDatabase;

    private string $photoDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->photoDirectory = public_path('storage/test-student-photos-'.Str::random(6));
        File::ensureDirectoryExists($this->photoDirectory);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->photoDirectory);

        parent::tearDown();
    }

    /**
     * @return array{0: User, 1: Section, 2: Exam, 3: Student}
     */
    private function makeStudentWithMarks(?string $photo): array
    {
        $school = School::create([
            'name' => 'Mark Sheet Photo School',
            'slug' => Str::slug('Mark Sheet Photo School').'-'.Str::random(5),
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

        $class = SchoolClass::create(['school_id' => $school->id, 'name' => 'Nine']);
        $section = Section::create(['school_id' => $school->id, 'school_class_id' => $class->id, 'name' => 'A']);
        $subject = Subject::create(['school_id' => $school->id, 'name' => 'Bangla']);
        $exam = Exam::create(['school_id' => $school->id, 'name' => 'Annual', 'status' => 'ongoing']);
        $examSubject = ExamSubject::create(['school_id' => $school->id, 'exam_id' => $exam->id, 'school_class_id' => $class->id, 'subject_id' => $subject->id, 'full_marks' => 100, 'pass_marks' => 33]);
        $student = Student::create(['school_id' => $school->id, 'school_class_id' => $class->id, 'section_id' => $section->id, 'name' => 'Rafi', 'roll' => 1, 'status' => 'active', 'photo' => $photo]);
        Mark::create(['school_id' => $school->id, 'exam_subject_id' => $examSubject->id, 'student_id' => $student->id, 'marks_obtained' => 70]);

        return [$admin, $section, $exam, $student];
    }

    private function embeddedImageCount(User $admin, Section $section, Exam $exam): int
    {
        $this->actingAs($admin)->post(route('school.results-process.general-exam.process'), ['section_id' => $section->id, 'exam_id' => $exam->id]);

        $pdf = $this->actingAs($admin)
            ->get(route('school.mark-sheets.general-exam.download', ['section_id' => $section->id, 'exam_id' => $exam->id]))
            ->assertOk()
            ->getContent();

        return substr_count($pdf, '/Subtype /Image');
    }

    public function test_mark_sheet_embeds_the_students_photo(): void
    {
        [$admin, $section, $exam] = $this->makeStudentWithMarks(null);
        $imagesWithoutPhoto = $this->embeddedImageCount($admin, $section, $exam);

        $relativePath = basename($this->photoDirectory).'/rafi.png';
        $image = imagecreatetruecolor(20, 24);
        imagepng($image, public_path('storage/'.$relativePath));
        imagedestroy($image);

        [$admin, $section, $exam] = $this->makeStudentWithMarks($relativePath);

        $this->assertSame($imagesWithoutPhoto + 1, $this->embeddedImageCount($admin, $section, $exam));
    }

    public function test_mark_sheet_still_downloads_when_the_photo_file_is_missing(): void
    {
        [$admin, $section, $exam] = $this->makeStudentWithMarks(null);
        $imagesWithoutPhoto = $this->embeddedImageCount($admin, $section, $exam);

        [$admin, $section, $exam] = $this->makeStudentWithMarks('student-photos/deleted-long-ago.jpg');

        $this->assertSame($imagesWithoutPhoto, $this->embeddedImageCount($admin, $section, $exam));
    }
}
