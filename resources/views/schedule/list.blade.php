@php
    $time = fn ($t) => \Carbon\Carbon::createFromFormat('H:i', substr((string) $t, 0, 5))->format('g:i A');
    $query = array_filter(['month' => $month, 'class' => $classId]);
@endphp

<x-layouts.app title="Schedule · Nexora Tutor">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Schedule</h1>
            <p class="mt-1 text-navy-500">{{ \Carbon\Carbon::createFromFormat('Y-m', $month)->format('F Y') }} · {{ $days->total() }} class {{ Str::plural('day', $days->total()) }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @include('exports._buttons', ['route' => 'schedule.export', 'query' => $query])
            @include('schedule._tabs', ['view' => 'list'])
        </div>
    </div>

    <form method="GET" class="panel mt-6 flex flex-wrap items-center gap-3 p-3">
        <input type="hidden" name="view" value="list">
        <select name="month" onchange="this.form.submit()" class="rounded-xl border-0 bg-surface py-2.5 pr-9 pl-3 text-sm font-semibold ring-1 ring-navy-100 focus:ring-2 focus:ring-brand-500">
            @foreach ($months as $value => $label)
                <option value="{{ $value }}" @selected($month === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="class" onchange="this.form.submit()" class="rounded-xl border-0 bg-surface py-2.5 pr-9 pl-3 text-sm font-medium ring-1 ring-navy-100 focus:ring-2 focus:ring-brand-500">
            <option value="">All classes</option>
            @foreach ($classes as $c)
                <option value="{{ $c->id }}" @selected($classId === $c->id)>{{ $c->name }}</option>
            @endforeach
        </select>
    </form>

    @if ($days->isEmpty())
        <div class="panel mt-6 p-10 text-center">
            <p class="font-semibold">No class days in this month</p>
        </div>
    @else
        <div class="panel mt-6 overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-navy-50 text-left text-xs font-semibold uppercase tracking-wide text-navy-500">
                        <th class="px-5 py-3">Date</th>
                        <th class="px-3 py-3">Class</th>
                        <th class="px-3 py-3">Time</th>
                        <th class="px-3 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Present</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-navy-50">
                    @foreach ($days as $s)
                        @php
                            $status = \App\Http\Controllers\Web\ScheduleController::statusText($s);
                            $chip = match ($status) {
                                'Completed' => 'bg-emerald-50 text-emerald-700',
                                'Cancelled', 'No attendance' => 'bg-red-50 text-red-700',
                                default => $s->date->toDateString() === $today ? 'bg-brand-50 text-brand-700' : 'bg-navy-50 text-navy-500',
                            };
                        @endphp
                        <tr @class(['hover:bg-surface', 'bg-brand-50/40' => $s->date->toDateString() === $today])>
                            <td class="px-5 py-3 whitespace-nowrap">
                                <a href="{{ route('schedule.index', array_filter(['week' => $s->date->toDateString(), 'class' => $classId])) }}" class="font-semibold hover:text-brand-700">{{ $s->date->format('D, j M') }}</a>
                                @if ($s->date->toDateString() === $today) <span class="ml-1 text-xs font-semibold text-brand-700">Today</span> @endif
                            </td>
                            <td class="px-3 py-3">
                                <span class="font-medium">{{ $s->tutorClass?->name }}</span>
                                <span class="block text-xs text-navy-500">{{ $s->category?->name }}@if ($s->hall) · {{ $s->hall }}@endif @if ($s->is_extra) · Extra @endif</span>
                            </td>
                            <td class="px-3 py-3 whitespace-nowrap text-navy-700">{{ $time($s->start_time) }} – {{ $time($s->end_time) }}</td>
                            <td class="px-3 py-3"><span class="chip {{ $chip }}">{{ $status }}</span></td>
                            <td class="px-5 py-3 text-right font-semibold">{{ $present[$s->id] ?? 0 }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $days->links() }}</div>
    @endif
</x-layouts.app>
