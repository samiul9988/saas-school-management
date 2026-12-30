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

        .meta-row { margin-top: 6px; margin-bottom: 6px; font-size: 11px; }
        .meta-row span { margin-right: 26px; }
        .meta-row b { margin-right: 4px; }

        /*
         * This is a SINGLE table, not two tables floated side by side.
         * table-layout:fixed forces DomPDF to rescale every column's width
         * to make the declared widths add up, and it does that rescale
         * unevenly once there are a lot of narrow data columns next to one
         * wide text column - the wide column (Name) gets squeezed down to
         * a sliver and its text wraps letter by letter. Leaving the table
         * in its default auto layout lets every column size itself from
         * its own content/declared width instead, and it also lets DomPDF
         * repeat the <thead> natively on every page, so there is no need
         * for manual row-batching or page-break bookkeeping.
         */
        table.sheet { border-collapse: collapse; width: 100%; border: 2px solid #000; }
        table.sheet th, table.sheet td {
            border: 1px solid #555; padding: 2px 3px; text-align: center; vertical-align: middle;
            white-space: nowrap; font-size: 9px;
        }
        table.sheet thead tr { background: #eef2ff; }
        table.sheet thead th { font-weight: bold; }
        table.sheet td.name { text-align: left; white-space: normal; }
        table.sheet tbody td { height: 24px; }

        /*
         * Subject names and their CQ/MCQ/Practical/Total sub-column labels
         * need to read top-to-bottom in a single line no matter how narrow
         * their column is, so each one is a pre-rotated PNG (built in
         * RotatedLabelImage) rather than a CSS-rotated <span>.
         *
         * A CSS `transform: rotate()` only repaints a box - it doesn't
         * shrink the horizontal space that box reserves before rotation -
         * so a rotated span wide enough to hold a long subject name would
         * force that column far wider than it should be unless taken out
         * of flow with position:absolute. DomPDF's handling of absolutely
         * positioned descendants inside table cells isn't reliable once a
         * row has this many columns: it has been observed to paint a
         * handful of labels on top of each other, or hide a label behind
         * a sibling cell's background, with no pattern a page author can
         * predict or work around from CSS alone.
         *
         * A plain <img> sidesteps all of that: its width/height are the
         * already-rotated pixel dimensions, so it's ordinary in-flow
         * content - the column sizes to its real (narrow) width exactly
         * like any other cell, and the header row sizes to its real
         * (tall) height, with no special positioning involved at all.
         */
        table.sheet thead th.rotate-cell { vertical-align: bottom; }
        table.sheet thead th.rotate-cell img { display: block; margin: 0 auto; }

        .footer { text-align: right; font-size: 9.5px; color: #555; margin-top: 4px; }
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
        $idColWidth = 34;
        $nameColWidth = 120;
        $rollColWidth = 22;
        $wideColWidth = 18;
        $summaryColWidth = 24;
    @endphp

    <table class="sheet">
        <colgroup>
            <col style="width: {{ $idColWidth }}px;">
            <col style="width: {{ $nameColWidth }}px;">
            <col style="width: {{ $rollColWidth }}px;">
            @foreach ($subjectColumns as $column)
                @for ($i = 0; $i < $column['components']->count() + 1; $i++)
                    <col style="width: {{ $wideColWidth }}px;">
                @endfor
            @endforeach
            @for ($i = 0; $i < 5; $i++)
                <col style="width: {{ $summaryColWidth }}px;">
            @endfor
        </colgroup>
        <thead>
            <tr class="id-row">
                <th rowspan="2">Student ID</th>
                <th rowspan="2">Name</th>
                <th rowspan="2">Roll</th>
                @foreach ($subjectColumns as $column)
                    <th class="rotate-cell" colspan="{{ $column['components']->count() + 1 }}">
                        <img src="{{ \App\Support\RotatedLabelImage::dataUri($column['examSubject']->subject?->name ?? '') }}" alt="">
                    </th>
                @endforeach
                @foreach (['Total Mark', 'GPA', 'Letter Grade', 'Position', 'Attendance'] as $summaryLabel)
                    <th class="rotate-cell" rowspan="2">
                        <img src="{{ \App\Support\RotatedLabelImage::dataUri($summaryLabel) }}" alt="">
                    </th>
                @endforeach
            </tr>
            <tr class="component-row">
                @foreach ($subjectColumns as $column)
                    @foreach ($column['components'] as $component)
                        <th class="rotate-cell">
                            <img src="{{ \App\Support\RotatedLabelImage::dataUri($component->shortCode?->name ?? '-') }}" alt="">
                        </th>
                    @endforeach
                    <th class="rotate-cell">
                        <img src="{{ \App\Support\RotatedLabelImage::dataUri('Total') }}" alt="">
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $row['student']->admission_number ?? $row['student']->id }}</td>
                    <td class="name">{{ \Illuminate\Support\Str::limit($row['student']->name ?: '(No Name)', 46) }}</td>
                    <td>{{ $row['student']->roll }}</td>
                    @foreach ($row['subjectData'] as $subject)
                        @foreach ($subject['components'] as $value)
                            <td>{{ $subject['is_absent'] ? '-' : $value }}</td>
                        @endforeach
                        <td>{{ $subject['is_absent'] ? '-' : $subject['total'] }}</td>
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

    <div class="footer">{{ config('app.name') }}</div>
</body>
</html>
