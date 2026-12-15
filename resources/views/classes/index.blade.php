@php
    $days = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
    $longDays = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
    $filtered = $f['search'] !== '' || $f['grade'] || $f['subject'] || $f['day'];
@endphp

<x-layouts.app title="Classes · Nexora Tutor">
    <x-page-header title="Your classes" :subtitle="number_format($classes->total()).' '.Str::plural('class', $classes->total()).($filtered ? ' found' : '')">
        @include('exports._buttons', ['route' => 'classes.export'])
        <a href="{{ route('classes.create') }}" class="btn-dark"><span class="text-xl leading-none">+</span> New class</a>
    </x-page-header>

    <x-filters :reset="route('classes.index')">
        <x-search :value="$f['search']" placeholder="Class name" />
        <select name="grade" onchange="this.form.submit()" class="field">
            <option value="">All grades</option>
            @foreach ($grades as $g)
                <option value="{{ $g->id }}" @selected($f['grade'] === $g->id)>Grade {{ $g->name }}</option>
            @endforeach
        </select>
        <select name="subject" onchange="this.form.submit()" class="field">
            <option value="">All subjects</option>
            @foreach ($subjects as $s)
                <option value="{{ $s->id }}" @selected($f['subject'] === $s->id)>{{ $s->name }}</option>
            @endforeach
        </select>
        <select name="day" onchange="this.form.submit()" class="field">
            <option value="">Any day</option>
            @foreach ($longDays as $n => $name)
                <option value="{{ $n }}" @selected($f['day'] === $n)>{{ $name }}</option>
            @endforeach
        </select>
    </x-filters>

    @if ($classes->isEmpty())
        @if ($filtered)
            <x-empty title="No classes found">Try another name, grade, subject or day.</x-empty>
        @else
            <x-empty title="No classes yet" icon="📚">
                Create your first class with its categories, fees and time table.
                <div class="mt-5"><a href="{{ route('classes.create') }}" class="btn-primary">Create a class</a></div>
            </x-empty>
        @endif
    @else
        <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($classes as $class)
                <a href="{{ route('classes.show', $class->id) }}"
                   class="panel group flex flex-col p-5 transition hover:-translate-y-0.5 hover:ring-brand-300">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="truncate text-lg font-semibold text-navy-900 group-hover:text-brand-700">{{ $class->name }}</h2>
                            <p class="text-sm text-navy-500">
                                {{ collect([$class->grade ? 'Grade '.$class->grade->name : null, $class->subject?->name])->filter()->join(' · ') ?: '—' }}
                            </p>
                        </div>
                        <span class="chip shrink-0 bg-navy-50 text-navy-700">👥 {{ $students[$class->id] ?? 0 }}</span>
                    </div>

                    <div class="mt-4 flex flex-wrap gap-2">
                        @foreach ($class->categories as $category)
                            <span class="rounded-lg bg-navy-50 px-2.5 py-1 text-xs font-medium text-navy-700">
                                {{ $category->name }} ·
                                {{ $category->schedules->sortBy('id')->map(fn ($s) => $days[$s->day_of_week].' '.substr($s->start_time, 0, 5))->join(', ') }}
                            </span>
                        @endforeach
                    </div>

                    <div class="mt-auto pt-4">
                        @if ($class->next_session_date)
                            <span class="chip bg-brand-50 text-brand-700">Next class {{ \Carbon\Carbon::parse($class->next_session_date)->format('D, j M') }}</span>
                        @else
                            <span class="chip bg-navy-50 text-navy-500">No class days ahead</span>
                        @endif
                    </div>
                </a>
            @endforeach
        </div>
        <div class="mt-6">{{ $classes->links() }}</div>
    @endif
</x-layouts.app>
