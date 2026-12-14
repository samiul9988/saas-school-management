<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 5mm; }
        body { font-family: sans-serif; font-size: 9px; color: #1f2937; margin: 0; }

        .school-name { text-align: center; font-size: 20px; font-weight: bold; }
        .school-addr { text-align: center; font-size: 11px; color: #444; margin-top: 1px; }
        .sheet-title { text-align: center; font-size: 15px; font-weight: bold; margin-top: 2px; }

        .meta-row { margin-top: 6px; font-size: 11px; }
        .meta-row span { margin-right: 26px; }
        .meta-row b { margin-right: 4px; }

        /*
         * The student Name column needs to stay wide and readable while the
         * subject mark columns need to elastically shrink to fit many
         * subjects on one page. DomPDF's fixed-layout table engine does not
         * keep an explicitly-wide column honest once a table has a lot of
         * columns of very different widths - it progressively squeezes every
         * column, including the wide one, the more columns are added. So the
         * Student ID/Name/Roll block and the marks block are rendered as two
         * separate tables, floated side by side with identical, fixed row
         * heights, so their rows line up without the wide Name column ever
         * sharing a table with dozens of narrow mark columns.
         */
        .sheet-wrap { margin-top: 6px; }
        .clearfix { clear: both; }
        table.info, table.marks { float: left; border-collapse: collapse; table-layout: fixed; }
        table.info th, table.info td, table.marks th, table.marks td {
            border: 1px solid #555; padding: 2px 3px; text-align: center; vertical-align: middle;
            word-wrap: break-word; font-size: 9px; height: 28px;
        }
        table.info thead th, table.marks thead th { background: #eef2ff; font-weight: bold; height: 26px; }
        table.info td.name {
            text-align: left;
            overflow: hidden;
            word-wrap: normal;
            word-break: normal;
        }

        .footer { text-align: right; font-size: 9.5px; color: #555; margin-top: 4px; clear: both; }
    </style>
</head>
<body>
    <div class="school-name">{{ strtoupper($school->name) }}</div>
    <div class="school-addr">{{ $school->address }}</div>
    <div class="sheet-title">Tabulation Sheet - {{ $exam->academicYear?->name ?? now()->year }}</div>
    <div class="meta-row">
        <span><b>Year:</b>{{ $exam->academicYear?->name ?? now()->year }}</span>
        <span><b>Class:</b>{{ $section->schoolClass?->name }}</span>
        <span><b>Section:</b>{{ $section->name }}</span>
        <span><b>Shift:</b>{{ $section->shift?->name ?? 'N/A' }}</span>
        <span><b>Exam:</b>{{ $exam->name }}</span>
    </div>

    @php
        $idColWidth = 42;
        $nameColWidth = 150;
        $rollColWidth = 26;
        $pageContentWidthPx = 1305; // Legal landscape minus 5mm margins at 96dpi
        $totalWideCols = $subjectColumns->sum(fn ($column) => $column['components']->count() + 1) + 5;
        $availableForWideCols = max(0, $pageContentWidthPx - $idColWidth - $nameColWidth - $rollColWidth);
        $wideColWidth = $totalWideCols > 0 ? max(20, (int) floor($availableForWideCols / $totalWideCols)) : 34;
    @endphp

    <div class="sheet-wrap">
        <table class="info" style="width: {{ $idColWidth + $nameColWidth + $rollColWidth }}px;">
            <thead>
                <tr>
                    <th style="width: {{ $idColWidth }}px;">Student ID</th>
                    <th style="width: {{ $nameColWidth }}px;">Name</th>
                    <th style="width: {{ $rollColWidth }}px;">Roll</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td style="width: {{ $idColWidth }}px;">{{ $row['student']->admission_number ?? $row['student']->id }}</td>
                        <td class="name" style="width: {{ $nameColWidth }}px;">{{ $row['student']->name }}</td>
                        <td style="width: {{ $rollColWidth }}px;">{{ $row['student']->roll }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table class="marks" style="width: {{ $totalWideCols * $wideColWidth }}px;">
            <thead>
                <tr>
                    @foreach ($subjectColumns as $column)
                        @foreach ($column['components'] as $component)
                            <th style="width: {{ $wideColWidth }}px;">{{ $column['examSubject']->subject?->name }}<br>{{ $component->shortCode?->name ?? '-' }}</th>
                        @endforeach
                        <th style="width: {{ $wideColWidth }}px;">{{ $column['examSubject']->subject?->name }}<br>Total</th>
                    @endforeach
                    <th style="width: {{ $wideColWidth }}px;">Total<br>Mark</th>
                    <th style="width: {{ $wideColWidth }}px;">GPA</th>
                    <th style="width: {{ $wideColWidth }}px;">Letter<br>Grade</th>
                    <th style="width: {{ $wideColWidth }}px;">Position</th>
                    <th style="width: {{ $wideColWidth }}px;">Attendance</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        @foreach ($row['subjectData'] as $subject)
                            @foreach ($subject['components'] as $value)
                                <td style="width: {{ $wideColWidth }}px;">{{ $subject['is_absent'] ? '-' : $value }}</td>
                            @endforeach
                            <td style="width: {{ $wideColWidth }}px;">{{ $subject['is_absent'] ? 'Absent' : $subject['total'] }}</td>
                        @endforeach
                        <td style="width: {{ $wideColWidth }}px;">{{ $row['result']['total_obtained'] ?? 0 }}</td>
                        <td style="width: {{ $wideColWidth }}px;">{{ $row['result']['gpa'] ?? 0 }}</td>
                        <td style="width: {{ $wideColWidth }}px;">{{ $row['result']['grade']?->name ?? 'F' }}</td>
                        <td style="width: {{ $wideColWidth }}px;">{{ $row['result']['position'] ?? '-' }}</td>
                        <td style="width: {{ $wideColWidth }}px;">{{ $row['attendance'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="clearfix"></div>
    </div>

    <div class="footer">SaaS School Management</div>
</body>
</html>
