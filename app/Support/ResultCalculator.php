<?php

namespace App\Support;

use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\Grade;
use App\Models\Mark;
use App\Models\Student;
use Illuminate\Support\Collection;

class ResultCalculator
{
    /**
     * Pass threshold, as a percentage of a subject's full marks, used when
     * none of the subject's components has its own pass mark configured.
     */
    public const DEFAULT_PASS_PERCENT = 33;

    /**
     * Compute subject-level and aggregate exam results for a set of students in one class.
     * Returns a keyed collection (student_id => result array).
     */
    public static function forExam(Exam $exam, int $schoolClassId, Collection $students): Collection
    {
        $examSubjects = $exam->examSubjects()
            ->where('school_class_id', $schoolClassId)
            ->with(['marks.components', 'subject.components'])
            ->get();

        return $students->mapWithKeys(function (Student $student) use ($examSubjects, $schoolClassId) {
            $totalFull = 0;
            $totalObtained = 0;
            $gradePoints = [];
            $hasFailed = $examSubjects->isEmpty();
            $failedSubjectsCount = 0;

            foreach ($examSubjects as $examSubject) {
                $mark = $examSubject->marks->firstWhere('student_id', $student->id);
                $isAbsent = ! $mark || $mark->is_absent;
                $obtained = $isAbsent ? 0 : (float) $mark->marks_obtained;

                $totalFull += (float) $examSubject->full_marks;
                $totalObtained += $obtained;

                $subjectPassed = self::subjectPassed($examSubject, $mark, $examSubject->subject?->components ?? collect());

                if (! $subjectPassed) {
                    $hasFailed = true;
                    $failedSubjectsCount++;
                }

                $subjectPercent = $examSubject->full_marks > 0 ? ($obtained / $examSubject->full_marks) * 100 : 0;
                $gradePoints[] = $subjectPassed ? (float) (Grade::forPercent($subjectPercent, $schoolClassId)?->grade_point ?? 0) : 0;
            }

            $percentage = $totalFull > 0 ? round(($totalObtained / $totalFull) * 100, 2) : 0;
            $gpa = $hasFailed ? 0 : round(array_sum($gradePoints) / max(count($gradePoints), 1), 2);
            $grade = $hasFailed
                ? self::failingGrade($schoolClassId)
                : Grade::forPercent($percentage, $schoolClassId);

            return [$student->id => [
                'student' => $student,
                'total_obtained' => $totalObtained,
                'total_full' => $totalFull,
                'percentage' => $percentage,
                'gpa' => $gpa,
                'grade' => $grade,
                'is_passed' => ! $hasFailed,
                'failed_subjects_count' => $failedSubjectsCount,
            ]];
        });
    }

    /**
     * Whether a student passed one subject.
     *
     * When any of the subject's components (CQ, MCQ, ...) has a pass mark
     * configured, the student must reach the pass mark in every such
     * component - failing any one of them fails the subject. When none
     * has a pass mark, the subject is passed on the combined total
     * reaching 33% of the subject's full marks.
     */
    public static function subjectPassed(ExamSubject $examSubject, ?Mark $mark, Collection $components): bool
    {
        if (! $mark || $mark->is_absent) {
            return false;
        }

        $gatedComponents = $components->filter(fn ($component) => (float) $component->pass_mark > 0);

        if ($gatedComponents->isNotEmpty()) {
            return $gatedComponents->every(function ($component) use ($mark) {
                $obtained = $mark->components->firstWhere('subject_component_id', $component->id)?->marks_obtained;

                return (float) $obtained >= (float) $component->pass_mark;
            });
        }

        return (float) $mark->marks_obtained >= (float) $examSubject->full_marks * self::DEFAULT_PASS_PERCENT / 100;
    }

    /**
     * Grade for one subject: the class's failing grade when the subject is
     * failed, otherwise the grade matching the subject's percentage.
     */
    public static function subjectGrade(ExamSubject $examSubject, ?Mark $mark, Collection $components, int $schoolClassId): ?Grade
    {
        if (! self::subjectPassed($examSubject, $mark, $components)) {
            return self::failingGrade($schoolClassId);
        }

        $percent = $examSubject->full_marks > 0 ? ((float) $mark->marks_obtained / (float) $examSubject->full_marks) * 100 : 0;

        return Grade::forPercent($percent, $schoolClassId);
    }

    private static function failingGrade(int $schoolClassId): ?Grade
    {
        return Grade::where('grade_point', 0)->where('school_class_id', $schoolClassId)->first()
            ?? Grade::where('grade_point', 0)->whereNull('school_class_id')->first();
    }

    /**
     * Assign competition-style positions (ties share a position) based on GPA desc, then percentage desc.
     */
    public static function assignPositions(Collection $rows): Collection
    {
        $sorted = $rows->sortBy([
            fn ($a, $b) => $b['gpa'] <=> $a['gpa'],
            fn ($a, $b) => $b['percentage'] <=> $a['percentage'],
        ])->values();

        $position = 0;
        $seen = 0;
        $lastKey = null;

        return $sorted->map(function ($row) use (&$position, &$seen, &$lastKey) {
            $seen++;
            $key = $row['gpa'].'|'.$row['percentage'];

            if ($key !== $lastKey) {
                $position = $seen;
                $lastKey = $key;
            }

            $row['position'] = $row['is_passed'] ? $position : null;

            return $row;
        });
    }
}
