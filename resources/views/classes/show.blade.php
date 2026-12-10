@php
    $days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
@endphp

<x-layouts.app :title="$class->name.' · Nexora Tutor'">
    <a href="{{ route('classes.index') }}" class="text-sm font-medium text-brand-700 hover:underline">&larr; All classes</a>

    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold">{{ $class->name }}</h1>
            <p class="mt-1 text-navy-500">
                {{ collect([$class->grade ? 'Grade '.$class->grade->name : null, $class->subject?->name])->filter()->join(' · ') }}
                · {{ $class->sessions_count }} class days
            </p>
        </div>

        <form method="POST" action="{{ route('classes.destroy', $class->id) }}"
              onsubmit="return confirm('Remove this class? Its class days will be hidden.')">
            @csrf
            @method('DELETE')
            <button class="rounded-xl px-4 py-2 text-sm font-medium text-red-600 ring-1 ring-red-200 hover:bg-red-50">Remove class</button>
        </form>
    </div>

    <div class="mt-6 grid gap-4 md:grid-cols-2">
        @foreach ($class->categories as $category)
            <section class="rounded-2xl bg-white p-5 ring-1 ring-navy-100">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-lg font-semibold">{{ $category->name }}</h2>
                    <span class="rounded-full bg-brand-50 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-brand-700">
                        {{ $category->fee_type === 'monthly' ? 'Monthly fee' : 'Pay per class' }}
                    </span>
                </div>

                @foreach ($category->schedules as $schedule)
                    <dl class="mt-4 space-y-2 text-sm">
                        <div class="flex justify-between"><dt class="text-navy-500">Day</dt><dd class="font-medium">{{ $days[$schedule->day_of_week] }}</dd></div>
                        <div class="flex justify-between"><dt class="text-navy-500">Time</dt><dd class="font-medium">{{ substr($schedule->start_time, 0, 5) }} – {{ substr($schedule->end_time, 0, 5) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-navy-500">Months</dt><dd class="font-medium">{{ $schedule->start_month->format('M Y') }} – {{ $schedule->end_month->format('M Y') }}</dd></div>
                        @if ($schedule->hall)
                            <div class="flex justify-between"><dt class="text-navy-500">Hall</dt><dd class="font-medium">{{ $schedule->hall }}</dd></div>
                        @endif
                    </dl>
                @endforeach

                <h3 class="mt-5 text-xs font-semibold uppercase tracking-wide text-navy-500">Fee options</h3>
                <ul class="mt-2 divide-y divide-navy-50">
                    @foreach ($category->feeOptions as $option)
                        <li class="flex justify-between py-2 text-sm">
                            <span>{{ $option->name }} @if ($option->is_default)<span class="ml-1 text-xs text-brand-700">(default)</span>@endif</span>
                            <span class="font-semibold">Rs. {{ number_format($option->amount, 2) }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>

    <section class="mt-8">
        <h2 class="text-lg font-semibold">Next class days</h2>
        @if ($upcoming->isEmpty())
            <p class="mt-2 text-navy-500">No more class days.</p>
        @else
            <ul class="mt-3 divide-y divide-navy-100 rounded-2xl bg-white ring-1 ring-navy-100">
                @foreach ($upcoming as $session)
                    <li class="flex items-center justify-between px-5 py-3 text-sm">
                        <span class="font-medium">{{ $session->date->format('D, j M Y') }}</span>
                        <span class="text-navy-500">{{ $session->category->name }} · {{ substr($session->start_time, 0, 5) }} – {{ substr($session->end_time, 0, 5) }}@if ($session->hall) · {{ $session->hall }}@endif</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>
