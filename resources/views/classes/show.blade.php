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
    $categoryOptions = $class->categories->map(fn ($cat) => [
        'id' => $cat->id,
        'name' => $cat->name,
        'fees' => $cat->feeOptions->map(fn ($f) => ['id' => $f->id, 'name' => $f->name, 'amount' => (float) $f->amount, 'default' => (bool) $f->is_default])->values(),
    ])->values();
    $time12 = fn ($t) => \Carbon\Carbon::createFromFormat('H:i', substr((string) $t, 0, 5))->format('g:i A');
@endphp

<x-layouts.app :title="$class->name.' · Nexora Tutor'">
<div x-data="{ weekly: @js($weeklyInit) }" @keydown.escape.window="weekly = null">
    <a href="{{ route('classes.index') }}" class="text-sm font-medium text-brand-700 hover:underline">&larr; All classes</a>

    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-navy-900">{{ $class->name }}</h1>
            <p class="mt-1 text-navy-500">
                {{ collect([$class->grade ? 'Grade '.$class->grade->name : null, $class->subject?->name, $class->tutor_percent < 100 ? 'Your share '.rtrim(rtrim(number_format($class->tutor_percent, 2), '0'), '.').'%' : null])->filter()->join(' · ') }}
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
            <section class="panel p-5">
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

    {{-- Students --}}
    <section class="mt-8"
             x-data="{
                 open: false,
                 q: '',
                 results: [],
                 busy: false,
                 student: null,
                 categories: @js($categoryOptions),
                 categoryId: '',
                 feeId: '',
                 free: false,
                 timer: null,
                 get category() { return this.categories.find(c => String(c.id) === this.categoryId) },
                 joined(c) { return this.student && this.student.joined.includes(c.id) },
                 start(categoryId = '') {
                     this.open = true; this.q = ''; this.results = []; this.student = null; this.free = false;
                     this.categoryId = categoryId ? String(categoryId) : ''; this.feeId = '';
                     this.$nextTick(() => this.$refs.search.focus());
                 },
                 search() {
                     clearTimeout(this.timer);
                     this.timer = setTimeout(async () => {
                         if (this.q.trim().length < 2) { this.results = []; return; }
                         this.busy = true;
                         try {
                             const r = await fetch('{{ route('students.find') }}?q=' + encodeURIComponent(this.q.trim()), { headers: { Accept: 'application/json' } });
                             this.results = (await r.json()).data;
                             // A scanned card: pick it at once
                             if (this.results.length === 1 && this.q.trim().startsWith('{')) this.pick(this.results[0]);
                         } finally { this.busy = false; }
                     }, 250);
                 },
                 pick(s) {
                     this.student = s;
                     const open = this.categories.filter(c => !s.joined.includes(c.id));
                     if (this.categoryId && s.joined.includes(Number(this.categoryId))) this.categoryId = '';
                     if (!this.categoryId && open.length === 1) this.categoryId = String(open[0].id);
                     this.pickFee();
                 },
                 pickCategory(c) { if (this.joined(c)) return; this.categoryId = String(c.id); this.pickFee(); },
                 pickFee() {
                     const c = this.category;
                     const d = c ? (c.fees.find(f => f.default) || c.fees[0]) : null;
                     this.feeId = d ? String(d.id) : '';
                 },
                 rs(v) { return 'Rs. ' + Number(v).toLocaleString('en-LK', { minimumFractionDigits: 2 }) },
             }"
             @keydown.escape.window="open = false">
        <div class="flex items-center justify-between gap-3">
            <h2 class="text-lg font-semibold">Students <span class="font-normal text-navy-500">({{ $students->flatten()->count() }})</span></h2>
            <button type="button" @click="start()" class="btn-primary">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M15 19a6 6 0 0 0-12 0M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM19 8v6M22 11h-6"/></svg>
                Add student
            </button>
        </div>

        @if ($errors->any() && old('back') === 'class')
            <div class="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-700 ring-1 ring-red-200">{{ $errors->first() }}</div>
        @endif

        <div class="mt-3 grid gap-4 md:grid-cols-2">
            @foreach ($class->categories as $category)
                @php $list = $students->get($category->id, collect()); @endphp
                <div class="panel p-5">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="font-semibold">{{ $category->name }} <span class="font-normal text-navy-500">· {{ $list->count() }}</span></h3>
                        <button type="button" @click="start({{ $category->id }})" class="rounded-lg px-2.5 py-1 text-xs font-semibold text-brand-700 ring-1 ring-brand-100 hover:bg-brand-50">+ Add</button>
                    </div>
                    @if ($list->isEmpty())
                        <p class="mt-3 text-sm text-navy-500">No students yet.</p>
                    @else
                        <ul class="mt-3 max-h-80 divide-y divide-navy-50 overflow-y-auto">
                            @foreach ($list as $e)
                                <li>
                                    <a href="{{ route('students.show', $e->student->id) }}" class="flex items-center gap-3 rounded-xl px-1 py-2 hover:bg-surface">
                                        @include('students.partials.avatar', ['student' => $e->student, 'size' => 'h-9 w-9 text-sm'])
                                        <span class="min-w-0 flex-1">
                                            <span class="block truncate text-sm font-medium">{{ $e->student->initial_name }}</span>
                                            <span class="font-mono text-xs text-navy-500">{{ $e->student->card_number }}</span>
                                        </span>
                                        @if ($e->free_card)
                                            <span class="chip bg-emerald-50 text-emerald-700">Free</span>
                                        @elseif ($e->feeOption && ! $e->feeOption->is_default)
                                            <span class="chip bg-navy-50 text-navy-700">{{ $e->feeOption->name }}</span>
                                        @endif
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        </div>

        {{-- Popup: find the student, then category + fee --}}
        <div x-show="open" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-end justify-center bg-navy-950/50 p-4 backdrop-blur-sm sm:items-center" @click.self="open = false">
            <form method="POST" :action="student ? '{{ url('students') }}/' + student.id + '/classes' : '#'" class="panel max-h-[90vh] w-full max-w-lg overflow-y-auto p-6">
                @csrf
                <input type="hidden" name="back" value="class">
                <h2 class="text-lg font-semibold">Add a student to {{ $class->name }}</h2>

                {{-- 1. Student --}}
                <div class="mt-5" x-show="!student">
                    <label class="{{ $label }}">Find the student</label>
                    <div class="relative mt-1">
                        <input x-ref="search" x-model="q" @input="search()" autocomplete="off"
                               placeholder="Name, card number or parent's mobile (or scan the card)"
                               class="block w-full rounded-xl border-0 bg-surface py-3 pr-10 pl-3.5 ring-1 ring-navy-100 focus:bg-white focus:ring-2 focus:ring-brand-500">
                        <svg x-show="!busy" class="absolute top-3.5 right-3 h-5 w-5 text-navy-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M21 21l-4.3-4.3M10.5 18a7.5 7.5 0 1 0 0-15 7.5 7.5 0 0 0 0 15z"/></svg>
                        <span x-show="busy" class="absolute top-3.5 right-3 h-5 w-5 animate-spin rounded-full border-2 border-brand-500 border-t-transparent"></span>
                    </div>
                    <ul class="mt-3 space-y-1">
                        <template x-for="s in results" :key="s.id">
                            <li>
                                <button type="button" @click="pick(s)" class="flex w-full items-center gap-3 rounded-xl px-2 py-2 text-left hover:bg-surface">
                                    <template x-if="s.photo"><img :src="s.photo" alt="" class="h-10 w-10 rounded-full object-cover"></template>
                                    <template x-if="!s.photo"><span class="flex h-10 w-10 items-center justify-center rounded-full bg-brand-100 font-semibold text-brand-700" x-text="s.letter"></span></template>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate font-medium" x-text="s.name"></span>
                                        <span class="text-xs text-navy-500"><span class="font-mono" x-text="s.card"></span><span x-show="s.grade" x-text="' · Grade ' + s.grade"></span></span>
                                    </span>
                                    <span x-show="categories.every(c => s.joined.includes(c.id))" class="chip bg-emerald-50 text-emerald-700">In class</span>
                                </button>
                            </li>
                        </template>
                    </ul>
                    <p x-show="q.trim().length >= 2 && !busy && results.length === 0" class="mt-3 text-sm text-navy-500">
                        No student found. <a href="{{ route('students.create') }}" class="font-semibold text-brand-700 hover:underline">Add a new student</a>
                    </p>
                </div>

                <template x-if="student">
                    <div>
                        {{-- Chosen student --}}
                        <div class="mt-5 flex items-center gap-3 rounded-2xl bg-surface p-3">
                            <template x-if="student.photo"><img :src="student.photo" alt="" class="h-11 w-11 rounded-full object-cover"></template>
                            <template x-if="!student.photo"><span class="flex h-11 w-11 items-center justify-center rounded-full bg-brand-100 font-semibold text-brand-700" x-text="student.letter"></span></template>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-semibold" x-text="student.name"></span>
                                <span class="font-mono text-xs text-navy-500" x-text="student.card"></span>
                            </span>
                            <button type="button" @click="student = null; $nextTick(() => $refs.search.focus())" class="text-sm font-semibold text-brand-700 hover:underline">Change</button>
                        </div>

                        {{-- 2. Category --}}
                        <p class="mt-5 text-sm font-semibold text-navy-700">Category</p>
                        <input type="hidden" name="class_category_id" :value="categoryId">
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
                            <template x-for="c in categories" :key="c.id">
                                <button type="button" @click="pickCategory(c)" :disabled="joined(c)"
                                        class="flex items-center justify-between gap-2 rounded-2xl px-4 py-3 text-left ring-1 transition"
                                        :class="joined(c) ? 'cursor-not-allowed bg-surface opacity-60 ring-navy-100'
                                            : (String(c.id) === categoryId ? 'bg-brand-50 ring-2 ring-brand-500' : 'bg-white ring-navy-100 hover:ring-brand-300')">
                                    <span class="font-semibold" x-text="c.name"></span>
                                    <span x-show="joined(c)" class="chip bg-emerald-50 text-emerald-700">Joined</span>
                                </button>
                            </template>
                        </div>

                        {{-- 3. Free card / fee --}}
                        <div x-show="category">
                            <div class="mt-4 flex items-center justify-between gap-4 rounded-2xl bg-surface p-4 ring-1 ring-navy-100">
                                <span>
                                    <span class="block font-semibold">Free card</span>
                                    <span class="text-sm text-navy-500">No class fee.</span>
                                </span>
                                <input type="hidden" name="free_card" :value="free ? 1 : 0">
                                <button type="button" role="switch" :aria-checked="free" @click="free = !free"
                                        class="relative h-7 w-12 shrink-0 rounded-full transition" :class="free ? 'bg-brand-600' : 'bg-navy-100'">
                                    <span class="absolute top-0.5 left-0.5 h-6 w-6 rounded-full bg-white shadow transition" :class="free && 'translate-x-5'"></span>
                                </button>
                            </div>

                            <div x-show="!free" class="mt-4">
                                <p class="text-sm font-semibold text-navy-700">Fee option</p>
                                <input type="hidden" name="fee_option_id" :value="free ? '' : feeId">
                                <div class="mt-2 space-y-2">
                                    <template x-for="f in (category ? category.fees : [])" :key="f.id">
                                        <button type="button" @click="feeId = String(f.id)"
                                                class="flex w-full items-center justify-between rounded-2xl px-4 py-3 text-left ring-1 transition"
                                                :class="String(f.id) === feeId ? 'bg-brand-50 ring-2 ring-brand-500' : 'bg-white ring-navy-100 hover:ring-brand-300'">
                                            <span class="font-medium" x-text="f.name"></span>
                                            <span class="font-semibold" x-text="rs(f.amount)"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>

                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" @click="open = false" class="btn-light">Close</button>
                    <button class="btn-primary" :disabled="!student || !category || (!free && !feeId)"
                            :class="(!student || !category || (!free && !feeId)) && 'opacity-50'">Add to class</button>
                </div>
            </form>
        </div>
    </section>

    <section class="mt-8">
        <h2 class="text-lg font-semibold">Next class days</h2>
        @if ($upcoming->isEmpty())
            <p class="mt-2 text-navy-500">No more class days.</p>
        @else
            <ul class="mt-3 divide-y divide-navy-100 panel">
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
