<?php

namespace App\Http\Controllers\School;

use App\Exceptions\Sms\SmsSendingException;
use App\Http\Controllers\Controller;
use App\Models\SmsTemplate;
use App\Services\Sms\SmsSendingService;
use App\Services\Sms\SmsTemplateRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;

class DynamicSmsController extends Controller
{
    private const SESSION_KEY = 'dynamic_sms_import';

    public function index(): View
    {
        $defaultContent = SmsTemplate::defaultContentFor('dynamic');
        $import = Session::get(self::SESSION_KEY);

        return view('school.sms-send.dynamic', [
            'defaultContent' => $defaultContent,
            'headers' => $import['headers'] ?? null,
            'fileName' => $import['file_name'] ?? null,
            'phoneColumn' => $import['phone_column'] ?? null,
            'content' => $import['content'] ?? $defaultContent,
            'preview' => $import['preview'] ?? null,
        ]);
    }

    /**
     * Parses the uploaded sheet's header row only, stashes the raw rows in
     * session, and sends the admin back to pick which column holds the phone
     * number (the sheet isn't required to literally name it "Phone").
     */
    public function upload(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', function ($attribute, $value, $fail) {
                if (! in_array(strtolower($value->getClientOriginalExtension()), ['csv', 'xls', 'xlsx'], true)) {
                    $fail('The file must be a csv, xls, or xlsx file.');
                }
            }],
        ]);

        $spreadsheet = IOFactory::load($request->file('file')->getRealPath());
        $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        $headers = array_map(fn ($value) => trim((string) $value), array_shift($rows) ?? []);

        if (empty(array_filter($headers))) {
            return redirect()->route('school.sms-send.dynamic.index')->with('status', 'The file has no header row.');
        }

        Session::put(self::SESSION_KEY, [
            'headers' => $headers,
            'rows' => $rows,
            'file_name' => $request->file('file')->getClientOriginalName(),
        ]);

        return redirect()->route('school.sms-send.dynamic.index');
    }

    /**
     * Renders the recipient list from the chosen phone column and the
     * merge-tag content, using every other column header as a tag (e.g. a
     * "Name" column becomes {{name}}). Rows without a phone value are skipped.
     */
    public function process(Request $request, SmsTemplateRenderer $renderer): RedirectResponse
    {
        $import = Session::get(self::SESSION_KEY);

        if (! $import) {
            return redirect()->route('school.sms-send.dynamic.index')->with('status', 'Please choose a file first.');
        }

        $data = $request->validate([
            'phone_column' => ['required', 'string', 'in:'.implode(',', $import['headers'])],
            'content' => ['required', 'string', 'max:1000'],
        ]);

        $phoneIndex = array_search($data['phone_column'], $import['headers'], true);

        $preview = [];
        foreach ($import['rows'] as $row) {
            $phone = trim((string) ($row[$phoneIndex] ?? ''));

            if ($phone === '') {
                continue;
            }

            $values = [];
            foreach ($import['headers'] as $index => $header) {
                if ($header !== '') {
                    $values[Str::slug($header, '_')] = trim((string) ($row[$index] ?? ''));
                }
            }

            $preview[] = [
                'phone' => $phone,
                'content' => $renderer->render($data['content'], $values),
            ];
        }

        Session::put(self::SESSION_KEY, array_merge($import, [
            'phone_column' => $data['phone_column'],
            'content' => $data['content'],
            'preview' => $preview,
        ]));

        return redirect()->route('school.sms-send.dynamic.index');
    }

    public function store(Request $request, SmsSendingService $sendingService): RedirectResponse
    {
        $import = Session::get(self::SESSION_KEY);

        if (! $import || empty($import['preview'])) {
            return redirect()->route('school.sms-send.dynamic.index')->with('status', 'Please process the file first.');
        }

        $data = $request->validate([
            'rows' => ['required', 'array', 'min:1'],
            'rows.*' => ['integer'],
        ]);

        $sent = 0;
        $failed = 0;

        foreach ($data['rows'] as $index) {
            $row = $import['preview'][$index] ?? null;

            if (! $row) {
                continue;
            }

            try {
                $sendingService->send($request->user()->school, [$row['phone']], $row['content'], (string) Str::uuid(), 'dynamic_sms', $request->user()->id);
                $sent++;
            } catch (SmsSendingException $e) {
                $failed++;
                break;
            }
        }

        return redirect()->route('school.sms-send.dynamic.index')->with('status', "Sent: {$sent}".($failed ? ", stopped early: {$failed}" : ''));
    }

    public function cancel(): RedirectResponse
    {
        Session::forget(self::SESSION_KEY);

        return redirect()->route('school.sms-send.dynamic.index');
    }
}
