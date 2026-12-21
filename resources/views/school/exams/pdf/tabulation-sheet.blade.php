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

        /*
         * DomPDF paints a table cell's own CSS background in a separate
         * pass from its content, and for a header cell that holds the
         * absolutely-positioned rotated text, that per-cell background
         * pass can land on top of the text and blank it out (only
         * noticeable once there are enough columns - a handful of header
         * cells would go invisible while their neighbours rendered fine).
         * Painting the background on the row instead of each individual
         * cell avoids that per-cell pass entirely.
         */
        table.sheet thead th.rotate-cell { vertical-align: top; }
        table.sheet td.name { text-align: left; white-space: normal; }
        table.sheet tbody td { height: 24px; }

        /*
         * Subject names and their CQ/MCQ/Practical/Total sub-column labels
         * are rotated 90 degrees so every heading reads the same way - top
         * to bottom in a single line - no matter how narrow its column is.
         * Without table-layout:fixed, DomPDF sizes every column from its
         * content's actual layout box - and a `transform: rotate()` only
         * repaints a box, it does not shrink the horizontal space that box
         * reserves before rotation. A plain rotated span 180px wide would
         * therefore force every subject column to reserve 180px of real
         * width even though it only *looks* like a thin vertical strip,
         * blowing the whole table far past the page. Taking the rotated
         * span out of layout with position:absolute (anchored to its th,
         * which is position:relative) means it paints over the header row
         * without contributing to the column's width at all - the column's
         * width is then driven only by its narrow body cells below it.
         */
        table.sheet thead tr.subject-row th { height: 190px; }
        table.sheet thead tr.component-row th { height: 55px; }
        table.sheet thead tr.id-row th { border-bottom: none; }

        /*
         * DomPDF does not resolve position:absolute correctly when its
         * containing block is a table cell itself - the element escapes
         * and paints near the page origin instead of inside the cell. A
         * plain, non-table <div> wrapper placed inside the <th> and marked
         * position:relative gives the absolutely-positioned rotated span a
         * containing block DomPDF handles correctly, so it paints inside
         * its own header cell instead of leaking onto the page.
         *
         * Once the rotated span is absolutely positioned it no longer
         * contributes any in-flow height either, so the row collapses to
         * almost nothing unless something in-flow still reserves the
         * header row's height - that's this wrapper: a sliver (2px) wide
         * so it barely affects column width, but exactly as tall as its
         * row needs to be so the header doesn't collapse under the
         * rotated text that's now just painted on top of it.
         */
        .rotate-wrap { position: relative; width: 2px; }
        table.sheet thead tr.subject-row .rotate-wrap { height: 190px; }
        table.sheet thead tr.component-row .rotate-wrap { height: 55px; }
        table.sheet thead tr.id-row .rotate-wrap { height: 245px; }
        .subject-rotate {
            display: block;
            width: 180px;
            white-space: nowrap;
            overflow: hidden;
            transform: rotate(-90deg);
            transform-origin: left top;
            position: absolute;
            left: 16px;
            top: 185px;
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
            width: 130px;
            white-space: nowrap;
            overflow: hidden;
            transform: rotate(-90deg);
            transform-origin: left top;
            position: absolute;
            left: 8px;
            top: 188px;
        }
        .component-rotate {
            display: block;
            width: 45px;
            white-space: nowrap;
            overflow: hidden;
            transform: rotate(-90deg);
            transform-origin: left top;
            position: absolute;
            left: 4px;
            top: 50px;
        }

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
                        <div class="rotate-wrap"><span class="subject-rotate">{{ $column['examSubject']->subject?->name }}</span></div>
                    </th>
                @endforeach
                @foreach (['Total Mark', 'GPA', 'Letter Grade', 'Position', 'Attendance'] as $summaryLabel)
                    <th class="rotate-cell" rowspan="2">
                        <div class="rotate-wrap"><span class="summary-rotate">{{ $summaryLabel }}</span></div>
                    </th>
                @endforeach
            </tr>
            <tr class="component-row">
                @foreach ($subjectColumns as $column)
                    @foreach ($column['components'] as $component)
                        <th class="rotate-cell"><div class="rotate-wrap"><span class="component-rotate">{{ $component->shortCode?->name ?? '-' }}</span></div></th>
                    @endforeach
                    <th class="rotate-cell"><div class="rotate-wrap"><span class="component-rotate">Total</span></div></th>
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

    <div class="footer">SaaS School Management</div>
</body>
</html>
