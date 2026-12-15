<x-layouts.app title="Add to class · Nexora Tutor">
    <div class="mx-auto max-w-2xl"
         x-data="{
             classes: @js($options),
             q: '',
             results: [],
             busy: false,
             timer: null,
             student: null,
             classId: '',
             categoryId: '',
             feeId: '',
             free: false,
             get klass() { return this.classes.find(c => String(c.id) === this.classId) },
             get categories() { return this.klass ? this.klass.categories : [] },
             get category() { return this.categories.find(c => String(c.id) === this.categoryId) },
             joined(c) { return this.student && this.student.joined.map(Number).includes(Number(c.id)) },
             get ready() { return this.student && this.category && (this.free || this.feeId) },
             search() {
                 clearTimeout(this.timer);
                 this.timer = setTimeout(async () => {
                     if (this.q.trim().length < 2) { this.results = []; return; }
                     this.busy = true;
                     try {
                         const r = await fetch('{{ route('students.find') }}?q=' + encodeURIComponent(this.q.trim()), { headers: { Accept: 'application/json' } });
                         this.results = (await r.json()).data;
                         if (this.results.length === 1 && this.q.trim().startsWith('{')) this.pick(this.results[0]);
                     } finally { this.busy = false; }
                 }, 250);
             },
             pick(s) {
                 this.student = s;
                 this.free = false;
                 // Only one class of the student's grade: chosen already
                 const same = s.grade_id ? this.classes.filter(c => c.grade_id === s.grade_id) : [];
                 this.classId = same.length === 1 ? String(same[0].id) : '';
                 this.pickClass();
             },
             pickClass() {
                 this.categoryId = ''; this.feeId = '';
                 const open = this.categories.filter(c => !this.joined(c));
                 if (open.length === 1) this.pickCategory(open[0]);
             },
             pickCategory(c) {
                 if (this.joined(c)) return;
                 this.categoryId = String(c.id);
                 const d = c.fees.find(f => f.default) || c.fees[0];
                 this.feeId = d ? String(d.id) : '';
             },
             again() { this.student = null; this.q = ''; this.results = []; this.$nextTick(() => this.$refs.search.focus()); },
             rs(v) { return 'Rs. ' + Number(v).toLocaleString('en-LK', { minimumFractionDigits: 2 }) },
             init() { this.$nextTick(() => this.$refs.search?.focus()) },
         }">

        <h1 class="text-2xl font-bold tracking-tight text-navy-900">Add to class</h1>
        <p class="mt-1 text-navy-500">Find the student, then choose the class.</p>

        @if ($errors->any())
            <div class="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-700 ring-1 ring-red-200">{{ $errors->first() }}</div>
        @endif

        @if ($options->isEmpty())
            <div class="panel mt-6 p-10 text-center">
                <p class="font-semibold">No classes yet</p>
                <a href="{{ route('classes.create') }}" class="btn-primary mt-4">Create a class</a>
            </div>
        @else
        <form method="POST" :action="student ? '{{ url('students') }}/' + student.id + '/classes' : '#'" class="panel mt-6 p-6" @submit="if (!ready) $event.preventDefault()">
            @csrf
            <input type="hidden" name="back" value="quick">

            {{-- 1. Student --}}
            <p class="text-sm font-semibold text-navy-700"><span class="mr-1 text-brand-700">1</span> Student</p>
            <div x-show="!student" class="mt-2">
                <div class="relative">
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
                                <span x-show="s.joined.length" class="chip bg-navy-50 text-navy-700" x-text="s.joined.length + (s.joined.length === 1 ? ' class' : ' classes')"></span>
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
                    <div class="mt-2 flex items-center gap-3 rounded-2xl bg-surface p-3">
                        <template x-if="student.photo"><img :src="student.photo" alt="" class="h-11 w-11 rounded-full object-cover"></template>
                        <template x-if="!student.photo"><span class="flex h-11 w-11 items-center justify-center rounded-full bg-brand-100 font-semibold text-brand-700" x-text="student.letter"></span></template>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-semibold" x-text="student.name"></span>
                            <span class="text-xs text-navy-500"><span class="font-mono" x-text="student.card"></span><span x-show="student.grade" x-text="' · Grade ' + student.grade"></span></span>
                        </span>
                        <button type="button" @click="again()" class="text-sm font-semibold text-brand-700 hover:underline">Change</button>
                    </div>

                    {{-- 2. Class --}}
                    <p class="mt-6 text-sm font-semibold text-navy-700"><span class="mr-1 text-brand-700">2</span> Class</p>
                    <select x-model="classId" @change="pickClass()"
                            class="mt-2 block w-full rounded-xl border-0 bg-surface px-3.5 py-3 font-medium ring-1 ring-navy-100 focus:bg-white focus:ring-2 focus:ring-brand-500">
                        <option value="">Choose a class…</option>
                        <template x-for="c in classes" :key="c.id">
                            <option :value="String(c.id)" x-text="c.name" :selected="String(c.id) === classId"></option>
                        </template>
                    </select>

                    {{-- 3. Category --}}
                    <div x-show="klass">
                        <p class="mt-6 text-sm font-semibold text-navy-700"><span class="mr-1 text-brand-700">3</span> Category</p>
                        <input type="hidden" name="class_category_id" :value="categoryId">
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
                            <template x-for="c in categories" :key="c.id">
                                <button type="button" @click="pickCategory(c)" :disabled="joined(c)"
                                        class="rounded-2xl p-4 text-left ring-1 transition"
                                        :class="joined(c) ? 'cursor-not-allowed bg-surface opacity-60 ring-navy-100'
                                            : (String(c.id) === categoryId ? 'bg-brand-50 ring-2 ring-brand-500' : 'bg-white ring-navy-100 hover:ring-brand-300')">
                                    <span class="flex items-center justify-between gap-2">
                                        <span class="font-semibold" x-text="c.name"></span>
                                        <span x-show="joined(c)" class="chip bg-emerald-50 text-emerald-700">Joined</span>
                                    </span>
                                    <span class="mt-1 block text-xs text-navy-500" x-text="(c.fee_type === 'monthly' ? 'Monthly · ' : 'Per class · ') + c.days"></span>
                                </button>
                            </template>
                        </div>
                    </div>

                    {{-- 4. Free card / fee --}}
                    <div x-show="category">
                        <div class="mt-6 flex items-center justify-between gap-4 rounded-2xl bg-surface p-4 ring-1 ring-navy-100">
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
                            <p class="text-sm font-semibold text-navy-700"><span class="mr-1 text-brand-700">4</span> Fee option</p>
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

            <button class="btn-primary mt-8 w-full !py-3" :disabled="!ready" :class="!ready && 'opacity-50'">Add to class</button>
        </form>
        @endif
    </div>
</x-layouts.app>
