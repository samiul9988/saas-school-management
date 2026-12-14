<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\SchoolSmsCreditOrder;
use App\Models\SmsSendRequest;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SmsReportController extends Controller
{
    public function dateWise(Request $request): View
    {
        $from = $request->date('from') ?? now()->subDays(30);
        $to = $request->date('to') ?? now();

        $sendRequests = SmsSendRequest::with('creator')->whereBetween('created_at', [$from, $to])->latest()->paginate(20);

        $rows = $sendRequests->getCollection()->map(function (SmsSendRequest $sendRequest) {
            $mobile = $sendRequest->recipients[0] ?? null;

            return [
                'date' => $sendRequest->created_at,
                'name' => $mobile ? $this->resolveRecipientName($mobile) : null,
                'mobile' => $mobile,
                'message' => $sendRequest->message,
                'message_count' => $sendRequest->segments,
                'sent_by' => $sendRequest->creator?->name,
            ];
        });

        return view('school.sms-reports.date-wise', compact('sendRequests', 'rows', 'from', 'to'));
    }

    public function purchases(Request $request): View
    {
        $from = $request->date('from') ?? now()->subMonths(6);
        $to = $request->date('to') ?? now();

        $orders = SchoolSmsCreditOrder::whereBetween('created_at', [$from, $to])->latest()->paginate(20);

        return view('school.sms-reports.purchases', compact('orders', 'from', 'to'));
    }

    private function resolveRecipientName(string $mobile): ?string
    {
        $student = Student::where('guardian_phone', $mobile)->first();
        if ($student) {
            return $student->name;
        }

        return Teacher::where('phone', $mobile)->value('name');
    }
}
