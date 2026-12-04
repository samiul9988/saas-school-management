<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 6mm; }
        body { font-family: sans-serif; font-size: 10px; color: #1f2937; margin: 0; }

        .school-name { text-align: center; font-size: 20px; font-weight: bold; }
        .school-addr { text-align: center; font-size: 11px; color: #444; margin-top: 1px; }
        .sheet-title { text-align: center; font-size: 15px; font-weight: bold; margin-top: 2px; }

        .meta-row { margin-top: 6px; font-size: 11px; }
        .meta-row span { margin-right: 26px; }
        .meta-row b { margin-right: 4px; }

        table.tab { width: 100%; border-collapse: collapse; margin-top: 6px; table-layout: fixed; }
        table.tab th, table.tab td { border: 1px solid #555; padding: 3px 4px; text-align: center; vertical-align: middle; word-wrap: break-word; font-size: 10px; }
        table.tab thead th { background: #eef2ff; font-weight: bold; }
        table.tab td.name { text-align: left; }
        table.tab col.name-col { width: 110px; }
        table.tab col.roll-col { width: 30px; }
        table.tab col.id-col { width: 48px; }
        table.tab col.wide-col { width: 42px; }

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

    <table class="tab">
        <colgroup>
            <col class="id-col">
            <col class="name-col">
            <col class="roll-col">
            @foreach ($subjectColumns as $column)
                @foreach ($column['components'] as $component)
                    <col class="wide-col">
                @endforeach
                <col class="wide-col">
            @endforeach
            <col class="wide-col">
            <col class="wide-col">
            <col class="wide-col">
            <col class="wide-col">
            <col class="wide-col">
        </colgroup>
        <thead>
            <tr>
                <th rowspan="2">Student ID</th>
                <th rowspan="2">Name</th>
                <th rowspan="2">Roll</th>
                @foreach ($subjectColumns as $column)
                    <th colspan="{{ $column['components']->count() + 1 }}">{{ $column['examSubject']->subject?->name }}</th>
                @endforeach
                <th rowspan="2">Total<br>Mark</th>
                <th rowspan="2">GPA</th>
                <th rowspan="2">Letter<br>Grade</th>
                <th rowspan="2">Position</th>
                <th rowspan="2">Attendance</th>
            </tr>
            <tr>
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
</body>
</html>
