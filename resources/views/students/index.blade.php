<x-layouts.app title="Students · Nexora Tutor">
    @include('cards._stock')

    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold">Students</h1>
            <p class="mt-1 text-navy-500">{{ $students->total() }} {{ Str::plural('student', $students->total()) }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @include('exports._buttons', ['route' => 'students.export', 'query' => array_filter(['search' => $search, 'grade' => $grade])])
            <a href="{{ route('students.create') }}" class="btn-dark">
                <span class="text-xl leading-none">+</span> New student
            </a>
        </div>
    </div>

    <form method="GET" class="mt-6 flex flex-wrap gap-2">
        <input name="search" value="{{ $search }}" placeholder="Name, card number or parent mobile"
               class="min-w-0 flex-1 rounded-xl bg-white px-4 py-2.5 ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500">
        <select name="grade" class="rounded-xl bg-white px-3 py-2.5 ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500">
            <option value="">All grades</option>
            @foreach ($grades as $name)
                <option value="{{ $name }}" @selected($grade === $name)>Grade {{ $name }}</option>
            @endforeach
        </select>
        <button class="rounded-xl bg-brand-500 px-4 py-2.5 font-semibold text-white hover:bg-brand-600">Search</button>
    </form>

    @if ($students->isEmpty())
        <div class="mt-8 rounded-2xl bg-white p-10 text-center ring-1 ring-navy-100">
            <h2 class="font-semibold">{{ $search || $grade ? 'No students found' : 'No students yet' }}</h2>
            <p class="mt-1 text-navy-500">Add students here or from the phone app.</p>
        </div>
    @else
        <div class="mt-6 overflow-hidden rounded-2xl bg-white ring-1 ring-navy-100">
            <ul class="divide-y divide-navy-50">
                @foreach ($students as $student)
                    <li>
                        <a href="{{ route('students.show', $student->id) }}" class="flex items-center gap-4 px-5 py-3 hover:bg-navy-50">
                            @include('students.partials.avatar', ['student' => $student, 'size' => 'h-11 w-11'])
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-medium">{{ $student->initial_name }}</p>
                                <p class="truncate text-sm text-navy-500">
                                    {{ collect([$student->grade ? 'Grade '.$student->grade->name : null, \App\Support\Phone::display($student->guardian_mobile)])->filter()->join(' · ') }}
                                </p>
                            </div>
                            <span class="rounded-lg bg-navy-50 px-2.5 py-1 font-mono text-xs font-semibold text-navy-700">{{ $student->card_number }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
        <div class="mt-4">{{ $students->links() }}</div>
    @endif
</x-layouts.app>
