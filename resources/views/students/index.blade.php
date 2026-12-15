<x-layouts.app title="Students · Nexora Tutor">
    @include('cards._stock')

    <x-page-header title="Students" :subtitle="number_format($students->total()).' '.Str::plural('student', $students->total()).($search || $grade ? ' found' : '')">
        @include('exports._buttons', ['route' => 'students.export', 'query' => array_filter(['search' => $search, 'grade' => $grade])])
        <a href="{{ route('students.create') }}" class="btn-dark"><span class="text-xl leading-none">+</span> New student</a>
    </x-page-header>

    <x-filters :reset="route('students.index')">
        <x-search :value="$search" placeholder="Name, card number or parent mobile" />
        <select name="status" onchange="this.form.submit()" class="field">
            <option value="">Active + inactive</option>
            <option value="active" @selected($status === 'active')>Active only</option>
            <option value="inactive" @selected($status === 'inactive')>Inactive ({{ $inactiveCount }})</option>
        </select>
        <select name="grade" onchange="this.form.submit()" class="field">
            <option value="">All grades</option>
            @foreach ($grades as $name)
                <option value="{{ $name }}" @selected($grade === $name)>Grade {{ $name }}</option>
            @endforeach
        </select>
    </x-filters>

    @if ($students->isEmpty())
        <x-empty :title="$search || $grade || $status ? 'No students found' : 'No students yet'" :icon="$search || $grade || $status ? '🔍' : '🎓'">
            {{ $search || $grade || $status ? 'Try another name, card number, grade or status.' : 'Add students here or from the phone app.' }}
        </x-empty>
    @else
        <div class="panel mt-6 overflow-hidden">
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
                            @unless ($student->is_active)
                                <span class="chip bg-amber-50 text-amber-700 ring-1 ring-amber-200" title="{{ $student->inactive_reason === 'no_attendance' ? 'No attendance for 60 days' : 'Switched off' }}">Inactive</span>
                            @endunless
                            <span class="rounded-lg bg-navy-50 px-2.5 py-1 font-mono text-xs font-semibold text-navy-700">{{ $student->card_number }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
        <div class="mt-6">{{ $students->links() }}</div>
    @endif
</x-layouts.app>
