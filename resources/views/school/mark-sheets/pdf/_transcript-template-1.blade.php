@php
    $componentColumns = $componentColumns ?? ['CQ', 'MCQ', 'Pra.', 'TOTAL', '', '', ''];
    $gpaText = fn ($gpa) => (float) $gpa == 0 ? '0' : number_format((float) $gpa, 2);
    $isFailed = ($totals['resultStatus'] ?? 'Failed') !== 'Passed';
@endphp
<style>
    .t1 { border: 3px double #9c6b30; padding: 10px 12px 8px; font-family: sans-serif; color: #111; position: relative; }
    .t1 table { border-collapse: collapse; }
    .t1 .school-name { text-align: center; font-size: 21px; font-weight: bold; letter-spacing: .3px; }
    .t1 .school-addr { text-align: center; font-size: 11px; margin-top: 1px; }
    .t1 .head { width: 100%; margin-top: 2px; }
    .t1 .head td { vertical-align: top; }
    .t1 .photo { width: 78px; height: 92px; }
    .t1 .photo img { width: 78px; height: 92px; object-fit: cover; }
    .t1 .logo { width: 52px; height: 52px; margin: 0 auto; }
    .t1 .logo img { width: 52px; height: 52px; object-fit: contain; }
    .t1 .title { text-align: center; font-size: 12px; font-weight: bold; margin-top: 4px; }
    .t1 .title-line { width: 170px; border-bottom: 2px solid #16a34a; margin: 2px auto 0; }
    .t1 .legend { width: 140px; font-size: 8px; margin-left: auto; }
    .t1 .legend th, .t1 .legend td { border: 1px solid #555; padding: 0 4px; text-align: center; line-height: 1.25; }
    .t1 .legend th { background: #fdf0d2; }

    .t1 .info { width: 100%; margin-top: 6px; font-size: 11px; }
    .t1 .info td { padding: 1px 2px; }
    .t1 .info .k { width: 110px; }
    .t1 .info .s { width: 12px; font-weight: bold; }
    .t1 .info .v { font-weight: bold; }
    .t1 .info .k2 { width: 95px; }

    .t1 .marks { width: 100%; margin-top: 6px; font-size: 10px; }
    .t1 .marks th, .t1 .marks td { border: 1px solid #333; padding: 1.5px 3px; text-align: center; }
    .t1 .marks thead th { background: #e3f4f7; font-weight: bold; }
    .t1 .marks .sub { text-align: left; }
    .t1 .marks .num { font-weight: bold; }
    .t1 .marks .comp { width: 22px; font-size: 9px; }
    .t1 .marks .grade { font-weight: bold; }
    .t1 .marks tr.total td { background: #eef6df; color: #15803d; font-weight: bold; }
    .t1 .marks tr.total td.fail { color: #dc2626; }

    .t1 .bottom { width: 100%; margin-top: 6px; }
    .t1 .bottom > tbody > tr > td { vertical-align: top; }
    .t1 .status { width: 100%; font-size: 9.5px; }
    .t1 .status td { border: 1px solid #333; padding: 1px 4px; }
    .t1 .status .val { width: 46px; text-align: center; }
    .t1 .fail-text { color: #dc2626; font-weight: bold; }
    .t1 .pass-text { color: #15803d; font-weight: bold; }
    .t1 .box { width: 100%; font-size: 8.5px; border: 1px solid #333; }
    .t1 .box th { border-bottom: 1px solid #333; font-weight: bold; padding: 1px; text-align: center; }
    .t1 .box td { padding: 0 3px; }
    .t1 .box .tick { width: 12px; border-right: 1px solid #333; border-bottom: 1px solid #333; }
    .t1 .comments { border: 1px solid #333; height: 50px; font-size: 8.5px; padding: 2px 4px; margin-top: 3px; }
    .t1 .qr img { width: 92px; height: 92px; }

    .t1 .signs { width: 100%; margin-top: 26px; font-size: 9.5px; }
    .t1 .signs td { width: 33%; text-align: center; vertical-align: bottom; padding: 0 12px; }
    .t1 .signs .line { display: block; border-top: 1px solid #333; padding-top: 2px; }
    .t1 .foot { width: 100%; margin-top: 6px; font-size: 8px; }
    .t1 .foot td { color: #555; }
</style>

<div class="t1">
    <div class="school-name">{{ strtoupper($school->name) }}</div>
    <div class="school-addr">{{ $school->address }}</div>

    <table class="head">
        <tr>
            <td style="width: 140px;">
                @if ($student['photo'] ?? false)
                    <div class="photo"><img src="{{ $student['photo'] }}"></div>
                @endif
            </td>
            <td>
                @if ($school->logo ?? false)
                    <div class="logo"><img src="{{ ($forPdf ?? false) ? public_path('storage/'.$school->logo) : asset('storage/'.$school->logo) }}"></div>
                @endif
                <div class="title">{{ $header ?? 'ACADEMIC TRANSCRIPT' }}</div>
                <div class="title-line"></div>
            </td>
            <td style="width: 140px;">
                <table class="legend">
                    <tr><th>Range</th><th>Grade</th><th>GP</th></tr>
                    @foreach ($grades as $grade)
                        <tr>
                            <td>{{ str_pad((string) (int) $grade->min_percent, 2, '0', STR_PAD_LEFT) }}-{{ (int) $grade->max_percent }}</td>
                            <td>{{ $grade->name }}</td>
                            <td>{{ number_format((float) $grade->grade_point, 1) }}</td>
                        </tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>

    <table class="info">
        <tr><td class="k">Name of Student</td><td class="s">:</td><td class="v" colspan="4">{{ $student['name'] }}</td></tr>
        <tr><td class="k">Father's Name</td><td class="s">:</td><td class="v" colspan="4">{{ $student['father_name'] ?: '-' }}</td></tr>
        <tr><td class="k">Mother's Name</td><td class="s">:</td><td class="v" colspan="4">{{ $student['mother_name'] ?: '-' }}</td></tr>
        <tr>
            <td class="k">Student ID</td><td class="s">:</td><td class="v">{{ $student['id'] }}</td>
            <td class="k2">Exam</td><td class="s">:</td><td class="v">{{ $examName }}</td>
        </tr>
        <tr>
            <td class="k">Roll No.</td><td class="s">:</td><td class="v">{{ $student['roll'] }}</td>
            <td class="k2">Year/Session</td><td class="s">:</td><td class="v">{{ $yearSession }}</td>
        </tr>
        <tr>
            <td class="k">Class</td><td class="s">:</td><td class="v">{{ $student['class_label'] ?? trim(($student['class'] ?? '').'-'.($student['section'] ?? ''), '-') }}</td>
            <td class="k2">Group</td><td class="s">:</td><td class="v">{{ $student['group_name'] ?: '-' }}</td>
        </tr>
    </table>

    <table class="marks">
        <thead>
            <tr>
                <th rowspan="2" style="width: 26%;">Name of Subjects</th>
                <th rowspan="2">Full<br>Marks</th>
                <th rowspan="2">Highest<br>Marks</th>
                <th colspan="{{ count($componentColumns) }}">Obtaining Marks</th>
                <th rowspan="2">Total<br>Marks</th>
                <th rowspan="2">Letter<br>Grade</th>
                <th rowspan="2">Grade<br>Point</th>
            </tr>
            <tr>
                @foreach ($componentColumns as $column)
                    <th class="comp">{{ $column }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($subjectRows as $row)
                <tr>
                    <td class="sub">{{ $row['name'] }}</td>
                    <td class="num">{{ $row['full'] }}</td>
                    <td>{{ $row['highest'] }}</td>
                    @foreach ($componentColumns as $index => $column)
                        <td class="comp">{{ $row['columnValues'][$index] ?? '-' }}</td>
                    @endforeach
                    <td class="num">{{ $row['total'] }}</td>
                    @if (($row['gradeRowspan'] ?? 1) > 0)
                        <td class="grade" rowspan="{{ $row['gradeRowspan'] ?? 1 }}">{{ $row['letterGrade'] }}</td>
                        <td class="grade" rowspan="{{ $row['gradeRowspan'] ?? 1 }}">{{ $row['gradePoint'] }}</td>
                    @endif
                </tr>
            @endforeach
            <tr class="total">
                <td class="sub">Total Exam Marks</td>
                <td>{{ $totals['full'] }}</td>
                <td colspan="{{ count($componentColumns) + 1 }}" style="text-align: right;">Obtained Marks &amp; GPA</td>
                <td>{{ $totals['obtained'] }}</td>
                <td class="{{ $totals['letterGrade'] === 'F' ? 'fail' : '' }}">{{ $totals['letterGrade'] }}</td>
                <td>{{ $gpaText($totals['gpa']) }}</td>
            </tr>
        </tbody>
    </table>

    <table class="bottom">
        <tr>
            <td style="width: 34%;">
                <table class="status">
                    <tr><td>Result Status</td><td class="val {{ $isFailed ? 'fail-text' : 'pass-text' }}">{{ $totals['resultStatus'] }}</td></tr>
                    <tr><td>GPA (Without 4th)</td><td class="val">{{ (float) ($totals['gpaWithoutFourth'] ?? $totals['gpa']) == 0 ? '0.0' : number_format((float) ($totals['gpaWithoutFourth'] ?? $totals['gpa']), 2) }}</td></tr>
                    <tr><td>Failed Subject (s)</td><td class="val">{{ $meta['failedSubjects'] ?? 0 }}</td></tr>
                    <tr><td>Class Position</td><td class="val">{{ $meta['classPosition'] ?? 0 }}</td></tr>
                    <tr><td>Shift Position</td><td class="val">{{ $meta['shiftPosition'] ?? 0 }}</td></tr>
                    <tr><td>Section Position</td><td class="val">{{ $meta['sectionPosition'] ?? 0 }}</td></tr>
                    <tr><td>Working Days</td><td class="val">{{ $meta['workingDays'] ?? '' }}</td></tr>
                    <tr><td>Total Present</td><td class="val">{{ $meta['totalPresent'] ?? '' }}</td></tr>
                    <tr><td>Total Absent</td><td class="val">{{ $meta['totalAbsent'] ?? '' }}</td></tr>
                </table>
            </td>
            <td style="width: 46%; padding-left: 6px;">
                <table style="width: 100%;">
                    <tr>
                        <td style="width: 50%; vertical-align: top; padding-right: 3px;">
                            <table class="box">
                                <tr><th colspan="2">Moral &amp; Behavior Evaluation</th></tr>
                                @foreach (['Excellent', 'Good', 'Average', 'Poor'] as $label)
                                    <tr><td class="tick"></td><td>{{ $label }}</td></tr>
                                @endforeach
                            </table>
                        </td>
                        <td style="width: 50%; vertical-align: top; padding-left: 3px;">
                            <table class="box">
                                <tr><th colspan="2">Co-Curricular Activities</th></tr>
                                @foreach (['Sports', 'Cultural Function', 'Scout/BNCC', 'Math Olympiad'] as $label)
                                    <tr><td class="tick"></td><td>{{ $label }}</td></tr>
                                @endforeach
                            </table>
                        </td>
                    </tr>
                </table>
                <div class="comments"><strong><u>Comments:</u></strong> {{ $meta['remarks'] ?? '' }}</div>
            </td>
            <td style="width: 20%; text-align: right;" class="qr">
                @if ($qrDataUri ?? false)
                    <img src="{{ $qrDataUri }}">
                @endif
            </td>
        </tr>
    </table>

    <table class="signs">
        <tr>
            <td>@include('school.partials.signature-slot', ['position' => 'Mark Sheet Left', 'label' => 'Guardian Signature'])</td>
            <td>@include('school.partials.signature-slot', ['position' => 'Mark Sheet Middle', 'label' => 'Class Teacher'])</td>
            <td>@include('school.partials.signature-slot', ['position' => 'Mark Sheet Right', 'label' => 'Head Teacher'])</td>
        </tr>
    </table>

    <table class="foot">
        <tr>
            <td>{{ config('app.name') }}</td>
            <td style="text-align: right;">Date of Publication of Results: {{ $publishDate }}</td>
        </tr>
    </table>
</div>
