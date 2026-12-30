<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    @include('school.mark-sheets.pdf._academic-transcript-style')
</head>
<body>
    @include($variant == 1 ? 'school.mark-sheets.pdf._transcript-template-1' : 'school.mark-sheets.pdf._academic-transcript-sheet')
</body>
</html>
