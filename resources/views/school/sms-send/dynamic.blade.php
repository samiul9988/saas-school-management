<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Send Dynamic SMS (By Excel)') }}</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('status'))
                <div class="bg-green-100 text-green-800 px-4 py-2 rounded">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="bg-red-100 text-red-800 px-4 py-2 rounded">{{ $errors->first() }}</div>
            @endif

            <div class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4">
                <p class="text-sm text-gray-500">
                    Upload a .csv, .xls, or .xlsx file with a header row, choose which column holds the phone number, then write
                    the SMS content. Every other column header becomes a merge tag, e.g. a "Name" column becomes @{{name}}.
                </p>

                <form method="POST" action="{{ route('school.sms-send.dynamic.upload') }}" enctype="multipart/form-data" class="flex items-center gap-3">
                    @csrf
                    <input type="file" id="file" name="file" accept=".csv,.xls,.xlsx" required class="block text-sm" onchange="this.form.submit()">
                    @if ($fileName)
                        <span class="text-sm text-gray-500">{{ $fileName }}</span>
                        <form method="POST" action="{{ route('school.sms-send.dynamic.cancel') }}">
                            @csrf
                            <button type="submit" class="text-red-600 hover:underline text-sm">Remove</button>
                        </form>
                    @endif
                </form>

                @if ($headers)
                    <form method="POST" action="{{ route('school.sms-send.dynamic.process') }}" class="space-y-4">
                        @csrf
                        <div>
                            <x-input-label for="phone_column" value="Column with Phone Number" />
                            <select id="phone_column" name="phone_column" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" required>
                                <option value="">Select</option>
                                @foreach ($headers as $header)
                                    @if ($header !== '')
                                        <option value="{{ $header }}" @selected($phoneColumn === $header)>{{ $header }}</option>
                                    @endif
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label for="content" value="SMS Content" />
                            <textarea id="content" name="content" rows="4" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" required>{{ old('content', $content) }}</textarea>
                        </div>
                        <div class="flex justify-end">
                            <x-primary-button>Process</x-primary-button>
                        </div>
                    </form>
                @endif
            </div>

            @if ($preview)
                <form method="POST" action="{{ route('school.sms-send.dynamic.store') }}">
                    @csrf
                    <div class="bg-white shadow-sm sm:rounded-lg overflow-hidden">
                        <table class="w-full text-sm text-left">
                            <thead class="bg-gray-50">
                                <tr class="text-gray-500">
                                    <th class="py-2 px-4"><input type="checkbox" onclick="document.querySelectorAll('.row-cb').forEach(c=>c.checked=this.checked)"></th>
                                    <th class="py-2 px-4">Phone</th>
                                    <th class="py-2 px-4">SMS Content</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($preview as $index => $row)
                                    <tr class="border-t">
                                        <td class="py-2 px-4"><input class="row-cb" type="checkbox" name="rows[]" value="{{ $index }}"></td>
                                        <td class="py-2 px-4">{{ $row['phone'] }}</td>
                                        <td class="py-2 px-4">{{ $row['content'] }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="py-4 px-4 text-center text-gray-400">No rows with a phone number found in that column.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                        <div class="p-4 flex justify-end">
                            <x-primary-button>Send</x-primary-button>
                        </div>
                    </div>
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
