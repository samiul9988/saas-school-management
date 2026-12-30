<?php

namespace App\Support;

use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\FourthSubjectAssignment;
use App\Models\Grade;
use App\Models\Mark;
use App\Models\Student;
use App\Models\SubjectAssignment;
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
     *
     * Each student is graded only on the subjects configured for their group
     * in Subject Configuration (plus the class's group-less subjects), in the
     * configured serial order. A "Choosable" subject counts only when it is
     * the student's assigned 4th subject. Papers sharing a merge id (e.g.
     * Bangla 1st + 2nd) are graded as one subject on their combined marks,
     * and fail together if either paper fails. An optional 4th subject never
     * fails the result: it adds its grade point above 2 to the GPA instead.
     *
     * A class with no Subject Configuration falls back to grading every exam
     * subject of the class as a separate, compulsory subject.
     */
    public static function forExam(Exam $exam, int $schoolClassId, Collection $students): Collection
    {
        $examSubjects = $exam->examSubjects()
            ->where('school_class_id', $schoolClassId)
            ->with(['subject', 'marks.components', 'subject.components'])
            ->get();

        $assignments = SubjectAssignment::where('school_class_id', $schoolClassId)->orderBy('serial')->get();
        $fourthSubjects = FourthSubjectAssignment::where('school_class_id', $schoolClassId)
            ->whereIn('student_id', $students->pluck('id'))
            ->get()
            ->groupBy('student_id');
        $gradeScale = Grade::scaleFor($schoolClassId)->sortByDesc('grade_point')->values();

        return $students->mapWithKeys(function (Student $student) use ($examSubjects, $assignments, $fourthSubjects, $gradeScale, $schoolClassId) {
            $subjects = self::subjectsFor($student, $examSubjects, $assignments, $fourthSubjects->get($student->id, collect()));

            $totalFull = 0;
            $totalObtained = 0;
            $mainGradePoints = [];
            $fourthSubjectBonus = 0;
            $failedSubjectsCount = 0;
            $hasFailed = $subjects->isEmpty();

            foreach ($subjects as $subject) {
                $totalFull += (float) $subject['exam_subject']->full_marks;
                $totalObtained += $subject['obtained'];
            }

            $units = $subjects->groupBy('unit_key')->map(function (Collection $papers) use ($schoolClassId) {
                $passed = $papers->every(fn ($paper) => $paper['passed']);
                $full = $papers->sum(fn ($paper) => (float) $paper['exam_subject']->full_marks);
                $obtained = $papers->sum('obtained');
                $percent = $full > 0 ? ($obtained / $full) * 100 : 0;
                $grade = $passed ? Grade::forPercent($percent, $schoolClassId) : self::failingGrade($schoolClassId);

                return [
                    'papers' => $papers->pluck('exam_subject.id')->all(),
                    'is_fourth' => $papers->first()['is_fourth'],
                    'is_counted' => $papers->first()['is_counted'],
                    'passed' => $passed,
                    'grade' => $grade,
                    'grade_point' => $passed ? (float) ($grade?->grade_point ?? 0) : 0.0,
                ];
            })->values();

            foreach ($units as $unit) {
                if (! $unit['is_counted']) {
                    continue;
                }

                if ($unit['is_fourth']) {
                    $fourthSubjectBonus = max(0, $unit['grade_point'] - 2);

                    continue;
                }

                $mainGradePoints[] = $unit['grade_point'];

                if (! $unit['passed']) {
                    $hasFailed = true;
                    $failedSubjectsCount++;
                }
            }

            $mainCount = max(count($mainGradePoints), 1);
            $gpaWithoutFourth = $hasFailed ? 0 : round(array_sum($mainGradePoints) / $mainCount, 2);
            $gpa = $hasFailed ? 0 : round(min(5, (array_sum($mainGradePoints) + $fourthSubjectBonus) / $mainCount), 2);
            $percentage = $totalFull > 0 ? round(($totalObtained / $totalFull) * 100, 2) : 0;
            $grade = $hasFailed
                ? self::failingGrade($schoolClassId)
                : ($gradeScale->first(fn ($candidate) => (float) $candidate->grade_point <= $gpa) ?? Grade::forPercent($percentage, $schoolClassId));

            return [$student->id => [
                'student' => $student,
                'total_obtained' => $totalObtained,
                'total_full' => $totalFull,
                'percentage' => $percentage,
                'gpa' => $gpa,
                'gpa_without_fourth' => $gpaWithoutFourth,
                'grade' => $grade,
                'is_passed' => ! $hasFailed,
                'failed_subjects_count' => $failedSubjectsCount,
                'subjects' => $subjects->values()->all(),
                'units' => $units->all(),
            ]];
        });
    }

    /**
     * The exam subjects one student is graded on, in display order, each with
     * its mark, pass state and the "unit" it is graded in (merged papers share
     * a unit key).
     *
     * @return Collection<int, array{exam_subject: ExamSubject, mark: ?Mark, is_absent: bool, obtained: float, passed: bool, is_fourth: bool, is_counted: bool, unit_key: string}>
     */
    private static function subjectsFor(Student $student, Collection $examSubjects, Collection $assignments, Collection $fourthSubjects): Collection
    {
        $examSubjectsBySubject = $examSubjects->keyBy('subject_id');
        $optionalSubjectIds = $fourthSubjects->where('subject_type', 'Optional')->pluck('subject_id')->all();
        $chosenSubjectIds = $fourthSubjects->pluck('subject_id')->all();

        $studentAssignments = $assignments
            ->filter(fn ($assignment) => blank($assignment->group_name) || $assignment->group_name === $student->group_name)
            ->filter(fn ($assignment) => $assignment->subject_type !== 'Choosable' || in_array($assignment->subject_id, $chosenSubjectIds))
            ->filter(fn ($assignment) => $examSubjectsBySubject->has($assignment->subject_id))
            ->unique('subject_id');

        $plan = $studentAssignments->isNotEmpty()
            ? $studentAssignments->map(fn ($assignment) => [
                'exam_subject' => $examSubjectsBySubject->get($assignment->subject_id),
                'merge_id' => (int) $assignment->merge_id,
                'is_fourth' => in_array($assignment->subject_id, $optionalSubjectIds),
                'is_counted' => $assignment->subject_type !== 'Uncountable',
            ])
            : $examSubjects->map(fn ($examSubject) => [
                'exam_subject' => $examSubject,
                'merge_id' => 0,
                'is_fourth' => false,
                'is_counted' => true,
            ]);

        return $plan->values()->map(function (array $entry) use ($student) {
            $examSubject = $entry['exam_subject'];
            $mark = $examSubject->marks->firstWhere('student_id', $student->id);
            $isAbsent = ! $mark || $mark->is_absent;

            return [
                'exam_subject' => $examSubject,
                'mark' => $mark,
                'is_absent' => $isAbsent,
                'obtained' => $isAbsent ? 0.0 : (float) $mark->marks_obtained,
                'passed' => self::subjectPassed($examSubject, $mark, $examSubject->subject?->components ?? collect()),
                'is_fourth' => $entry['is_fourth'],
                'is_counted' => $entry['is_counted'],
                'unit_key' => $entry['merge_id'] > 0 && ! $entry['is_fourth'] ? 'merge-'.$entry['merge_id'] : 'subject-'.$examSubject->id,
            ];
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
