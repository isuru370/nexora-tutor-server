@php
    $time = fn ($t) => \Carbon\Carbon::createFromFormat('H:i', substr((string) $t, 0, 5))->format('g:i A');
    $hm = fn ($t) => substr((string) $t, 0, 5);
    $input = 'mt-1 block w-full rounded-xl border-0 bg-surface px-3.5 py-2.5 text-navy-900 ring-1 ring-navy-100 focus:bg-white focus:ring-2 focus:ring-brand-500';
    $label = 'block text-sm font-medium text-navy-700';

    // Popup to open again after an error: "extra", "edit-12", "cancel-12"
    $form = session('_form');
    $formId = $form && str_contains($form, '-') ? (int) explode('-', $form)[1] : null;
    $query = array_filter(['class' => $classId]);

    // For the "extra day" popup: every category with its usual time
    $categoryOptions = $classes->flatMap(fn ($c) => $c->categories->map(fn ($cat) => [
        'id' => $cat->id,
        'label' => $c->name.' · '.$cat->name,
        'start' => $hm($cat->schedules->first()?->start_time ?? '08:00'),
        'end' => $hm($cat->schedules->first()?->end_time ?? '10:00'),
        'hall' => $cat->schedules->first()?->hall ?? '',
    ]))->values();
@endphp

