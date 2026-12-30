<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Tabulation Sheet') }}</h2>
    </x-slot>

    @if (session('error'))
        <div class="mb-4 bg-red-100 text-red-800 px-4 py-2 rounded">{{ session('error') }}</div>
    @endif

    <div class="bg-white shadow-sm rounded-lg">
        <div class="px-6 py-4 border-b font-semibold">Tabulation Sheet Download</div>
        <div class="p-6">
            <form method="GET" action="{{ route('school.exams.tabulation-sheet') }}" class="flex flex-wrap gap-4 items-end">
                <div>
                    <x-input-label for="school_class_id" value="Class" />
                    <select id="school_class_id" name="school_class_id" class="mt-1 border-gray-300 rounded-md shadow-sm">
                        <option value="">All</option>
                        @foreach ($classes as $class)
                            <option value="{{ $class->id }}" @selected($selectedClassId == $class->id)>{{ $class->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="section_id" value="Section" />
                    <select id="section_id" name="section_id" class="mt-1 border-gray-300 rounded-md shadow-sm">
                        <option value="">All</option>
                        @foreach ($allSections as $section)
                            <option value="{{ $section->id }}" data-class-id="{{ $section->school_class_id }}" @selected($selectedSectionId == $section->id)>{{ $section->schoolClass?->name }} - {{ $section->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="exam_id" value="Exam List" />
                    <select id="exam_id" name="exam_id" class="mt-1 border-gray-300 rounded-md shadow-sm" required>
                        <option value="">Select</option>
                        @foreach ($exams as $exam)
                            <option value="{{ $exam->id }}" @selected($selectedExamId == $exam->id)>{{ $exam->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="bg-indigo-600 text-white px-6 py-2 rounded hover:bg-indigo-700">
                    <i class="bi bi-search"></i> Search
                </button>
            </form>

            @include('school.partials.class-filtered-select-script')
            <script>
                wireClassFilteredSelect('school_class_id', 'section_id');
            </script>
        </div>

        @if ($selectedExamId)
            <table class="w-full text-sm text-left">
                <thead class="bg-blue-100">
                    <tr class="text-gray-700">
                        <th class="py-2 px-4">Class</th>
                        <th class="py-2 px-4">Shift</th>
                        <th class="py-2 px-4">Section</th>
                        <th class="py-2 px-4">Download</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sections as $section)
                        <tr class="border-t">
                            <td class="py-2 px-4">{{ $section->schoolClass?->name }}</td>
                            <td class="py-2 px-4">{{ $section->shift?->name ?? 'N/A' }}</td>
                            <td class="py-2 px-4">{{ $section->name }}</td>
                            <td class="py-2 px-4">
                                <a href="{{ route('school.exams.tabulation-sheet.download', ['exam_id' => $selectedExamId, 'section_id' => $section->id]) }}"
                                   class="inline-block bg-blue-600 text-white px-4 py-1.5 rounded hover:bg-blue-700 text-sm">Download</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-4 px-4 text-center text-gray-400">No sections with subjects configured for this exam yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        @endif
    </div>
</x-app-layout>
