@php
    $days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    $initial = [
        'name' => old('name', ''),
        'grade' => old('grade', ''),
        'subject' => old('subject', $subject ?? ''),
        'tutor_percent' => old('tutor_percent', ''),
        'categories' => old('categories'),
        'errors' => $errors->getMessages(),
        'categoryTypes' => $categoryTypes,
        'thisMonth' => now()->format('Y-m'),
        'endMonth' => now()->addMonths(11)->format('Y-m'),
    ];

    $input = 'w-full rounded-xl px-3.5 py-2.5 ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500';
@endphp

<x-layouts.app title="New class · Nexora Tutor">
    <script>
        // One page for the whole class: details, categories, schedule, fee options.
        function classForm(initial) {
            let uid = 0;
            const option = (name = '', amount = '', isDefault = false) => ({ key: ++uid, name, amount, is_default: isDefault });
            const day = (d = '6', start = '08:00', end = '10:00', hall = '') =>
                ({ key: ++uid, day_of_week: String(d), start_time: start, end_time: end, hall });
            const category = (name = '') => ({
                key: ++uid,
                name,
                fee_type: 'monthly',
                start_month: initial.thisMonth,
                end_month: initial.endMonth,
                schedules: [day()],
                fee_options: [option('Normal', '', true)],
            });

            // After a validation error: rebuild from the old input
            const restore = (old) => Object.values(old).map((c) => ({
                ...category(),
                ...c,
                key: ++uid,
                schedules: Object.values(c.schedules ?? {}).map((d) =>
                    day(d.day_of_week ?? '6', d.start_time ?? '', d.end_time ?? '', d.hall ?? '')),
                fee_options: Object.values(c.fee_options ?? {}).map((o) =>
                    option(o.name ?? '', o.amount ?? '', o.is_default === '1' || o.is_default === true)),
            }));

            return {
                name: initial.name,
                grade: initial.grade,
                subject: initial.subject,
                tutorPercent: initial.tutor_percent,
                categories: initial.categories ? restore(initial.categories) : [category(initial.categoryTypes[0] ?? '')],
                errors: initial.errors,
                // The teacher's own category names from the database.
                // A new name typed below is added to the list when the class is saved.
                suggestions: initial.categoryTypes,

                err(key) { return (this.errors[key] ?? [])[0] ?? ''; },
                addCategory() {
                    const used = this.categories.map((c) => c.name);
                    this.categories.push(category(this.suggestions.find((s) => !used.includes(s)) ?? ''));
                },
                removeCategory(i) { this.categories.splice(i, 1); },
                addOption(c) { c.fee_options.push(option()); },
                addDay(c) {
                    const last = c.schedules[c.schedules.length - 1];
                    c.schedules.push(day(last ? (Number(last.day_of_week) % 7) + 1 : 6,
                        last?.start_time ?? '08:00', last?.end_time ?? '10:00', last?.hall ?? ''));
                },
                removeDay(c, k) { c.schedules.splice(k, 1); },
                removeOption(c, j) {
                    const wasDefault = c.fee_options[j].is_default;
                    c.fee_options.splice(j, 1);
                    if (wasDefault && c.fee_options.length) c.fee_options[0].is_default = true;
                },
                setDefault(c, j) { c.fee_options.forEach((o, k) => o.is_default = k === j); },
            };
        }
    </script>

    <a href="{{ route('classes.index') }}" class="text-sm font-medium text-brand-700 hover:underline">&larr; All classes</a>
    <h1 class="mt-3 text-2xl font-bold tracking-tight text-navy-900">New class</h1>
    <p class="mt-1 text-navy-500">Fill in everything on this page and save once. Class days are made for every week.</p>

    <form method="POST" action="{{ route('classes.store') }}" x-data="classForm(@js($initial))" class="mt-6 space-y-6">
        @csrf

        @if ($errors->any())
            <div class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">
                Please check the fields marked in red.
            </div>
        @endif

        {{-- 1. Class --}}
        <section class="panel p-5 sm:p-6">
            <h2 class="font-semibold">1. Class</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <div class="sm:col-span-3">
                    <label class="block text-sm font-medium">Class name</label>
                    <input name="name" x-model="name" placeholder="Grade 11 Maths" class="mt-1.5 {{ $input }}">
                    <p class="mt-1 text-sm text-red-600" x-text="err('name')"></p>
                </div>
                <div>
                    <label class="block text-sm font-medium">Grade <span class="text-navy-500">(optional)</span></label>
                    <input name="grade" x-model="grade" placeholder="11" class="mt-1.5 {{ $input }}">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-sm font-medium">Subject <span class="text-navy-500">(optional)</span></label>
                    <input name="subject" x-model="subject" placeholder="Mathematics" class="mt-1.5 {{ $input }}">
                </div>
                <div class="sm:col-span-3">
                    <label class="block text-sm font-medium">Your share of the fees <span class="text-navy-500">(optional)</span></label>
                    <div class="mt-1.5 flex items-center gap-2">
                        <input name="tutor_percent" x-model="tutorPercent" type="number" min="1" max="100" step="0.01" placeholder="100" class="w-32 rounded-xl px-3.5 py-2.5 ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500">
                        <span class="text-sm text-navy-500">%</span>
                    </div>
                    <p class="mt-1 text-xs text-navy-500" x-show="tutorPercent && tutorPercent < 100"
                       x-text="'Rs 1,000 fee: you Rs ' + Math.round(1000 * tutorPercent / 100).toLocaleString() + ', institute Rs ' + (1000 - Math.round(1000 * tutorPercent / 100)).toLocaleString()"></p>
                    <p class="mt-1 text-xs text-navy-500" x-show="!tutorPercent || tutorPercent >= 100">For a class at an institute that keeps part of the fees, e.g. 80. Empty = 100% yours.</p>
                    <p class="mt-1 text-sm text-red-600" x-text="err('tutor_percent')"></p>
                </div>
            </div>
        </section>

        {{-- 2. Categories --}}
        <template x-for="(c, i) in categories" :key="c.key">
            <section class="panel p-5 sm:p-6"
                     x-transition:enter="transition duration-200" x-transition:enter-start="opacity-0 -translate-y-2">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-semibold">
                        <span x-text="(i + 2) + '. '"></span><span x-text="c.name || 'Category'"></span>
                    </h2>
                    <button type="button" x-show="categories.length > 1" @click="removeCategory(i)"
                            class="text-sm font-medium text-red-600 hover:underline">Remove</button>
                </div>

                {{-- Name --}}
                <div class="mt-4">
                    <label class="block text-sm font-medium">Category</label>
                    <div class="mt-1.5 flex flex-wrap gap-2">
                        <template x-for="s in suggestions">
                            <button type="button" @click="c.name = s" x-text="s"
                                    :class="c.name === s ? 'bg-brand-500 text-white ring-brand-500' : 'bg-white text-navy-700 ring-navy-100 hover:bg-navy-50'"
                                    class="rounded-full px-3.5 py-1.5 text-sm font-medium ring-1"></button>
                        </template>
                    </div>
                    <input :name="`categories[${i}][name]`" x-model="c.name" placeholder="Or type a new name (it is saved to your list)" class="mt-2 {{ $input }}">
                    <p class="mt-1 text-sm text-red-600" x-text="err(`categories.${i}.name`)"></p>
                </div>

                {{-- Months --}}
                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-sm font-medium">From month</label>
                        <input type="month" :name="`categories[${i}][start_month]`" x-model="c.start_month" placeholder="2027-01" class="mt-1.5 {{ $input }}">
                        <p class="mt-1 text-sm text-red-600" x-text="err(`categories.${i}.start_month`)"></p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium">To month</label>
                        <input type="month" :name="`categories[${i}][end_month]`" x-model="c.end_month" placeholder="2027-12" class="mt-1.5 {{ $input }}">
                        <p class="mt-1 text-sm text-red-600" x-text="err(`categories.${i}.end_month`)"></p>
                    </div>
                </div>

                {{-- Days (one or more a week) --}}
                <div class="mt-5">
                    <label class="block text-sm font-medium">Days and times</label>
                    <p class="text-xs text-navy-500">Add every day this category meets in a week.</p>
                    <div class="mt-2 space-y-2">
                        <template x-for="(d, k) in c.schedules" :key="d.key">
                            <div class="rounded-xl bg-navy-50 p-3">
                                <div class="grid grid-cols-2 gap-2 sm:grid-cols-[1.3fr_1fr_1fr_1.3fr_auto] sm:items-center">
                                    <select :name="`categories[${i}][schedules][${k}][day_of_week]`" x-model="d.day_of_week" class="col-span-2 sm:col-span-1 {{ $input }} bg-white">
                                        @foreach ($days as $value => $dayName)
                                            <option value="{{ $value }}">{{ $dayName }}</option>
                                        @endforeach
                                    </select>
                                    <input type="time" :name="`categories[${i}][schedules][${k}][start_time]`" x-model="d.start_time" class="{{ $input }} bg-white" title="Start time">
                                    <input type="time" :name="`categories[${i}][schedules][${k}][end_time]`" x-model="d.end_time" class="{{ $input }} bg-white" title="End time">
                                    <input :name="`categories[${i}][schedules][${k}][hall]`" x-model="d.hall" placeholder="Hall (optional)" class="{{ $input }} bg-white">
                                    <button type="button" x-show="c.schedules.length > 1" @click="removeDay(c, k)"
                                            class="justify-self-end rounded-lg px-2 py-1 text-xl leading-none text-navy-500 hover:bg-white" title="Remove day">&times;</button>
                                </div>
                                <p class="mt-1 text-sm text-red-600"
                                   x-text="err(`categories.${i}.schedules.${k}.start_time`) || err(`categories.${i}.schedules.${k}.end_time`)"></p>
                            </div>
                        </template>
                    </div>
                    <button type="button" @click="addDay(c)" class="mt-2 text-sm font-medium text-brand-700 hover:underline">+ Add another day</button>
                    <p class="text-sm text-red-600" x-text="err(`categories.${i}.schedules`)"></p>
                </div>

                {{-- Fee type --}}
                <div class="mt-5">
                    <label class="block text-sm font-medium">How students pay</label>
                    <input type="hidden" :name="`categories[${i}][fee_type]`" :value="c.fee_type">
                    <div class="mt-1.5 grid grid-cols-2 gap-2 sm:max-w-md">
                        <button type="button" @click="c.fee_type = 'monthly'"
                                :class="c.fee_type === 'monthly' ? 'bg-navy-900 text-white ring-navy-900' : 'bg-white ring-navy-100 hover:bg-navy-50'"
                                class="rounded-xl px-3 py-2.5 text-left ring-1 transition">
                            <span class="block text-sm font-semibold">Monthly</span>
                            <span class="block text-xs opacity-75">Once a month</span>
                        </button>
                        <button type="button" @click="c.fee_type = 'weekly'"
                                :class="c.fee_type === 'weekly' ? 'bg-navy-900 text-white ring-navy-900' : 'bg-white ring-navy-100 hover:bg-navy-50'"
                                class="rounded-xl px-3 py-2.5 text-left ring-1 transition">
                            <span class="block text-sm font-semibold">Weekly</span>
                            <span class="block text-xs opacity-75">Each day they come</span>
                        </button>
                    </div>
                </div>

                {{-- Fee options --}}
                <div class="mt-5">
                    <label class="block text-sm font-medium">Fee options</label>
                    <p class="text-xs text-navy-500">E.g. Normal 2000, 50% discount 1000, With theory 1800. Pick the default.</p>
                    <div class="mt-2 space-y-2">
                        <template x-for="(o, j) in c.fee_options" :key="o.key">
                            <div>
                                <div class="flex items-center gap-2">
                                    <input type="hidden" :name="`categories[${i}][fee_options][${j}][is_default]`" :value="o.is_default ? 1 : 0">
                                    <button type="button" @click="setDefault(c, j)" title="Default"
                                            :class="o.is_default ? 'bg-brand-500 ring-brand-500' : 'bg-white ring-navy-100'"
                                            class="h-5 w-5 shrink-0 rounded-full ring-2"></button>
                                    <input :name="`categories[${i}][fee_options][${j}][name]`" x-model="o.name" placeholder="Normal"
                                           class="min-w-0 flex-1 {{ $input }}">
                                    <div class="relative w-36 shrink-0">
                                        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-navy-500">Rs.</span>
                                        <input type="number" min="0" step="0.01" :name="`categories[${i}][fee_options][${j}][amount]`"
                                               x-model="o.amount" placeholder="2000"
                                               class="w-full rounded-xl py-2.5 pl-10 pr-3 ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500">
                                    </div>
                                    <button type="button" x-show="c.fee_options.length > 1" @click="removeOption(c, j)"
                                            class="shrink-0 rounded-lg px-2 py-1 text-xl leading-none text-navy-500 hover:bg-navy-50" title="Remove">&times;</button>
                                </div>
                                <p class="mt-1 text-sm text-red-600"
                                   x-text="err(`categories.${i}.fee_options.${j}.name`) || err(`categories.${i}.fee_options.${j}.amount`)"></p>
                            </div>
                        </template>
                    </div>
                    <button type="button" @click="addOption(c)" class="mt-2 text-sm font-medium text-brand-700 hover:underline">+ Add fee option</button>
                </div>
            </section>
        </template>

        <button type="button" @click="addCategory()"
                class="w-full rounded-2xl border-2 border-dashed border-navy-100 px-4 py-4 font-medium text-navy-500 hover:border-brand-300 hover:text-brand-700">
            + Add category (Revision, Paper class ...)
        </button>
        <p class="text-sm text-red-600" x-text="err('categories')"></p>

        <div class="flex justify-end gap-3">
            <a href="{{ route('classes.index') }}" class="rounded-xl px-5 py-3 font-medium text-navy-500 hover:bg-navy-100">Cancel</a>
            <button class="rounded-xl bg-navy-900 px-6 py-3 font-semibold text-white hover:bg-navy-700">Save class</button>
        </div>
    </form>
</x-layouts.app>