<x-layouts.app title="Schedule · Nexora Tutor">
    <div
        x-data="{
            extra: {{ $form === 'extra' ? 'true' : 'false' }},
            edit: null,
            cancel: null,
            categories: @js($categoryOptions),
            extraForm: {
                category: @js((string) old('class_category_id', '')),
                date: @js(old('date', $today)),
                start: @js(old('start_time', '')),
                end: @js(old('end_time', '')),
                hall: @js(old('hall', '')),
            },
            pickCategory() {
                const c = this.categories.find(c => String(c.id) === String(this.extraForm.category));
                if (c) { this.extraForm.start = c.start; this.extraForm.end = c.end; this.extraForm.hall = c.hall; }
            },
            init() {
                @if ($form && str_starts_with($form, 'edit-'))
                    this.edit = {
                        id: {{ $formId }}, title: @js(old('_title', 'Change class day')),
                        date: @js(old('date')), start: @js(old('start_time')), end: @js(old('end_time')),
                        hall: @js(old('hall', '')), note: @js(old('note', '')),
                    };
                @elseif ($form && str_starts_with($form, 'cancel-'))
                    this.cancel = { id: {{ $formId }}, title: @js(old('_title', 'Cancel class day')), reason: @js(old('reason', '')) };
                @endif
            },
        }"
        @keydown.escape.window="extra = false; edit = null; cancel = null"
    >
        {{-- Heading --}}
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-navy-900">Schedule</h1>
                <p class="mt-1 text-navy-500">
                    {{ $week->format('j M') }} – {{ $week->copy()->addDays(6)->format('j M Y') }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
            @include('schedule._tabs', ['view' => 'week'])
            <button type="button" @click="extra = true" class="btn-primary">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
                Extra class day
            </button>
            </div>
        </div>

        @if ($form === 'restore' && $errors->any())
            <div class="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-700 ring-1 ring-red-200">{{ $errors->first() }}</div>
        @endif

        {{-- Week + class filter --}}
        <div class="panel mt-6 flex flex-wrap items-center gap-3 p-3">
            <div class="flex items-center gap-1">
                <a href="{{ route('schedule.index', $query + ['week' => $week->copy()->subWeek()->toDateString()]) }}" class="rounded-xl p-2 text-navy-700 hover:bg-navy-50" title="Last week" aria-label="Last week">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path d="M15 18l-6-6 6-6"/></svg>
                </a>
                <a href="{{ route('schedule.index', $query) }}" class="rounded-xl px-3 py-2 text-sm font-semibold text-navy-900 hover:bg-navy-50">This week</a>
                <a href="{{ route('schedule.index', $query + ['week' => $week->copy()->addWeek()->toDateString()]) }}" class="rounded-xl p-2 text-navy-700 hover:bg-navy-50" title="Next week" aria-label="Next week">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path d="M9 18l6-6-6-6"/></svg>
                </a>
            </div>
            <form method="GET" class="ml-auto flex items-center gap-2">
                <input type="hidden" name="week" value="{{ $week->toDateString() }}">
                <select name="class" onchange="this.form.submit()" class="rounded-xl border-0 bg-surface py-2 pr-9 pl-3 text-sm font-medium ring-1 ring-navy-100 focus:ring-2 focus:ring-brand-500">
                    <option value="">All classes</option>
                    @foreach ($classes as $c)
                        <option value="{{ $c->id }}" @selected($classId === $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        {{-- Days --}}
        <div class="mt-6 space-y-6">
            @foreach ($days as $day)
                @php
                    $date = $day->toDateString();
                    $list = $sessions->get($date, collect());
                    $isToday = $date === $today;
                    $past = $date < $today;
                @endphp
                <section>
                    <div class="mb-2 flex items-center gap-3">
                        <div @class([
                            'flex h-12 w-12 flex-col items-center justify-center rounded-2xl leading-none',
                            'bg-gradient-to-br from-brand-500 to-brand-700 text-white shadow-lg shadow-brand-600/25' => $isToday,
                            'bg-white text-navy-900 ring-1 ring-navy-100' => ! $isToday && ! $past,
                            'bg-navy-50 text-navy-500' => $past,
                        ])>
                            <span class="text-[10px] font-semibold uppercase">{{ $day->format('D') }}</span>
                            <span class="text-lg font-bold">{{ $day->format('j') }}</span>
                        </div>
                        <p @class(['font-semibold', 'text-navy-500' => $past])>
                            {{ $isToday ? 'Today' : $day->format('l') }}
                            <span class="font-normal text-navy-500">· {{ $list->count() ? $list->count().' '.Str::plural('class', $list->count()) : 'No classes' }}</span>
                        </p>
                    </div>

                    @if ($list->isNotEmpty())
                        <div class="grid gap-3 sm:grid-cols-2">
                            @foreach ($list as $s)
                                @php
                                    $cancelled = $s->status === \App\Models\ClassSession::CANCELLED;
                                    $editable = $s->isEditable();
                                    $title = trim(($s->tutorClass?->name ?? '').' · '.($s->category?->name ?? ''), ' ·');
                                @endphp
                                <article @class(['panel p-4', 'opacity-60' => $past, 'bg-red-50/40' => $cancelled])>
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <p @class(['truncate font-semibold', 'line-through decoration-red-400' => $cancelled])>{{ $s->tutorClass?->name }}</p>
                                            <p class="text-sm text-navy-500">{{ $s->category?->name }}</p>
                                        </div>
                                        <div class="flex shrink-0 gap-1">
                                            @if ($s->is_extra) <span class="chip bg-violet-50 text-violet-700">Extra</span> @endif
                                            @if ($cancelled) <span class="chip bg-red-50 text-red-700">{{ $s->auto_cancelled ? 'No attendance' : 'Cancelled' }}</span> @endif
                                            @if ($s->status === \App\Models\ClassSession::COMPLETED) <span class="chip bg-emerald-50 text-emerald-700">Completed</span> @endif
                                        </div>
                                    </div>

                                    <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-navy-700">
                                        <span class="inline-flex items-center gap-1.5 font-medium">
                                            <svg class="h-4 w-4 text-navy-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z"/></svg>
                                            {{ $time($s->start_time) }} – {{ $time($s->end_time) }}
                                        </span>
                                        @if ($s->hall)
                                            <span class="inline-flex items-center gap-1.5">
                                                <svg class="h-4 w-4 text-navy-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11zM12 12a2 2 0 1 0 0-4 2 2 0 0 0 0 4z"/></svg>
                                                {{ $s->hall }}
                                            </span>
                                        @endif
                                    </div>
                                    @if ($s->note && ! $s->auto_cancelled)
                                        <p @class(['mt-2 text-sm', 'text-red-700' => $cancelled, 'text-navy-500' => ! $cancelled])>{{ $s->note }}</p>
                                    @endif

                                    @if ($editable)
                                        <div class="mt-4 flex gap-2 border-t border-navy-50 pt-3">
                                            @if ($cancelled)
                                                <form method="POST" action="{{ route('schedule.restore', $s->id) }}">
                                                    @csrf
                                                    <button class="btn-light !py-1.5">Put back on</button>
                                                </form>
                                            @else
                                                <button type="button" class="btn-light !py-1.5"
                                                        @click="edit = { id: {{ $s->id }}, title: @js($title), date: @js($date), start: @js($hm($s->start_time)), end: @js($hm($s->end_time)), hall: @js($s->hall ?? ''), note: @js($s->note ?? '') }">
                                                    Change
                                                </button>
                                                <button type="button" class="rounded-xl px-3 py-1.5 text-sm font-semibold text-red-600 hover:bg-red-50"
                                                        @click="cancel = { id: {{ $s->id }}, title: @js($title.' · '.$day->format('D j M')), reason: '' }">
                                                    Cancel
                                                </button>
                                            @endif
                                            @if ($s->class_schedule_id)
                                                <a href="{{ route('classes.show', $s->tutor_class_id) }}" class="ml-auto self-center text-xs font-semibold text-brand-700 hover:underline" title="Change the time of every week">Every week…</a>
                                            @endif
                                        </div>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                    @endif
                </section>
            @endforeach
        </div>

        {{-- ---------- Popups ---------- --}}

        {{-- Extra day --}}
        <div x-show="extra" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-end justify-center bg-navy-950/50 p-4 backdrop-blur-sm sm:items-center" @click.self="extra = false">
            <form method="POST" action="{{ route('schedule.store', $query) }}" class="panel w-full max-w-md p-6" x-transition>
                @csrf
                <h2 class="text-lg font-semibold">Extra class day</h2>
                <p class="text-sm text-navy-500">A day outside the weekly time table.</p>

                <div class="mt-5 space-y-4">
                    <div>
                        <label class="{{ $label }}">Class</label>
                        <select name="class_category_id" x-model="extraForm.category" @change="pickCategory()" class="{{ $input }}" required>
                            <option value="">Choose…</option>
                            <template x-for="c in categories" :key="c.id">
                                <option :value="c.id" x-text="c.label" :selected="String(c.id) === String(extraForm.category)"></option>
                            </template>
                        </select>
                        @if ($form === 'extra') @error('class_category_id') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror @endif
                    </div>
                    <div>
                        <label class="{{ $label }}">Date</label>
                        <input type="date" name="date" x-model="extraForm.date" min="{{ $today }}" class="{{ $input }}" required>
                        @if ($form === 'extra') @error('date') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror @endif
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="{{ $label }}">Starts</label>
                            <input type="time" name="start_time" x-model="extraForm.start" class="{{ $input }}" required>
                        </div>
                        <div>
                            <label class="{{ $label }}">Ends</label>
                            <input type="time" name="end_time" x-model="extraForm.end" class="{{ $input }}" required>
                        </div>
                    </div>
                    @if ($form === 'extra') @error('end_time') <p class="-mt-2 text-sm text-red-600">{{ $message }}</p> @enderror @endif
                    <div>
                        <label class="{{ $label }}">Hall <span class="font-normal text-navy-500">(optional)</span></label>
                        <input name="hall" x-model="extraForm.hall" maxlength="100" class="{{ $input }}">
                    </div>
                </div>

                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" @click="extra = false" class="btn-light">Close</button>
                    <button class="btn-primary">Add day</button>
                </div>
            </form>
        </div>

        {{-- Change a day --}}
        <template x-if="edit">
            <div class="fixed inset-0 z-50 flex items-end justify-center bg-navy-950/50 p-4 backdrop-blur-sm sm:items-center" @click.self="edit = null">
                <form method="POST" :action="'{{ url('schedule') }}/' + edit.id + '{{ $classId ? '?class='.$classId : '' }}'" class="panel w-full max-w-md p-6">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_title" :value="edit.title">
                    <h2 class="text-lg font-semibold">Change class day</h2>
                    <p class="text-sm text-navy-500" x-text="edit.title"></p>

                    <div class="mt-5 space-y-4">
                        <div>
                            <label class="{{ $label }}">Date</label>
                            <input type="date" name="date" x-model="edit.date" min="{{ $today }}" class="{{ $input }}" required>
                            @if ($form && str_starts_with($form, 'edit-')) @error('date') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror @endif
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="{{ $label }}">Starts</label>
                                <input type="time" name="start_time" x-model="edit.start" class="{{ $input }}" required>
                            </div>
                            <div>
                                <label class="{{ $label }}">Ends</label>
                                <input type="time" name="end_time" x-model="edit.end" class="{{ $input }}" required>
                            </div>
                        </div>
                        @if ($form && str_starts_with($form, 'edit-')) @error('end_time') <p class="-mt-2 text-sm text-red-600">{{ $message }}</p> @enderror @endif
                        <div>
                            <label class="{{ $label }}">Hall <span class="font-normal text-navy-500">(optional)</span></label>
                            <input name="hall" x-model="edit.hall" maxlength="100" class="{{ $input }}">
                        </div>
                        <div>
                            <label class="{{ $label }}">Note <span class="font-normal text-navy-500">(optional)</span></label>
                            <input name="note" x-model="edit.note" maxlength="255" class="{{ $input }}">
                        </div>
                    </div>
                    <p class="mt-4 text-xs text-navy-500">Parents get an SMS when the class day SMS is ON in Settings.</p>

                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" @click="edit = null" class="btn-light">Close</button>
                        <button class="btn-primary">Save</button>
                    </div>
                </form>
            </div>
        </template>

        {{-- Cancel a day --}}
        <template x-if="cancel">
            <div class="fixed inset-0 z-50 flex items-end justify-center bg-navy-950/50 p-4 backdrop-blur-sm sm:items-center" @click.self="cancel = null">
                <form method="POST" :action="'{{ url('schedule') }}/' + cancel.id + '/cancel{{ $classId ? '?class='.$classId : '' }}'" class="panel w-full max-w-md p-6">
                    @csrf
                    <input type="hidden" name="_title" :value="cancel.title">
                    <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-red-50 text-red-600">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg>
                    </div>
                    <h2 class="mt-4 text-lg font-semibold">Cancel this class day?</h2>
                    <p class="text-sm text-navy-500" x-text="cancel.title"></p>

                    <div class="mt-5">
                        <label class="{{ $label }}">Reason <span class="font-normal text-navy-500">(optional, sent to parents)</span></label>
                        <input name="reason" x-model="cancel.reason" maxlength="255" placeholder="Teacher is not well" class="{{ $input }}">
                        @if ($form && str_starts_with($form, 'cancel-')) @error('reason') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror @error('date') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror @endif
                    </div>
                    <p class="mt-3 text-xs text-navy-500">You can put it back on later.</p>

                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" @click="cancel = null" class="btn-light">Keep it</button>
                        <button class="inline-flex items-center justify-center rounded-xl bg-red-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-red-700">Cancel day</button>
                    </div>
                </form>
            </div>
        </template>
    </div>
</x-layouts.app>
