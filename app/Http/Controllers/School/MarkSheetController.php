<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Exam;
use App\Models\Grade;
use App\Models\MarksheetTemplateConfig;
use App\Models\ResultBatch;
use App\Models\Section;
use App\Models\Student;
use App\Support\ResultCalculator;
use App\Support\ResultProcessGate;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class MarkSheetController extends Controller
{
    public function generalExam(): View
    {
        $sections = Section::with('schoolClass')->get();
        $exams = Exam::orderByDesc('starts_on')->get();

        return view('school.mark-sheets.general-exam', compact('sections', 'exams'));
    }

    public function downloadGeneralExam(Request $request)
    {
        $data = $request->validate([
            'section_id' => ['required', 'exists:sections,id'],
            'exam_id' => ['required', 'exists:exams,id'],
            'from_roll' => ['nullable', 'integer', 'min:0'],
            'to_roll' => ['nullable', 'integer', 'min:0'],
        ]);

        $section = Section::with('schoolClass')->findOrFail($data['section_id']);
        $exam = Exam::findOrFail($data['exam_id']);
        $school = Auth::user()->school;

        $students = Student::where('section_id', $section->id)
            ->where('status', 'active')
            ->when($request->filled('from_roll') && (int) $request->from_roll > 0, fn ($q) => $q->where('roll', '>=', $request->from_roll))
            ->when($request->filled('to_roll') && (int) $request->to_roll > 0, fn ($q) => $q->where('roll', '<=', $request->to_roll))
            ->orderByRoll()
            ->get();

        if ($blockReason = ResultProcessGate::blockReason($exam, $students)) {
            return redirect()->route('school.mark-sheets.general-exam')->with('error', $blockReason);
        }

        $section->loadMissing('shift');
        $results = ResultCalculator::forExam($exam, $section->school_class_id, $students);

        $templateConfig = MarksheetTemplateConfig::where('school_class_id', $section->school_class_id)->first();
        $templateNumber = $templateConfig->template_number ?? 1;
        $header = $templateConfig?->marksheet_header ?: 'ACADEMIC TRANSCRIPT';
        $grades = Grade::scaleFor($section->school_class_id);

        $examSubjects = $exam->examSubjects()->where('school_class_id', $section->school_class_id)->with('subject', 'marks.components.subjectComponent.shortCode')->get()->keyBy('id');

        $highestBySubject = $examSubjects->mapWithKeys(function ($examSubject) {
            $highest = $examSubject->marks->where('is_absent', false)->max('marks_obtained');

            return [$examSubject->id => $highest ?? 0];
        });

        $componentColumns = $this->componentColumns($examSubjects);

        $resultBatch = ResultBatch::where('type', ResultBatch::TYPE_EXAM)->where('exam_id', $exam->id)->first();
        $classResults = $resultBatch
            ? $resultBatch->results()->where('school_class_id', $section->school_class_id)->with('section')->get()
            : collect();
        $processedResults = $classResults->keyBy('student_id');
        $classPositions = $this->rank($classResults);
        $shiftPositions = $this->rank($classResults->filter(fn ($row) => $row->section?->shift_id === $section->shift_id));
        $attendance = $this->attendanceFor($exam, $students);

        $pages = $students->map(function ($student) use ($results, $exam, $section, $examSubjects, $highestBySubject, $templateNumber, $header, $grades, $processedResults, $classPositions, $shiftPositions, $componentColumns, $attendance) {
            $result = $results[$student->id] ?? null;
            $subjectRows = $this->subjectRows($result, $examSubjects, $highestBySubject, $componentColumns);
            $processed = $processedResults->get($student->id);

            $qr = base64_encode(QrCode::format('png')->size(100)->margin(0)->generate("Student:{$student->id}|Roll:{$student->roll}|{$student->name}"));

            return [
                'variant' => $templateNumber,
                'header' => $header,
                'school' => Auth::user()->school,
                'student' => [
                    'name' => $student->name,
                    'father_name' => $student->father_name,
                    'mother_name' => $student->mother_name,
                    'id' => $student->admission_number ?? $student->id,
                    'roll' => $student->roll,
                    'class' => $section->schoolClass?->name,
                    'section' => $section->name,
                    'class_label' => collect([$section->schoolClass?->name, $section->shift?->name, $section->name])->filter()->implode('-'),
                    'group_name' => $student->group_name,
                    'contact' => $student->guardian_phone,
                    'dob' => $student->date_of_birth?->format('d-M-Y'),
                    'photo' => $student->photo && is_file(public_path('storage/'.$student->photo))
                        ? public_path('storage/'.$student->photo)
                        : null,
                ],
                'examName' => $exam->name,
                'yearSession' => $exam->academicYear?->name ?? now()->year,
                'componentColumns' => $componentColumns,
                'subjectRows' => $subjectRows,
                'totals' => [
                    'full' => self::number($result['total_full'] ?? 0),
                    'obtained' => self::number($result['total_obtained'] ?? 0),
                    'gpa' => $result['gpa'] ?? 0,
                    'gpaWithoutFourth' => $result['gpa_without_fourth'] ?? 0,
                    'letterGrade' => $result['grade']?->name ?? 'F',
                    'resultStatus' => ($result['is_passed'] ?? false) ? 'Passed' : 'Failed',
                ],
                'meta' => [
                    'failedSubjects' => $result['failed_subjects_count'] ?? 0,
                    'classPosition' => $classPositions->get($student->id),
                    'shiftPosition' => $shiftPositions->get($student->id),
                    'sectionPosition' => $processed?->position,
                    'workingDays' => $attendance['workingDays'],
                    'totalPresent' => $attendance['present']->get($student->id, $attendance['workingDays'] === null ? null : 0),
                    'totalAbsent' => $attendance['absent']->get($student->id, $attendance['workingDays'] === null ? null : 0),
                    'totalStudents' => $processedResults->where('section_id', $section->id)->count() ?: null,
                    'remarks' => $processed?->remarks,
                ],
                'grades' => $grades,
                'qrDataUri' => 'data:image/png;base64,'.$qr,
                'publishDate' => now()->format('d-M-y'),
                'forPdf' => true,
            ];
        });

        $pdf = Pdf::loadView('school.mark-sheets.pdf.general-exam-batch', compact('pages'))->setPaper('a4', 'portrait');

        return $pdf->download("marksheet-{$exam->name}-{$section->name}.pdf");
    }

    public function grandFinal(Request $request): View
    {
        $sections = Section::with('schoolClass')->get();

        $section = $request->filled('section_id')
            ? Section::with('schoolClass')->findOrFail($request->section_id)
            : null;

        $grandFinals = ResultBatch::where('type', ResultBatch::TYPE_GRAND_FINAL)
            ->with('components.exam')
            ->orderByDesc('id')
            ->get();

        return view('school.mark-sheets.grand-final', compact('sections', 'section', 'grandFinals'));
    }

    public function downloadGrandFinal(Request $request, ResultBatch $resultBatch)
    {
        abort_unless($resultBatch->type === ResultBatch::TYPE_GRAND_FINAL, 404);

        $data = $request->validate([
            'section_id' => ['required', 'exists:sections,id'],
            'from_roll' => ['nullable', 'integer', 'min:0'],
            'to_roll' => ['nullable', 'integer', 'min:0'],
        ]);

        $section = Section::with('schoolClass')->findOrFail($data['section_id']);
        $school = Auth::user()->school;

        $students = Student::where('section_id', $section->id)
            ->where('status', 'active')
            ->when($request->filled('from_roll') && (int) $request->from_roll > 0, fn ($q) => $q->where('roll', '>=', $request->from_roll))
            ->when($request->filled('to_roll') && (int) $request->to_roll > 0, fn ($q) => $q->where('roll', '<=', $request->to_roll))
            ->orderByRoll()
            ->get();

        $components = $resultBatch->components()->with('exam')->get();

        $combinedResults = $resultBatch->results()->where('section_id', $section->id)->with('grade')->get()->keyBy('student_id');

        $sheets = $students->map(function ($student) use ($components, $combinedResults) {
            $componentRows = $components->map(function ($component) use ($student) {
                $examResults = ResultCalculator::forExam($component->exam, $student->school_class_id, collect([$student]));
                $result = $examResults[$student->id] ?? null;

                return [
                    'exam' => $component->exam,
                    'weight' => $component->weight,
                    'total_obtained' => $result['total_obtained'] ?? 0,
                    'total_full' => $result['total_full'] ?? 0,
                    'percentage' => $result['percentage'] ?? 0,
                    'gpa' => $result['gpa'] ?? 0,
                    'is_passed' => $result['is_passed'] ?? false,
                ];
            });

            return [
                'student' => $student,
                'componentRows' => $componentRows,
                'combined' => $combinedResults->get($student->id),
            ];
        });

        $pdf = Pdf::loadView('school.mark-sheets.pdf.grand-final', compact('school', 'section', 'resultBatch', 'sheets'));

        return $pdf->download("grand-final-marksheet-{$resultBatch->name}-{$section->name}.pdf");
    }

    /**
     * One row per paper the student is graded on, with merged papers placed
     * next to each other; the first paper of a unit carries the unit's shared
     * letter grade and grade point, spanning the unit's rows.
     *
     * @param  array<int, string>  $componentColumns
     * @return array<int, array<string, mixed>>
     */
    private function subjectRows(?array $result, Collection $examSubjects, Collection $highestBySubject, array $componentColumns): array
    {
        if (! $result) {
            return [];
        }

        $subjectsByExamSubject = collect($result['subjects'])->keyBy(fn ($subject) => $subject['exam_subject']->id);
        $rows = [];

        foreach ($result['units'] as $unit) {
            foreach ($unit['papers'] as $index => $examSubjectId) {
                $subject = $subjectsByExamSubject->get($examSubjectId);
                $examSubject = $examSubjects->get($examSubjectId) ?? $subject['exam_subject'];

                $componentValues = [];
                foreach ($examSubject->marks->firstWhere('student_id', $result['student']->id)?->components ?? [] as $component) {
                    $label = $component->subjectComponent?->shortCode?->name;
                    if ($label !== null) {
                        $componentValues[$label] = $subject['is_absent'] ? '-' : self::number($component->marks_obtained);
                    }
                }

                $total = $subject['is_absent'] ? 'Absent' : self::number($subject['obtained']);
                $hasComponents = $componentValues !== [];

                $rows[] = [
                    'name' => $examSubject->subject?->name.($unit['is_fourth'] ? '(4th)' : ''),
                    'full' => self::number($examSubject->full_marks),
                    'highest' => self::number($highestBySubject[$examSubjectId] ?? 0),
                    'components' => collect($componentValues)->map(fn ($value, $label) => ['label' => $label, 'value' => $value])->values()->all(),
                    'columnValues' => collect($componentColumns)->map(fn ($column) => $column === 'TOTAL'
                        ? ($hasComponents ? '-' : $total)
                        : ($componentValues[$column] ?? '-'))->all(),
                    'total' => $total,
                    'letterGrade' => $unit['grade']?->name ?? 'F',
                    'gradePoint' => number_format($unit['grade_point'], 1),
                    'gradeRowspan' => $index === 0 ? count($unit['papers']) : 0,
                    'isFourth' => $unit['is_fourth'],
                ];
            }
        }

        return $rows;
    }

    /**
     * The "Obtaining Marks" sub-columns: the class's short codes (CQ, MCQ,
     * Pra., ...) in serial order, a TOTAL column for subjects entered without
     * a breakdown, then blank columns to keep the printed width consistent.
     *
     * @return array<int, string>
     */
    private function componentColumns(Collection $examSubjects): array
    {
        $columns = $examSubjects
            ->flatMap(fn ($examSubject) => $examSubject->marks->flatMap->components)
            ->map(fn ($component) => $component->subjectComponent?->shortCode)
            ->filter()
            ->unique('id')
            ->sortBy('serial')
            ->pluck('name')
            ->values()
            ->all();

        $columns[] = 'TOTAL';

        while (count($columns) < 7) {
            $columns[] = '';
        }

        return $columns;
    }

    /**
     * Competition-style positions (ties share a position) by GPA, then
     * percentage, among processed results; failed students get none.
     *
     * @return Collection<int, int>
     */
    private function rank(Collection $processedResults): Collection
    {
        $positions = collect();
        $position = 0;
        $seen = 0;
        $lastKey = null;

        $ranked = $processedResults->where('is_passed', true)->sortBy([
            fn ($a, $b) => (float) $b->gpa <=> (float) $a->gpa,
            fn ($a, $b) => (float) $b->percentage <=> (float) $a->percentage,
        ]);

        foreach ($ranked as $row) {
            $seen++;
            $key = (float) $row->gpa.'|'.(float) $row->percentage;

            if ($key !== $lastKey) {
                $position = $seen;
                $lastKey = $key;
            }

            $positions->put($row->student_id, $position);
        }

        return $positions;
    }

    /**
     * Attendance during the exam's date range: the number of days attendance
     * was taken for these students, and each student's present/absent count.
     *
     * @return array{workingDays: ?int, present: Collection<int, int>, absent: Collection<int, int>}
     */
    private function attendanceFor(Exam $exam, Collection $students): array
    {
        if (! $exam->starts_on || ! $exam->ends_on) {
            return ['workingDays' => null, 'present' => collect(), 'absent' => collect()];
        }

        $records = Attendance::whereIn('student_id', $students->pluck('id'))
            ->whereBetween('date', [$exam->starts_on, $exam->ends_on])
            ->get(['student_id', 'date', 'status']);

        return [
            'workingDays' => $records->pluck('date')->map(fn ($date) => (string) $date)->unique()->count(),
            'present' => $records->where('status', 'present')->countBy('student_id'),
            'absent' => $records->where('status', '!=', 'present')->countBy('student_id'),
        ];
    }

    private static function number(mixed $value): string
    {
        $value = (float) $value;

        return floor($value) == $value ? (string) (int) $value : rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
