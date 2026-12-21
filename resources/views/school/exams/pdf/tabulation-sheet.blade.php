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
         * A single table, sized with percentage column widths (not literal
         * pixels), is what keeps DomPDF from squeezing the wide Name column
         * down to one letter per line once there are a lot of narrow mark
         * columns - and because it is one table (not two tables floated side
         * by side), its <thead> repeats correctly on every page for classes
         * with many students, instead of the two tables drifting apart
         * across a page break.
         */
        table.tab { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 6px; }
        table.tab th, table.tab td {
            border: 1px solid #555; padding: 2px 3px; text-align: center; vertical-align: middle;
            word-wrap: break-word; font-size: 9px;
        }
        table.tab thead th { background: #eef2ff; font-weight: bold; }
        table.tab td.name { text-align: left; }
        table.tab tbody td { height: 24px; }

        /*
         * Subject names are long phrases that would need a very wide column
         * if printed horizontally, but each one only spans a few narrow
         * CQ/MCQ/Total sub-columns. Rotating the label 90 degrees lets it
         * read top-to-bottom inside that narrow width, matching the desired
         * layout and keeping the whole sheet on one page.
         */
        table.tab thead tr.subject-row th { height: 180px; }
        table.tab thead tr.component-row th { height: 24px; }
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

        .footer { text-align: right; font-size: 9.5px; color: #555; margin-top: 4px; }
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
        $idPct = 3.5;
        $namePct = 11;
        $rollPct = 2.5;
        $summaryPct = 3;
        $marksDataColCount = $subjectColumns->sum(fn ($column) => $column['components']->count() + 1);
        $dataColPct = $marksDataColCount > 0
            ? (100 - $idPct - $namePct - $rollPct - $summaryPct * 5) / $marksDataColCount
            : 0;
    @endphp

    <table class="tab">
        <colgroup>
            <col style="width: {{ $idPct }}%;">
            <col style="width: {{ $namePct }}%;">
            <col style="width: {{ $rollPct }}%;">
            @foreach ($subjectColumns as $column)
                @foreach ($column['components'] as $component)
                    <col style="width: {{ $dataColPct }}%;">
                @endforeach
                <col style="width: {{ $dataColPct }}%;">
            @endforeach
            <col style="width: {{ $summaryPct }}%;">
            <col style="width: {{ $summaryPct }}%;">
            <col style="width: {{ $summaryPct }}%;">
            <col style="width: {{ $summaryPct }}%;">
            <col style="width: {{ $summaryPct }}%;">
        </colgroup>
        <thead>
            <tr class="subject-row">
                <th rowspan="2">Student ID</th>
                <th rowspan="2">Name</th>
                <th rowspan="2">Roll</th>
                @foreach ($subjectColumns as $column)
                    <th colspan="{{ $column['components']->count() + 1 }}">
                        <span class="subject-rotate">{{ $column['examSubject']->subject?->name }}</span>
                    </th>
                @endforeach
                <th rowspan="2"><span class="summary-rotate">Total Mark</span></th>
                <th rowspan="2"><span class="summary-rotate">GPA</span></th>
                <th rowspan="2"><span class="summary-rotate">Letter Grade</span></th>
                <th rowspan="2"><span class="summary-rotate">Position</span></th>
                <th rowspan="2"><span class="summary-rotate">Attendance</span></th>
            </tr>
            <tr class="component-row">
                @foreach ($subjectColumns as $column)
                    @foreach ($column['components'] as $component)
                        <th>{{ $component->shortCode?->name ?? '-' }}</th>
                    @endforeach
                    <th>Total</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $row['student']->admission_number ?? $row['student']->id }}</td>
                    <td class="name">{{ $row['student']->name }}</td>
                    <td>{{ $row['student']->roll }}</td>
                    @foreach ($row['subjectData'] as $subject)
                        @foreach ($subject['components'] as $value)
                            <td>{{ $subject['is_absent'] ? '-' : $value }}</td>
                        @endforeach
                        <td>{{ $subject['is_absent'] ? 'Absent' : $subject['total'] }}</td>
                    @endforeach
                    <td>{{ $row['result']['total_obtained'] ?? 0 }}</td>
                    <td>{{ $row['result']['gpa'] ?? 0 }}</td>
                    <td>{{ $row['result']['grade']?->name ?? 'F' }}</td>
                    <td>{{ $row['result']['position'] ?? '-' }}</td>
                    <td>{{ $row['attendance'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="footer">SaaS School Management</div>
    </div>
</body>
</html>
