<?php

namespace App\Support;

use App\Models\Exam;
use App\Models\Mark;
use App\Models\MarkComponent;
use App\Models\ResultBatch;
use App\Models\ResultBatchResult;
use Illuminate\Support\Collection;

/**
 * Keeps marks out of published result documents (mark sheets, tabulation
 * sheets) until they have gone through Result Process.
 *
 * A student's marks count as processed when Result Process has a result
 * for them in this exam that is at least as recent as their latest mark
 * change - editing a mark after processing makes it unprocessed again
 * until Result Process is run once more.
 */
class ResultProcessGate
{
    public const NOT_PROCESSED = 'Result has not been processed for this exam yet. Please run Result Process first.';

    public const CHANGED_SINCE_PROCESSING = 'Marks were changed after the last Result Process. Please run Result Process again first.';

    public static function blockReason(Exam $exam, Collection $students): ?string
    {
        if ($students->isEmpty()) {
            return null;
        }

        $studentIds = $students->pluck('id');

        $batch = ResultBatch::where('type', ResultBatch::TYPE_EXAM)->where('exam_id', $exam->id)->first();

        $processedAt = $batch
            ? ResultBatchResult::where('result_batch_id', $batch->id)->whereIn('student_id', $studentIds)->pluck('updated_at', 'student_id')
            : collect();

        if ($studentIds->contains(fn ($id) => ! $processedAt->has($id))) {
            return self::NOT_PROCESSED;
        }

        $examSubjectIds = $exam->examSubjects()->pluck('id');

        $lastMarkChange = Mark::whereIn('exam_subject_id', $examSubjectIds)
            ->whereIn('student_id', $studentIds)
            ->selectRaw('student_id, max(updated_at) as changed_at')
            ->groupBy('student_id')
            ->pluck('changed_at', 'student_id');

        $lastComponentChange = MarkComponent::query()
            ->join('marks', 'marks.id', '=', 'mark_components.mark_id')
            ->whereIn('marks.exam_subject_id', $examSubjectIds)
            ->whereIn('marks.student_id', $studentIds)
            ->selectRaw('marks.student_id as student_id, max(mark_components.updated_at) as changed_at')
            ->groupBy('marks.student_id')
            ->pluck('changed_at', 'student_id');

        foreach ($studentIds as $id) {
            $changedAt = max((string) $lastMarkChange->get($id), (string) $lastComponentChange->get($id));

            if ($changedAt !== '' && $changedAt > $processedAt->get($id)->format('Y-m-d H:i:s')) {
                return self::CHANGED_SINCE_PROCESSING;
            }
        }

        return null;
    }
}
