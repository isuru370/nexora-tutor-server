@php
    $rs = fn ($v) => 'Rs. '.number_format((float) $v, 2);
@endphp

<x-layouts.app :title="'Add to class · '.$student->initial_name">
    <a href="{{ route('students.show', $student->id) }}" class="text-sm font-medium text-brand-700 hover:underline">&larr; {{ $student->initial_name }}</a>

    {{-- Student --}}
    <div class="panel mt-4 flex flex-wrap items-center gap-4 p-5">
        @include('students.partials.avatar', ['student' => $student, 'size' => 'h-16 w-16 text-xl'])
        <div class="min-w-0 flex-1">
            <h1 class="truncate text-xl font-bold tracking-tight">{{ $student->initial_name }}</h1>
            <p class="text-sm text-navy-500">
                <span class="font-mono font-semibold">{{ $student->card_number }}</span>
                @if ($student->grade) · Grade {{ $student->grade->name }} @endif
            </p>
        </div>
        <span class="chip bg-brand-50 text-brand-700">{{ $current->count() }} {{ Str::plural('class', $current->count()) }}</span>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-5">

        {{-- Form --}}
        <form method="POST" action="{{ route('enrollments.store', $student->id) }}" class="panel p-6 lg:col-span-3"
              x-data="{
                  classes: @js($options),
                  classId: @js(old('class_id', $preselect) ? (string) old('class_id', $preselect) : ''),
                  categoryId: @js((string) old('class_category_id', '')),
                  feeId: @js((string) old('fee_option_id', '')),
                  free: @js((bool) old('free_card', false)),
                  get klass() { return this.classes.find(c => String(c.id) === this.classId) },
                  get categories() { return this.klass ? this.klass.categories : [] },
                  get category() { return this.categories.find(c => String(c.id) === this.categoryId) },
                  pickClass() {
                      this.categoryId = '';
                      this.feeId = '';
                      const open = this.categories.filter(c => !c.joined);
                      if (open.length === 1) this.pickCategory(open[0]);
                  },
                  pickCategory(c) {
                      if (c.joined) return;
                      this.categoryId = String(c.id);
                      const d = c.fees.find(f => f.default) || c.fees[0];
                      this.feeId = d ? String(d.id) : '';
                  },
                  rs(v) { return 'Rs. ' + Number(v).toLocaleString('en-LK', { minimumFractionDigits: 2 }) },
                  init() { if (this.classId && !this.categoryId) this.pickClass() },
              }">
            @csrf
            <h2 class="text-lg font-semibold">Add to a class</h2>
            <p class="text-sm text-navy-500">One category at a time.</p>

            @if ($errors->any())
                <div class="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-700 ring-1 ring-red-200">{{ $errors->first() }}</div>
            @endif

            @if ($options->isEmpty())
                <div class="mt-6 rounded-2xl bg-surface p-6 text-center">
                    <p class="font-semibold">No classes yet</p>
                    <a href="{{ route('classes.create') }}" class="btn-primary mt-4">Create a class</a>
                </div>
            @else
                {{-- 1. Class --}}
                <div class="mt-6">
                    <p class="text-sm font-semibold text-navy-700"><span class="mr-1 text-brand-700">1</span> Class</p>
                    <select name="class_id" x-model="classId" @change="pickClass()"
                            class="mt-2 block w-full rounded-xl border-0 bg-surface px-3.5 py-3 font-medium ring-1 ring-navy-100 focus:bg-white focus:ring-2 focus:ring-brand-500">
                        <option value="">Choose a class…</option>
                        <template x-for="c in classes" :key="c.id">
                            <option :value="String(c.id)" x-text="c.name" :selected="String(c.id) === classId"></option>
                        </template>
                    </select>
                </div>

                {{-- 2. Category --}}
                <div class="mt-6" x-show="klass" x-cloak>
                    <p class="text-sm font-semibold text-navy-700"><span class="mr-1 text-brand-700">2</span> Category</p>
                    <input type="hidden" name="class_category_id" :value="categoryId">
                    <div class="mt-2 grid gap-2 sm:grid-cols-2">
                        <template x-for="c in categories" :key="c.id">
                            <button type="button" @click="pickCategory(c)" :disabled="c.joined"
                                    class="rounded-2xl p-4 text-left ring-1 transition"
                                    :class="c.joined ? 'cursor-not-allowed bg-surface opacity-60 ring-navy-100'
                                        : (String(c.id) === categoryId ? 'bg-brand-50 ring-2 ring-brand-500' : 'bg-white ring-navy-100 hover:ring-brand-300')">
                                <span class="flex items-center justify-between gap-2">
                                    <span class="font-semibold" x-text="c.name"></span>
                                    <span x-show="c.joined" class="chip bg-emerald-50 text-emerald-700">Joined</span>
                                </span>
                                <span class="mt-1 block text-xs text-navy-500" x-text="(c.fee_type === 'monthly' ? 'Monthly · ' : 'Per class · ') + c.days"></span>
                            </button>
                        </template>
                    </div>
                </div>

                {{-- 3. Free card / fee --}}
                <div class="mt-6" x-show="category" x-cloak>
                    <label class="flex cursor-pointer items-center justify-between gap-4 rounded-2xl bg-surface p-4 ring-1 ring-navy-100">
                        <span>
                            <span class="block font-semibold">Free card</span>
                            <span class="text-sm text-navy-500">No class fee for this student.</span>
                        </span>
                        <input type="hidden" name="free_card" :value="free ? 1 : 0">
                        <button type="button" role="switch" :aria-checked="free" @click="free = !free"
                                class="relative h-7 w-12 shrink-0 rounded-full transition"
                                :class="free ? 'bg-brand-600' : 'bg-navy-100'">
                            <span class="absolute top-0.5 left-0.5 h-6 w-6 rounded-full bg-white shadow transition" :class="free && 'translate-x-5'"></span>
                        </button>
                    </label>

                    <div x-show="!free" class="mt-4">
                        <p class="text-sm font-semibold text-navy-700"><span class="mr-1 text-brand-700">3</span> Fee option</p>
                        <input type="hidden" name="fee_option_id" :value="free ? '' : feeId">
                        <div class="mt-2 space-y-2">
                            <template x-for="f in (category ? category.fees : [])" :key="f.id">
                                <button type="button" @click="feeId = String(f.id)"
                                        class="flex w-full items-center justify-between rounded-2xl px-4 py-3 text-left ring-1 transition"
                                        :class="String(f.id) === feeId ? 'bg-brand-50 ring-2 ring-brand-500' : 'bg-white ring-navy-100 hover:ring-brand-300'">
                                    <span class="flex items-center gap-3">
                                        <span class="flex h-5 w-5 items-center justify-center rounded-full ring-2"
                                              :class="String(f.id) === feeId ? 'ring-brand-600' : 'ring-navy-100'">
                                            <span x-show="String(f.id) === feeId" class="h-2.5 w-2.5 rounded-full bg-brand-600"></span>
                                        </span>
                                        <span class="font-medium" x-text="f.name"></span>
                                    </span>
                                    <span class="font-semibold" x-text="rs(f.amount)"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <button class="btn-primary mt-8 w-full !py-3" :disabled="!category || (!free && !feeId)" :class="(!category || (!free && !feeId)) && 'opacity-50'">
                    Add to class
                </button>
            @endif
        </form>

        {{-- Current classes --}}
        <section class="lg:col-span-2">
            <h2 class="mb-3 text-lg font-semibold">Classes</h2>
            @if ($current->isEmpty())
                <div class="panel p-8 text-center">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-brand-50 text-xl">📚</div>
                    <p class="mt-3 font-semibold">Not in a class yet</p>
                </div>
            @else
                <ul class="space-y-3">
                    @foreach ($current as $e)
                        <li class="panel p-4">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="truncate font-semibold">{{ $e->tutorClass?->name }}</p>
                                    <p class="text-sm text-navy-500">{{ $e->category?->name }}</p>
                                </div>
                                @if ($e->free_card)
                                    <span class="chip bg-emerald-50 text-emerald-700">Free card</span>
                                @elseif ($e->feeOption)
                                    <span class="chip bg-navy-50 text-navy-700">{{ $rs($e->feeOption->amount) }}</span>
                                @endif
                            </div>
                            @if (! $e->free_card && $e->feeOption)
                                <p class="mt-2 text-xs text-navy-500">{{ $e->feeOption->name }} · since {{ $e->created_at?->format('j M Y') }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-layouts.app>
