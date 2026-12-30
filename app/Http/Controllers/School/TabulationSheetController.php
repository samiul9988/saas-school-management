<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Exam;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\SubjectAssignment;
use App\Models\SubjectComponent;
use App\Support\ResultCalculator;
use App\Support\ResultProcessGate;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class TabulationSheetController extends Controller
{
    public function index(Request $request): View
    {
        $exams = Exam::orderByDesc('starts_on')->get();
        $classes = SchoolClass::orderBy('sort_order')->get();
        $allSections = Section::with('schoolClass', 'shift')->orderBy('name')->get();
        $sections = collect();

        $selectedExamId = $request->integer('exam_id') ?: null;
        $selectedClassId = $request->integer('school_class_id') ?: null;
        $selectedSectionId = $request->integer('section_id') ?: null;

        if ($selectedExamId) {
            $classIds = Exam::findOrFail($selectedExamId)->examSubjects()->pluck('school_class_id')->unique();

            $sections = Section::with('schoolClass', 'shift')
                ->whereIn('school_class_id', $classIds)
                ->when($selectedClassId, fn ($q) => $q->where('school_class_id', $selectedClassId))
                ->when($selectedSectionId, fn ($q) => $q->where('id', $selectedSectionId))
                ->orderBy('serial')
                ->get();
        }

        return view('school.exams.tabulation-sheet', compact(
            'exams', 'classes', 'allSections', 'sections', 'selectedExamId', 'selectedClassId', 'selectedSectionId'
        ));
    }

    public function download(Request $request)
    {
        $data = $request->validate([
            'exam_id' => ['required', 'exists:exams,id'],
            'section_id' => ['required', 'exists:sections,id'],
        ]);

        $exam = Exam::findOrFail($data['exam_id']);
        $section = Section::with('schoolClass', 'shift')->findOrFail($data['section_id']);
        $school = Auth::user()->school;

        $examSubjects = $exam->examSubjects()
            ->where('school_class_id', $section->school_class_id)
            ->with(['subject', 'marks.components.subjectComponent.shortCode'])
            ->get();

        // Order subject columns by the serial configured on the Subject
        // Configuration page, instead of their raw exam_subjects order.
        $serialBySubjectId = SubjectAssignment::where('school_class_id', $section->school_class_id)
            ->orderBy('serial')
            ->get()
            ->unique('subject_id')
            ->pluck('serial', 'subject_id');

        $subjectColumns = $examSubjects
            ->map(function ($examSubject) {
                $components = SubjectComponent::where('subject_id', $examSubject->subject_id)
                    ->with('shortCode')
                    ->orderBy('serial')
                    ->get();

                return ['examSubject' => $examSubject, 'components' => $components];
            })
            ->sort(function ($a, $b) use ($serialBySubjectId) {
                return ($serialBySubjectId->get($a['examSubject']->subject_id) ?? PHP_INT_MAX) <=> ($serialBySubjectId->get($b['examSubject']->subject_id) ?? PHP_INT_MAX)
                    ?: strcmp($a['examSubject']->subject?->name ?? '', $b['examSubject']->subject?->name ?? '');
            })
            ->values();

        $students = Student::where('section_id', $section->id)->where('status', 'active')->orderByRoll()->get();

        if ($blockReason = ResultProcessGate::blockReason($exam, $students)) {
            return redirect()->route('school.exams.tabulation-sheet', ['exam_id' => $exam->id])->with('error', $blockReason);
        }

        $results = ResultCalculator::forExam($exam, $section->school_class_id, $students);
        $positioned = ResultCalculator::assignPositions($results)->keyBy(fn ($row) => $row['student']->id);

        $attendanceCounts = ($exam->starts_on && $exam->ends_on)
            ? Attendance::where('status', 'present')
                ->whereIn('student_id', $students->pluck('id'))
                ->whereBetween('date', [$exam->starts_on, $exam->ends_on])
                ->selectRaw('student_id, count(*) as total')
                ->groupBy('student_id')
                ->pluck('total', 'student_id')
            : collect();

        $rows = $students->map(function ($student) use ($subjectColumns, $positioned, $attendanceCounts) {
            $subjectData = $subjectColumns->map(function ($column) use ($student) {
                $mark = $column['examSubject']->marks->firstWhere('student_id', $student->id);
                $isAbsent = ! $mark || $mark->is_absent;

                $componentValues = $column['components']->map(function ($component) use ($mark) {
                    $markComponent = $mark?->components->firstWhere('subject_component_id', $component->id);

                    return $markComponent?->marks_obtained ?? 0;
                });

                return [
                    'total' => $isAbsent ? 0 : (float) $mark->marks_obtained,
                    'is_absent' => $isAbsent,
                    'components' => $componentValues,
                ];
            });

            $result = $positioned->get($student->id);

            return [
                'student' => $student,
                'subjectData' => $subjectData,
                'result' => $result,
                'attendance' => $attendanceCounts->get($student->id, 0),
            ];
        });

        $pdf = Pdf::loadView('school.exams.pdf.tabulation-sheet', compact('school', 'exam', 'section', 'subjectColumns', 'rows'))->setPaper('legal', 'landscape');

        return $pdf->download("tabulation-sheet-{$section->schoolClass?->name}-{$section->name}.pdf");
    }
}
