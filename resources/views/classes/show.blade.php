@php
    $days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
    $today = \App\Models\ClassSession::today();
    $input = 'mt-1 block w-full rounded-xl border-0 bg-surface px-3.5 py-2.5 text-navy-900 ring-1 ring-navy-100 focus:bg-white focus:ring-2 focus:ring-brand-500';
    $label = 'block text-sm font-medium text-navy-700';
    $form = session('_form');
    $formId = $form && str_starts_with($form, 'weekly-') ? (int) substr($form, 7) : null;
    // Popup open again after an error
    $weeklyInit = $formId ? [
        'id' => $formId, 'title' => old('_title', 'Weekly time'), 'day' => (string) old('day_of_week'),
        'start' => old('start_time'), 'end' => old('end_time'), 'hall' => old('hall', ''), 'from' => old('from', $today),
    ] : null;
    $time12 = fn ($t) => \Carbon\Carbon::createFromFormat('H:i', substr((string) $t, 0, 5))->format('g:i A');
@endphp

<x-layouts.app :title="$class->name.' · Nexora Tutor'">
<div x-data="{ weekly: @js($weeklyInit) }" @keydown.escape.window="weekly = null">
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

                @php $first = $category->firstSchedule(); @endphp
                @if ($first)
                    <p class="mt-3 text-sm text-navy-500">{{ $first->start_month->format('M Y') }} – {{ $first->end_month->format('M Y') }}</p>
                @endif
                <ul class="mt-3 space-y-2">
                    @foreach ($category->schedules->sortBy('id') as $schedule)
                        @php $title = $category->name.' · '.$days[$schedule->day_of_week].' '.$time12($schedule->start_time); @endphp
                        <li class="flex items-center justify-between gap-3 rounded-xl bg-surface px-3 py-2.5 text-sm">
                            <span>
                                <span class="font-semibold">{{ $days[$schedule->day_of_week] }}</span>
                                <span class="text-navy-500">· {{ $time12($schedule->start_time) }} – {{ $time12($schedule->end_time) }}@if ($schedule->hall) · {{ $schedule->hall }}@endif</span>
                            </span>
                            <button type="button" class="rounded-lg px-2.5 py-1 text-xs font-semibold text-brand-700 ring-1 ring-brand-100 hover:bg-brand-50"
                                    @click="weekly = { id: {{ $schedule->id }}, title: @js($title), day: @js((string) $schedule->day_of_week), start: @js(substr($schedule->start_time, 0, 5)), end: @js(substr($schedule->end_time, 0, 5)), hall: @js($schedule->hall ?? ''), from: @js($today) }">
                                Change
                            </button>
                        </li>
                    @endforeach
                </ul>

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

    {{-- Change a weekly time (every week from a day) --}}
    <template x-if="weekly">
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-navy-950/50 p-4 backdrop-blur-sm sm:items-center" @click.self="weekly = null">
            <form method="POST" :action="'{{ url('schedule/weekly') }}/' + weekly.id" class="panel max-h-[90vh] w-full max-w-md overflow-y-auto p-6">
                @csrf
                @method('PUT')
                <input type="hidden" name="_title" :value="weekly.title">
                <h2 class="text-lg font-semibold">Change the weekly time</h2>
                <p class="text-sm text-navy-500" x-text="weekly.title"></p>

                <div class="mt-5 space-y-4">
                    <div>
                        <label class="{{ $label }}">Day</label>
                        <select name="day_of_week" x-model="weekly.day" class="{{ $input }}" required>
                            @foreach ($days as $n => $name)
                                <option value="{{ $n }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="{{ $label }}">Starts</label>
                            <input type="time" name="start_time" x-model="weekly.start" class="{{ $input }}" required>
                        </div>
                        <div>
                            <label class="{{ $label }}">Ends</label>
                            <input type="time" name="end_time" x-model="weekly.end" class="{{ $input }}" required>
                        </div>
                    </div>
                    @if ($formId)
                        @error('start_time') <p class="-mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                        @error('end_time') <p class="-mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                    @endif
                    <div>
                        <label class="{{ $label }}">Hall <span class="font-normal text-navy-500">(optional)</span></label>
                        <input name="hall" x-model="weekly.hall" maxlength="100" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}">From</label>
                        <input type="date" name="from" x-model="weekly.from" min="{{ $today }}" class="{{ $input }}" required>
                        @if ($formId) @error('from') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror @error('date') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror @endif
                    </div>
                </div>

                <div class="mt-5 rounded-2xl bg-brand-50/60 p-4 text-sm text-navy-700 ring-1 ring-brand-100">
                    <p class="font-semibold text-navy-900">What changes</p>
                    <p class="mt-1">Every class day from this date. Days before it stay the same.</p>
                    <p class="mt-2 font-semibold text-navy-900">What stays the same</p>
                    <p class="mt-1">Days with attendance, cancelled days, days you changed one by one and extra days.</p>
                </div>

                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" @click="weekly = null" class="btn-light">Close</button>
                    <button class="btn-primary">Change every week</button>
                </div>
            </form>
        </div>
    </template>
</div>
</x-layouts.app>
