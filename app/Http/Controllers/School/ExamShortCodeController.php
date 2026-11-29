<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\ExamShortCode;
use App\Models\ExamShortCodeAssignment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ExamShortCodeController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:255'],
            'serial' => ['nullable', 'integer', 'min:0'],
            'default_total' => ['nullable', 'numeric', 'min:0'],
            'default_pass_mark' => ['nullable', 'numeric', 'min:0'],
            'default_acceptance' => ['nullable', 'numeric', 'min:0'],
        ]);

        ExamShortCode::create($data);

        return redirect()->route('school.exams.settings', ['tab' => 'short-code'])->with('status', 'Exam short code added.');
    }

    public function destroy(ExamShortCode $examShortCode): RedirectResponse
    {
        $examShortCode->delete();

        return redirect()->route('school.exams.settings', ['tab' => 'short-code'])->with('status', 'Exam short code removed.');
    }

    /**
     * Bulk-assigns a class's short codes from the checked templates: checked
     * ones are created (title/marks copied from the template as a starting
     * point) or left alone if already assigned, unchecked ones are removed.
     */
    public function classSetup(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'school_class_id' => ['required', 'exists:school_classes,id'],
            'short_code_ids' => ['array'],
            'short_code_ids.*' => ['exists:exam_short_codes,id'],
        ]);

        $selected = $data['short_code_ids'] ?? [];

        $templates = ExamShortCode::whereIn('id', $selected)->get()->keyBy('id');

        foreach ($selected as $shortCodeId) {
            $template = $templates->get($shortCodeId);

            if (! $template) {
                continue;
            }

            ExamShortCodeAssignment::firstOrCreate(
                ['school_class_id' => $data['school_class_id'], 'exam_short_code_id' => $shortCodeId],
                [
                    'title' => $template->name,
                    'total_marks' => $template->default_total ?? 100,
                    'pass_mark' => $template->default_pass_mark ?? 0,
                    'acceptance' => $template->default_acceptance ?? 1,
                ]
            );
        }

        ExamShortCodeAssignment::where('school_class_id', $data['school_class_id'])
            ->whereNotIn('exam_short_code_id', $selected)
            ->delete();

        return redirect()->route('school.exams.settings', ['tab' => 'short-code', 'school_class_id' => $data['school_class_id']])
            ->with('status', 'Exam short code setup saved.');
    }

    public function updateAssignment(Request $request, ExamShortCodeAssignment $examShortCodeAssignment): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'total_marks' => ['required', 'numeric', 'min:0'],
            'pass_mark' => ['required', 'numeric', 'min:0'],
            'acceptance' => ['required', 'numeric', 'min:0'],
        ]);

        $examShortCodeAssignment->update($data);

        return redirect()->route('school.exams.settings', ['tab' => 'short-code', 'school_class_id' => $examShortCodeAssignment->school_class_id])
            ->with('status', 'Exam short code updated.');
    }

    public function destroyAssignment(ExamShortCodeAssignment $examShortCodeAssignment): RedirectResponse
    {
        $schoolClassId = $examShortCodeAssignment->school_class_id;
        $examShortCodeAssignment->delete();

        return redirect()->route('school.exams.settings', ['tab' => 'short-code', 'school_class_id' => $schoolClassId])
            ->with('status', 'Exam short code removed from class.');
    }
}
