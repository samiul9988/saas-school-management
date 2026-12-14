<?php

namespace App\Http\Controllers\School;

use App\Exceptions\Sms\SmsSendingException;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\SmsTemplate;
use App\Models\Student;
use App\Services\Sms\SmsSendingService;
use App\Services\Sms\SmsTemplateRenderer;
use App\Support\ResultCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ResultSmsController extends Controller
{
    private const DEFAULT_CONTENT = 'EXAM: {{exam_name}}, ID: {{student_id}}, NAME : {{student_name}}, CLASS: {{class}}, ROLL: {{roll}}, TOTAL: {{total_marks}}, GPA: {{gpa}}, GRADE: {{grade}}, SECTION POSITION: {{position}}, FROM: {{school_name}}';

    public function index(Request $request): View
    {
        $academicYears = AcademicYear::orderByDesc('starts_on')->get();
        $classes = SchoolClass::orderBy('sort_order')->get();
        $sections = Section::with('schoolClass')->orderBy('name')->get();
        $exams = Exam::when($request->filled('academic_year_id'), fn ($q) => $q->where('academic_year_id', $request->integer('academic_year_id')))
            ->orderByDesc('starts_on')
            ->get();
        $results = collect();

        if ($request->filled(['academic_year_id', 'exam_id', 'school_class_id'])) {
            $results = $this->classResults(
                $request->integer('exam_id'),
                $request->integer('school_class_id'),
                $request->integer('section_id') ?: null
            );
        }

        return view('school.sms-send.result', compact('academicYears', 'classes', 'sections', 'exams', 'results'));
    }

    public function store(Request $request, SmsSendingService $sendingService, SmsTemplateRenderer $renderer): RedirectResponse
    {
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', 'exists:students,id'],
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'exam_id' => ['required', 'integer', 'exists:exams,id'],
            'school_class_id' => ['required', 'integer', 'exists:school_classes,id'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
        ]);

        $exam = Exam::findOrFail($data['exam_id']);
        $content = SmsTemplate::defaultContentFor('result') ?: self::DEFAULT_CONTENT;
        $results = $this->classResults($data['exam_id'], $data['school_class_id'], $data['section_id'] ?? null)
            ->whereIn('student.id', $data['student_ids']);

        $sent = 0;
        $failed = 0;

        foreach ($results as $result) {
            $student = $result['student'];

            if (! $student->guardian_phone) {
                continue;
            }

            $message = $renderer->render($content, [
                'student_name' => $student->name,
                'student_id' => $student->admission_number ?? $student->id,
                'roll' => $student->roll,
                'class' => trim(($student->schoolClass?->name ?? '').'-'.($student->section?->name ?? ''), '-'),
                'exam_name' => $exam->name,
                'total_marks' => $result['total_obtained'].'/'.$result['total_full'],
                'grade' => $result['grade'],
                'gpa' => number_format((float) $result['gpa'], 2),
                'position' => $result['position'] ?? 0,
                'school_name' => $request->user()->school->name,
            ]);

            try {
                $sendingService->send($request->user()->school, [$student->guardian_phone], $message, (string) Str::uuid(), 'result_sms', $request->user()->id);
                $sent++;
            } catch (SmsSendingException $e) {
                $failed++;
                break;
            }
        }

        return redirect()->route('school.sms-send.result.index')->with('status', "Sent: {$sent}".($failed ? ", stopped early: {$failed}" : ''));
    }

    private function classResults(int $examId, int $classId, ?int $sectionId = null): Collection
    {
        $exam = Exam::findOrFail($examId);
        $students = Student::where('school_class_id', $classId)
            ->where('status', 'active')
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->orderByRoll()
            ->get();

        $results = ResultCalculator::forExam($exam, $classId, $students);
        $positioned = ResultCalculator::assignPositions($results)->keyBy(fn ($row) => $row['student']->id);

        return $students->map(function ($student) use ($positioned) {
            $result = $positioned->get($student->id);

            return [
                'student' => $student,
                'total_obtained' => $result['total_obtained'] ?? 0,
                'total_full' => $result['total_full'] ?? 0,
                'percentage' => $result['percentage'] ?? 0,
                'grade' => $result['grade']?->name ?? 'F',
                'gpa' => $result['gpa'] ?? 0,
                'position' => $result['position'] ?? null,
            ];
        });
    }
}
