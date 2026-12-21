<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 5mm; }
        body { font-family: sans-serif; font-size: 9px; color: #1f2937; margin: 0; }

        .frame { border: 2px solid #000; padding: 6px; }

        .school-name { text-align: center; font-size: 20px; font-weight: bold; }
        .school-addr { text-align: center; font-size: 11px; color: #444; margin-top: 1px; }
        .sheet-title { text-align: center; font-size: 15px; font-weight: bold; margin-top: 2px; }

        .meta-row { margin-top: 6px; font-size: 11px; }
        .meta-row span { margin-right: 26px; }
        .meta-row b { margin-right: 4px; }

        /*
         * DomPDF's fixed-layout table engine does not keep an explicitly-wide
         * column honest once a table has a lot of columns of very different
         * widths - it progressively squeezes every column, including wide
         * ones, as column count grows. So the Student ID/Name/Roll block and
         * the subject-marks block are rendered as two separate tables,
         * floated side by side with identical fixed row heights and no gap
         * between them, so they read as one continuous bordered table while
         * each table's own columns (either all-wide-text or all-narrow data)
         * size correctly.
         */
        .sheet-wrap { margin-top: 6px; }
        .clearfix { clear: both; }
        table.info, table.marks { float: left; border-collapse: collapse; table-layout: fixed; }
        table.info th, table.info td, table.marks th, table.marks td {
            border: 1px solid #555; padding: 2px 3px; text-align: center; vertical-align: middle;
            word-wrap: break-word; font-size: 9px;
        }
        table.info thead th, table.marks thead th { background: #eef2ff; font-weight: bold; }
        table.info td.name { text-align: left; }
        table.info td, table.info th { height: 20px; }
        table.marks td { height: 20px; }

        /*
         * Subject names are long phrases that would need a very wide column
         * if printed horizontally, but each one only spans a few narrow
         * CQ/MCQ/Total sub-columns. Rotating the label 90 degrees lets it
         * read top-to-bottom inside that narrow width, matching the desired
         * layout and keeping the whole sheet on one page.
         */
        table.marks thead tr.subject-row th { height: 180px; }
        .subject-rotate {
            display: block;
            width: 150px;
            white-space: nowrap;
            transform: rotate(-90deg);
            transform-origin: left top;
            position: relative;
            left: 18px;
            top: 100px;
        }

        /*
         * The summary headers (Total Mark, GPA, ...) sit in single,
         * narrower columns than the subject headers above, so the rotated
         * text needs a smaller horizontal offset to stay centred within its
         * own column instead of bleeding into the next one.
         */
        .summary-rotate {
            display: block;
            width: 150px;
            white-space: nowrap;
            transform: rotate(-90deg);
            transform-origin: left top;
            position: relative;
            left: 7px;
            top: 100px;
        }

        .footer { text-align: right; font-size: 9.5px; color: #555; margin-top: 4px; clear: both; }
    </style>
</head>
<body>
    <div class="frame">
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
        $idColWidth = 34;
        $nameColWidth = 128;
        $rollColWidth = 22;
        $wideColWidth = 18;
        $summaryColWidth = 26;
    @endphp

    <div class="sheet-wrap">
        <table class="info" style="width: {{ $idColWidth + $nameColWidth + $rollColWidth }}px;">
            <thead>
                <tr>
                    <th style="width: {{ $idColWidth }}px;" rowspan="2">Student ID</th>
                    <th style="width: {{ $nameColWidth }}px;" rowspan="2">Name</th>
                    <th style="width: {{ $rollColWidth }}px;" rowspan="2">Roll</th>
                </tr>
                <tr class="subject-row"></tr>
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

        @php
            $marksDataColCount = $subjectColumns->sum(fn ($column) => $column['components']->count() + 1);
            $marksTableWidth = $marksDataColCount * $wideColWidth + 5 * $summaryColWidth;
        @endphp

        <table class="marks" style="width: {{ $marksTableWidth }}px;">
            <thead>
                <tr class="subject-row">
                    @foreach ($subjectColumns as $column)
                        <th colspan="{{ $column['components']->count() + 1 }}">
                            <span class="subject-rotate">{{ $column['examSubject']->subject?->name }}</span>
                        </th>
                    @endforeach
                    <th rowspan="2" style="width: {{ $summaryColWidth }}px;"><span class="summary-rotate">Total Mark</span></th>
                    <th rowspan="2" style="width: {{ $summaryColWidth }}px;"><span class="summary-rotate">GPA</span></th>
                    <th rowspan="2" style="width: {{ $summaryColWidth }}px;"><span class="summary-rotate">Letter Grade</span></th>
                    <th rowspan="2" style="width: {{ $summaryColWidth }}px;"><span class="summary-rotate">Position</span></th>
                    <th rowspan="2" style="width: {{ $summaryColWidth }}px;"><span class="summary-rotate">Attendance</span></th>
                </tr>
                <tr>
                    @foreach ($subjectColumns as $column)
                        @foreach ($column['components'] as $component)
                            <th style="width: {{ $wideColWidth }}px;">{{ $component->shortCode?->name ?? '-' }}</th>
                        @endforeach
                        <th style="width: {{ $wideColWidth }}px;">Total</th>
                    @endforeach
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
                        <td style="width: {{ $summaryColWidth }}px;">{{ $row['result']['total_obtained'] ?? 0 }}</td>
                        <td style="width: {{ $summaryColWidth }}px;">{{ $row['result']['gpa'] ?? 0 }}</td>
                        <td style="width: {{ $summaryColWidth }}px;">{{ $row['result']['grade']?->name ?? 'F' }}</td>
                        <td style="width: {{ $summaryColWidth }}px;">{{ $row['result']['position'] ?? '-' }}</td>
                        <td style="width: {{ $summaryColWidth }}px;">{{ $row['attendance'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="clearfix"></div>
    </div>

    <div class="footer">SaaS School Management</div>
    </div>
</body>
</html>
