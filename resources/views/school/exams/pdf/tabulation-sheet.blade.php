<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 5mm; }
        body { font-family: sans-serif; font-size: 9px; color: #1f2937; margin: 0; }

        .frame { border: 2px solid #000; padding: 6px; page-break-inside: avoid; }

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
         * ones, as column count grows (even with percentage-based widths).
         * So the Student ID/Name/Roll block and the subject-marks block are
         * rendered as two separate tables, floated side by side with
         * identical fixed row heights and no gap between them, so they read
         * as one continuous bordered table while each table's own columns
         * (either all-wide-text or all-narrow data) size correctly.
         *
         * A single floated pair can only hold rows that fit on one page -
         * DomPDF does not keep two independently floated tables in sync
         * across a page break - so the student list is split into fixed-size
         * page batches, each with its own floated pair and its own repeated
         * header, with a page break forced between batches.
         */
        .sheet-wrap { margin-top: 6px; }
        .clearfix { clear: both; }
        table.info, table.marks { float: left; border-collapse: collapse; table-layout: fixed; }
        table.info th, table.info td, table.marks th, table.marks td {
            border: 1px solid #555; padding: 2px 3px; text-align: center; vertical-align: middle;
            word-wrap: break-word; font-size: 9px;
        }
        table.info thead th, table.marks thead th { background: #eef2ff; font-weight: bold; }
        table.info td.name { text-align: left; padding: 0; }
        table.info tbody td, table.info tbody th { height: 24px; }
        table.marks tbody td { height: 24px; padding: 0; }

        /*
         * Same overflow risk as the Name column: a value that doesn't fit
         * its narrow column (e.g. a wrapped "Absent") would wrap onto
         * multiple lines and grow that row taller than 24px, drifting this
         * table out of sync with the fixed-height Name table floated next
         * to it. Clamp every marks cell to the same fixed-height clip.
         */
        .cell-clip {
            display: block;
            height: 24px;
            overflow: hidden;
            line-height: 20px;
        }

        /*
         * A cell's CSS height is only a minimum in DomPDF's table layout -
         * a cell will still grow taller to fit a long wrapped name, which
         * would push every later row in the Name table out of alignment
         * with the (short, numeric) marks table floated next to it. Clamping
         * the name to an inner block with a fixed height and overflow:hidden
         * keeps every body row exactly 24px tall in both tables.
         */
        .name-clip {
            display: block;
            height: 24px;
            overflow: hidden;
            line-height: 11px;
            padding: 2px 3px;
        }

        /*
         * Subject names and their CQ/MCQ/Practical/Total sub-column labels
         * are rotated 90 degrees so every heading reads the same way - top
         * to bottom in a single line - no matter how narrow its column is.
         */
        table.marks thead tr.subject-row th { height: 210px; }
        table.marks thead tr.component-row th { height: 60px; }
        table.info thead tr.top-row th { height: 210px; border-bottom: none; }
        table.info thead tr.bottom-row th { height: 60px; border-top: none; }
        .subject-rotate {
            display: block;
            width: 200px;
            white-space: nowrap;
            overflow: hidden;
            transform: rotate(-90deg);
            transform-origin: left top;
            position: relative;
            left: 18px;
            top: 100px;
        }

        /*
         * The summary headers (Total Mark, GPA, ...) and the component
         * labels (CQ, MCQ, ...) sit in single, narrower columns than the
         * subject headers above, so the rotated text needs a smaller
         * horizontal offset to stay centred within its own column instead
         * of bleeding into the next one.
         */
        .summary-rotate {
            display: block;
            width: 150px;
            white-space: nowrap;
            overflow: hidden;
            transform: rotate(-90deg);
            transform-origin: left top;
            position: relative;
            left: 7px;
            top: 100px;
        }
        .component-rotate {
            display: block;
            width: 50px;
            white-space: nowrap;
            overflow: hidden;
            transform: rotate(-90deg);
            transform-origin: left top;
            position: relative;
            left: 2px;
            top: 45px;
        }

        .footer { text-align: right; font-size: 9.5px; color: #555; margin-top: 4px; clear: both; }
    </style>
</head>
<body>
    @php
        $idColWidth = 34;
        $nameColWidth = 128;
        $rollColWidth = 22;
        $wideColWidth = 18;
        $summaryColWidth = 26;
        $rowBatches = $rows->chunk(8);
    @endphp

    @foreach ($rowBatches as $batch)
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

        <div class="sheet-wrap">
            <table class="info" style="width: {{ $idColWidth + $nameColWidth + $rollColWidth }}px;">
                <thead>
                    <tr class="top-row">
                        <th style="width: {{ $idColWidth }}px;">Student ID</th>
                        <th style="width: {{ $nameColWidth }}px;">Name</th>
                        <th style="width: {{ $rollColWidth }}px;">Roll</th>
                    </tr>
                    <tr class="bottom-row">
                        <th style="width: {{ $idColWidth }}px;"></th>
                        <th style="width: {{ $nameColWidth }}px;"></th>
                        <th style="width: {{ $rollColWidth }}px;"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($batch as $row)
                        <tr>
                            <td style="width: {{ $idColWidth }}px;">{{ $row['student']->admission_number ?? $row['student']->id }}</td>
                            <td class="name" style="width: {{ $nameColWidth }}px;"><span class="name-clip">{{ \Illuminate\Support\Str::limit($row['student']->name ?: '(No Name)', 46) }}</span></td>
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
                        <th style="width: {{ $summaryColWidth }}px;"><span class="summary-rotate">Total Mark</span></th>
                        <th style="width: {{ $summaryColWidth }}px;"><span class="summary-rotate">GPA</span></th>
                        <th style="width: {{ $summaryColWidth }}px;"><span class="summary-rotate">Letter Grade</span></th>
                        <th style="width: {{ $summaryColWidth }}px;"><span class="summary-rotate">Position</span></th>
                        <th style="width: {{ $summaryColWidth }}px;"><span class="summary-rotate">Attendance</span></th>
                    </tr>
                    <tr class="component-row">
                        @foreach ($subjectColumns as $column)
                            @foreach ($column['components'] as $component)
                                <th style="width: {{ $wideColWidth }}px;"><span class="component-rotate">{{ $component->shortCode?->name ?? '-' }}</span></th>
                            @endforeach
                            <th style="width: {{ $wideColWidth }}px;"><span class="component-rotate">Total</span></th>
                        @endforeach
                        <th style="width: {{ $summaryColWidth }}px;"></th>
                        <th style="width: {{ $summaryColWidth }}px;"></th>
                        <th style="width: {{ $summaryColWidth }}px;"></th>
                        <th style="width: {{ $summaryColWidth }}px;"></th>
                        <th style="width: {{ $summaryColWidth }}px;"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($batch as $row)
                        <tr>
                            @foreach ($row['subjectData'] as $subject)
                                @foreach ($subject['components'] as $value)
                                    <td style="width: {{ $wideColWidth }}px;"><span class="cell-clip">{{ $subject['is_absent'] ? '-' : $value }}</span></td>
                                @endforeach
                                <td style="width: {{ $wideColWidth }}px;"><span class="cell-clip">{{ $subject['is_absent'] ? '-' : $subject['total'] }}</span></td>
                            @endforeach
                            <td style="width: {{ $summaryColWidth }}px;"><span class="cell-clip">{{ $row['result']['total_obtained'] ?? 0 }}</span></td>
                            <td style="width: {{ $summaryColWidth }}px;"><span class="cell-clip">{{ $row['result']['gpa'] ?? 0 }}</span></td>
                            <td style="width: {{ $summaryColWidth }}px;"><span class="cell-clip">{{ $row['result']['grade']?->name ?? 'F' }}</span></td>
                            <td style="width: {{ $summaryColWidth }}px;"><span class="cell-clip">{{ $row['result']['position'] ?? '-' }}</span></td>
                            <td style="width: {{ $summaryColWidth }}px;"><span class="cell-clip">{{ $row['attendance'] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="clearfix"></div>
        </div>

        <div class="footer">SaaS School Management</div>
        </div>
    @endforeach
</body>
</html>
