@php
    $activeTab = request('tab', 'exam');
@endphp
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Initial Exam Setup') }}</h2>
    </x-slot>

    <div class="bg-white shadow-sm rounded-lg">
        <div class="border-b flex gap-1 px-4 pt-2">
            @foreach (['exam' => 'Exam', 'subject' => 'Subject', 'short-code' => 'Exam Short Code', 'grade' => 'Exam Grade'] as $key => $label)
                <a href="{{ route('school.exams.settings', ['tab' => $key]) }}"
                   class="px-4 py-2 text-sm rounded-t-md {{ $activeTab === $key ? 'bg-white border border-b-0 text-indigo-600 font-semibold' : 'text-gray-500 hover:text-gray-700' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>

        <div class="p-6">
            @if (session('status'))
                <div class="bg-green-100 text-green-800 px-4 py-2 rounded mb-4">{{ session('status') }}</div>
            @endif

            @if ($activeTab === 'exam')
                <p class="text-sm text-gray-500 mb-4">Manage exams from the full Exams page.</p>
                <table class="w-full text-sm text-left">
                    <thead class="bg-gray-50"><tr class="text-gray-500"><th class="py-2 px-3">Name</th><th class="py-2 px-3">Status</th><th class="py-2 px-3">Actions</th></tr></thead>
                    <tbody>
                        @foreach ($exams as $exam)
                            <tr class="border-t">
                                <td class="py-2 px-3">{{ $exam->name }}</td>
                                <td class="py-2 px-3 capitalize">{{ $exam->status }}</td>
                                <td class="py-2 px-3"><a href="{{ route('school.exams.edit', $exam) }}" class="text-indigo-600 hover:underline">Edit</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <a href="{{ route('school.exams.create') }}" class="inline-block mt-4 bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700 text-sm">+ Add Exam</a>

            @elseif ($activeTab === 'subject')
                <p class="text-sm text-gray-500 mb-4">Manage subjects from the full Subjects page. Listed by Code.</p>
                <table class="w-full text-sm text-left">
                    <thead class="bg-gray-50"><tr class="text-gray-500"><th class="py-2 px-3">Serial</th><th class="py-2 px-3">Name</th><th class="py-2 px-3">Code</th><th class="py-2 px-3">Actions</th></tr></thead>
                    <tbody>
                        @foreach ($subjects as $index => $subject)
                            <tr class="border-t">
                                <td class="py-2 px-3">{{ $index + 1 }}</td>
                                <td class="py-2 px-3">{{ $subject->name }}</td>
                                <td class="py-2 px-3">{{ $subject->code ?? '—' }}</td>
                                <td class="py-2 px-3 space-x-2">
                                    <a href="{{ route('school.subjects.edit', $subject) }}" class="text-indigo-600 hover:underline">Edit</a>
                                    <form action="{{ route('school.subjects.destroy', $subject) }}" method="POST" class="inline" onsubmit="return confirm('Delete this subject?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-600 hover:underline">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <a href="{{ route('school.subjects.create') }}" class="inline-block mt-4 bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700 text-sm">+ Add Subject</a>

            @elseif ($activeTab === 'short-code')
                <form method="GET" class="mb-4 max-w-xs">
                    <input type="hidden" name="tab" value="short-code">
                    <x-input-label for="short_code_school_class_id" value="Class" />
                    <select id="short_code_school_class_id" name="school_class_id" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" onchange="this.form.submit()">
                        <option value="">Select</option>
                        @foreach ($classes as $classOption)
                            <option value="{{ $classOption->id }}" @selected($selectedClassId == $classOption->id)>{{ $classOption->name }}</option>
                        @endforeach
                    </select>
                </form>

                <form method="POST" action="{{ route('school.exam-short-codes.class-setup') }}" class="mb-6">
                    @csrf
                    <input type="hidden" name="school_class_id" value="{{ $selectedClassId }}">
                    <table class="w-full text-sm text-left">
                        <thead class="bg-blue-100">
                            <tr class="text-gray-700">
                                <th class="py-2 px-3 w-10"></th>
                                <th class="py-2 px-3">Title</th>
                                <th class="py-2 px-3">Note</th>
                                <th class="py-2 px-3">Total Marks</th>
                                <th class="py-2 px-3">Pass Mark</th>
                                <th class="py-2 px-3">Acceptance</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($shortCodes as $shortCode)
                                <tr class="border-t">
                                    <td class="py-2 px-3">
                                        <input type="checkbox" name="short_code_ids[]" value="{{ $shortCode->id }}" @checked(in_array($shortCode->id, $selectedClassShortCodeIds, true)) @disabled(! $selectedClassId)>
                                    </td>
                                    <td class="py-2 px-3">{{ $shortCode->name }}</td>
                                    <td class="py-2 px-3">{{ $shortCode->note ?? '—' }}</td>
                                    <td class="py-2 px-3">{{ rtrim(rtrim(number_format($shortCode->default_total, 2), '0'), '.') }}</td>
                                    <td class="py-2 px-3">{{ rtrim(rtrim(number_format($shortCode->default_pass_mark, 2), '0'), '.') }}</td>
                                    <td class="py-2 px-3">{{ rtrim(rtrim(number_format($shortCode->default_acceptance, 2), '0'), '.') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="py-4 text-center text-gray-400">No short codes yet. Add one below first.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    <div class="mt-4">
                        @if ($selectedClassId)
                            <x-primary-button>Save</x-primary-button>
                        @else
                            <p class="text-sm text-gray-400">Select a class above to assign short codes to it.</p>
                        @endif
                    </div>
                </form>

                <h3 class="text-sm font-semibold text-gray-700 mb-2">Add a New Exam Short Code</h3>
                <form method="POST" action="{{ route('school.exam-short-codes.store') }}" class="grid grid-cols-2 sm:grid-cols-5 gap-3 items-end mb-6">
                    @csrf
                    <div>
                        <x-input-label for="name" value="Title" />
                        <x-text-input id="name" name="name" class="mt-1 block w-full" placeholder="e.g. SC-1" required />
                    </div>
                    <div>
                        <x-input-label for="note" value="Note" />
                        <x-text-input id="note" name="note" class="mt-1 block w-full" placeholder="e.g. Short Code -1" />
                    </div>
                    <div>
                        <x-input-label for="default_total" value="Total Marks" />
                        <x-text-input id="default_total" type="number" step="0.01" min="0" name="default_total" class="mt-1 block w-full" value="100" />
                    </div>
                    <div>
                        <x-input-label for="default_pass_mark" value="Pass Mark" />
                        <x-text-input id="default_pass_mark" type="number" step="0.01" min="0" name="default_pass_mark" class="mt-1 block w-full" value="0" />
                    </div>
                    <div>
                        <x-input-label for="default_acceptance" value="Acceptance" />
                        <x-text-input id="default_acceptance" type="number" step="0.01" min="0" name="default_acceptance" class="mt-1 block w-full" value="1" />
                    </div>
                    <div class="sm:col-span-5 flex justify-end">
                        <x-primary-button>Save</x-primary-button>
                    </div>
                </form>
                <table class="w-full text-sm text-left">
                    <thead class="bg-blue-100">
                        <tr class="text-gray-700">
                            <th class="py-2 px-3">Title</th>
                            <th class="py-2 px-3">Note</th>
                            <th class="py-2 px-3">Total Marks</th>
                            <th class="py-2 px-3">Pass Mark</th>
                            <th class="py-2 px-3">Acceptance</th>
                            <th class="py-2 px-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($shortCodes as $shortCode)
                            <tr class="border-t">
                                <td class="py-2 px-3">{{ $shortCode->name }}</td>
                                <td class="py-2 px-3">{{ $shortCode->note ?? '—' }}</td>
                                <td class="py-2 px-3">{{ rtrim(rtrim(number_format($shortCode->default_total, 2), '0'), '.') }}</td>
                                <td class="py-2 px-3">{{ rtrim(rtrim(number_format($shortCode->default_pass_mark, 2), '0'), '.') }}</td>
                                <td class="py-2 px-3">{{ rtrim(rtrim(number_format($shortCode->default_acceptance, 2), '0'), '.') }}</td>
                                <td class="py-2 px-3">
                                    <form action="{{ route('school.exam-short-codes.destroy', $shortCode) }}" method="POST" onsubmit="return confirm('Delete this short code?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-600 hover:underline">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-4 text-center text-gray-400">No short codes yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>

                <h3 class="text-sm font-semibold text-gray-700 mt-8 mb-2">Short Codes Assigned to Classes</h3>
                <table class="w-full text-sm text-left">
                    <thead class="bg-blue-100">
                        <tr class="text-gray-700">
                            <th class="py-2 px-3">Class</th>
                            <th class="py-2 px-3">Title</th>
                            <th class="py-2 px-3">Total Marks</th>
                            <th class="py-2 px-3">Pass Mark</th>
                            <th class="py-2 px-3">Acceptance</th>
                            <th class="py-2 px-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($shortCodeAssignments as $assignment)
                            <tr class="border-t">
                                <td class="py-2 px-3">{{ $assignment->schoolClass?->name }}</td>
                                <td class="py-2 px-3">
                                    <form action="{{ route('school.exam-short-code-assignments.update', $assignment) }}" method="POST" class="flex items-center gap-2">
                                        @csrf
                                        @method('PUT')
                                        <input type="text" name="title" value="{{ $assignment->title }}" class="w-full border-gray-300 rounded-md shadow-sm text-sm">
                                        <input type="hidden" name="total_marks" value="{{ $assignment->total_marks }}">
                                        <input type="hidden" name="pass_mark" value="{{ $assignment->pass_mark }}">
                                        <input type="hidden" name="acceptance" value="{{ $assignment->acceptance }}">
                                        <button type="submit" class="text-indigo-600 hover:underline text-xs whitespace-nowrap">Save</button>
                                    </form>
                                </td>
                                <td class="py-2 px-3">{{ rtrim(rtrim(number_format($assignment->total_marks, 2), '0'), '.') }}</td>
                                <td class="py-2 px-3">{{ rtrim(rtrim(number_format($assignment->pass_mark, 2), '0'), '.') }}</td>
                                <td class="py-2 px-3">{{ rtrim(rtrim(number_format($assignment->acceptance, 2), '0'), '.') }}</td>
                                <td class="py-2 px-3">
                                    <form action="{{ route('school.exam-short-code-assignments.destroy', $assignment) }}" method="POST" onsubmit="return confirm('Remove this short code from the class?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-600 hover:underline">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-4 text-center text-gray-400">No short codes assigned to any class yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>

            @elseif ($activeTab === 'grade')
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div>
                        <form method="GET" class="mb-4">
                            <input type="hidden" name="tab" value="grade">
                            <x-input-label for="school_class_id" value="Class" />
                            <select id="school_class_id" name="school_class_id" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" onchange="this.form.submit()">
                                <option value="">Select</option>
                                @foreach ($classes as $classOption)
                                    <option value="{{ $classOption->id }}" @selected($selectedClassId == $classOption->id)>{{ $classOption->name }}</option>
                                @endforeach
                            </select>
                        </form>

                        <form method="POST" action="{{ route('school.grades.class-setup') }}">
                            @csrf
                            <input type="hidden" name="school_class_id" value="{{ $selectedClassId }}">
                            <table class="w-full text-sm text-left">
                                <thead class="bg-blue-100">
                                    <tr class="text-gray-700">
                                        <th class="py-2 px-3 w-10">
                                            <input type="checkbox" id="grades-select-all" onchange="document.querySelectorAll('.grade-checkbox').forEach(cb => cb.checked = this.checked)" @disabled(! $selectedClassId)>
                                        </th>
                                        <th class="py-2 px-3">Grade</th>
                                        <th class="py-2 px-3">Grade Range</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach (\App\Models\Grade::STANDARD_GRADES as $name => $band)
                                        @php
                                            $savedGrade = $selectedClassGradeRecords->get($name);
                                            $minValue = old("min_percent.{$name}", $savedGrade ? (float) $savedGrade->min_percent : $band['min']);
                                            $maxValue = old("max_percent.{$name}", $savedGrade ? (float) $savedGrade->max_percent : $band['max']);
                                        @endphp
                                        <tr class="border-t">
                                            <td class="py-2 px-3">
                                                <input type="checkbox" class="grade-checkbox" name="grades[]" value="{{ $name }}" @checked(in_array($name, $selectedClassGrades, true)) @disabled(! $selectedClassId)>
                                            </td>
                                            <td class="py-2 px-3">{{ $name }}</td>
                                            <td class="py-2 px-3">
                                                <div class="flex items-center gap-1">
                                                    <input type="number" step="0.01" min="0" max="100" name="min_percent[{{ $name }}]" value="{{ $minValue }}" class="w-20 border-gray-300 rounded-md shadow-sm text-sm py-1" @disabled(! $selectedClassId)>
                                                    <span>-</span>
                                                    <input type="number" step="0.01" min="0" max="100" name="max_percent[{{ $name }}]" value="{{ $maxValue }}" class="w-20 border-gray-300 rounded-md shadow-sm text-sm py-1" @disabled(! $selectedClassId)>
                                                </div>
                                                @error("min_percent.{$name}")<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                                                @error("max_percent.{$name}")<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <div class="mt-4">
                                @if ($selectedClassId)
                                    <x-primary-button>Save</x-primary-button>
                                @else
                                    <p class="text-sm text-gray-400">Select a class above to configure its grading scale.</p>
                                @endif
                            </div>
                        </form>
                    </div>

                    <div>
                        <table class="w-full text-sm text-left">
                            <thead class="bg-blue-100">
                                <tr class="text-gray-700">
                                    <th class="py-2 px-3">Class</th>
                                    <th class="py-2 px-3">Grade</th>
                                    <th class="py-2 px-3">Grade Point</th>
                                    <th class="py-2 px-3">Grade Range</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($grades as $grade)
                                    <tr class="border-t">
                                        <td class="py-2 px-3">{{ $grade->schoolClass?->name }}</td>
                                        <td class="py-2 px-3">{{ $grade->name }}</td>
                                        <td class="py-2 px-3">{{ rtrim(rtrim(number_format($grade->grade_point, 2), '0'), '.') }}</td>
                                        <td class="py-2 px-3">{{ rtrim(rtrim(number_format($grade->min_percent, 2), '0'), '.') }}-{{ rtrim(rtrim(number_format($grade->max_percent, 2), '0'), '.') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="py-4 text-center text-gray-400">No class grading scales configured yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
