@php
    $days = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
@endphp

<x-layouts.app title="Classes · Nexora Tutor">
    @include('cards._stock')
    @include('sender._dashboard_card')

    <div class="flex items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold">Your classes</h1>
            <p class="mt-1 text-navy-500">{{ $classes->count() }} {{ Str::plural('class', $classes->count()) }}</p>
        </div>
        <a href="{{ route('classes.create') }}"
           class="inline-flex items-center gap-2 rounded-xl bg-navy-900 px-4 py-2.5 font-semibold text-white hover:bg-navy-700">
            <span class="text-xl leading-none">+</span> New class
        </a>
    </div>

    @if ($classes->isEmpty())
        <div class="mt-10 rounded-2xl bg-white p-10 text-center ring-1 ring-navy-100">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-brand-100 text-2xl">📚</div>
            <h2 class="mt-4 font-semibold">No classes yet</h2>
            <p class="mt-1 text-navy-500">Create your first class with its categories, fees and time table.</p>
            <a href="{{ route('classes.create') }}" class="mt-6 inline-block rounded-xl bg-brand-500 px-5 py-2.5 font-semibold text-white hover:bg-brand-600">
                Create a class
            </a>
        </div>
    @else
        <div class="mt-6 grid gap-4 sm:grid-cols-2">
            @foreach ($classes as $class)
                <a href="{{ route('classes.show', $class->id) }}"
                   class="group rounded-2xl bg-white p-5 ring-1 ring-navy-100 transition hover:-translate-y-0.5 hover:shadow-md hover:ring-brand-300">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-semibold group-hover:text-brand-700">{{ $class->name }}</h2>
                            <p class="text-sm text-navy-500">
                                {{ collect([$class->grade ? 'Grade '.$class->grade->name : null, $class->subject?->name])->filter()->join(' · ') }}
                            </p>
                        </div>
                        @if ($class->next_session_date)
                            <span class="whitespace-nowrap rounded-full bg-brand-50 px-3 py-1 text-xs font-medium text-brand-700">
                                Next {{ \Carbon\Carbon::parse($class->next_session_date)->format('D, j M') }}
                            </span>
                        @endif
                    </div>

                    <div class="mt-4 flex flex-wrap gap-2">
                        @foreach ($class->categories as $category)
                            <span class="rounded-lg bg-navy-50 px-2.5 py-1 text-xs font-medium text-navy-700">
                                {{ $category->name }} ·
                                {{ $category->schedules->sortBy('id')->map(fn ($s) => $days[$s->day_of_week].' '.substr($s->start_time, 0, 5))->join(', ') }}
                            </span>
                        @endforeach
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</x-layouts.app>
