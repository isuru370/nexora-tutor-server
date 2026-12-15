<x-layouts.app title="Class fees · Nexora Tutor">
    <div x-data="{
            methods: @js($methods),
            data: @js($start),
            uuid: @js($clientUuid),
            q: '', results: [], busy: false, saving: false, timer: null, error: null,
            picked: {},          // 'e12:2027-01' or 'e12:s55' -> { enrollment_id, month | session_id, amount, tute }
            method: 'cash', reference: '',
            done: null,          // { html, url, receipt }

            get items() { return Object.values(this.picked) },
            get total() { return this.items.reduce((t, i) => t + i.amount, 0) },
            rs(v) { return 'Rs. ' + Number(v).toLocaleString('en-LK', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },

            async api(url, body = null) {
                const r = await fetch(url, body ? {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify(body),
                } : { headers: { Accept: 'application/json' } });
                const json = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(json.errors ? Object.values(json.errors)[0][0] : (json.message || 'Something went wrong.'));
                return json;
            },
            search() {
                clearTimeout(this.timer);
                this.timer = setTimeout(async () => {
                    const q = this.q.trim();
                    if (q.length < 2) { this.results = []; return; }
                    this.busy = true;
                    try {
                        this.results = (await this.api('{{ route('students.find') }}?q=' + encodeURIComponent(q))).data;
                        if (this.results.length === 1 && q.startsWith('{')) this.open(this.results[0].id);
                    } finally { this.busy = false; }
                }, 250);
            },
            async open(id) {
                this.busy = true; this.error = null; this.done = null; this.picked = {};
                try { this.data = await this.api('{{ url('payments/student') }}/' + id); this.results = []; this.q = ''; }
                catch (e) { this.error = e.message; }
                finally { this.busy = false; }
            },
            again() { this.data = null; this.done = null; this.picked = {}; this.error = null; this.$nextTick(() => this.$refs.search.focus()); },

            key(c, x) { return 'e' + c.enrollment_id + ':' + x },
            isPicked(c, x) { return !!this.picked[this.key(c, x)] },
            toggleMonth(c, m) {
                if (!['due', 'advance', 'no_attendance'].includes(m.status)) return;
                const k = this.key(c, m.month);
                if (this.picked[k]) { delete this.picked[k]; this.picked = { ...this.picked }; return; }
                this.picked = { ...this.picked, [k]: { enrollment_id: c.enrollment_id, month: m.month, amount: c.amount, tute: false } };
            },
            toggleDay(c, d) {
                if (d.status !== 'due') return;
                const k = this.key(c, 's' + d.session_id);
                if (this.picked[k]) { delete this.picked[k]; this.picked = { ...this.picked }; return; }
                this.picked = { ...this.picked, [k]: { enrollment_id: c.enrollment_id, session_id: d.session_id, amount: c.amount } };
            },
            async pay() {
                if (!this.items.length || this.saving) return;
                this.saving = true; this.error = null;
                try {
                    const res = await this.api('{{ route('payments.store') }}', {
                        client_uuid: this.uuid, student_id: this.data.student.id, payment_method: this.method,
                        reference_no: this.method === 'cash' ? null : this.reference,
                        items: this.items.map(({ amount, ...i }) => i),
                    });
                    this.done = res; this.data = res.student; this.picked = {}; this.uuid = res.next_uuid; this.reference = '';
                } catch (e) { this.error = e.message; }
                finally { this.saving = false; }
            },
            async giveTute(c, m) {
                try { this.data = await this.api('{{ url('payments/student') }}/' + this.data.student.id + '/tute', { category_id: c.category_id, month: m.month }); }
                catch (e) { this.error = e.message; }
            },
            chip(c, m) {
                if (this.isPicked(c, m.month)) return 'bg-brand-600 text-white ring-brand-600 shadow-lg shadow-brand-600/25';
                return {
                    paid: 'bg-emerald-50 text-emerald-800 ring-emerald-200',
                    due: 'bg-amber-50 text-amber-900 ring-amber-300 hover:ring-brand-500 cursor-pointer',
                    advance: 'bg-white text-navy-700 ring-navy-100 hover:ring-brand-500 cursor-pointer',
                    no_attendance: 'bg-amber-50 text-amber-700 ring-amber-200 hover:ring-brand-500 cursor-pointer',
                    free: 'bg-navy-50 text-navy-500 ring-navy-100',
                }[m.status];
            },
            statusText(m) { return { paid: 'Paid', due: 'Not paid', advance: 'Early payment', no_attendance: 'No attendance', free: 'Free' }[m.status] },
            init() { if (!this.data) this.$nextTick(() => this.$refs.search?.focus()) },
        }">

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-navy-900">Class fees</h1>
                <p class="mt-1 text-navy-500">Find the student, tick the months, pay.</p>
            </div>
            <a href="{{ route('receipts.index', ['type' => 'class_fee']) }}" class="text-sm font-semibold text-brand-700 hover:underline">Class fee receipts &rarr;</a>
        </div>

        <div x-show="error" x-cloak class="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-700 ring-1 ring-red-200" x-text="error"></div>

        {{-- 1. Find --}}
        <section x-show="!data" class="panel mt-6 p-6">
            <label class="text-sm font-semibold text-navy-700">Student</label>
            <div class="relative mt-2">
                <input x-ref="search" x-model="q" @input="search()" autocomplete="off" placeholder="Name, card number, parent's mobile, or scan the card"
                       class="block w-full rounded-xl border-0 bg-surface py-3 pr-10 pl-3.5 text-lg ring-1 ring-navy-100 focus:bg-white focus:ring-2 focus:ring-brand-500">
                <span x-show="busy" class="absolute top-4 right-3 h-5 w-5 animate-spin rounded-full border-2 border-brand-500 border-t-transparent"></span>
            </div>
            <ul class="mt-3 space-y-1">
                <template x-for="s in results" :key="s.id">
                    <li>
                        <button type="button" @click="open(s.id)" class="flex w-full items-center gap-3 rounded-xl px-2 py-2 text-left hover:bg-surface">
                            <template x-if="s.photo"><img :src="s.photo" alt="" class="h-10 w-10 rounded-full object-cover"></template>
                            <template x-if="!s.photo"><span class="flex h-10 w-10 items-center justify-center rounded-full bg-brand-100 font-semibold text-brand-700" x-text="s.letter"></span></template>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium" x-text="s.name"></span>
                                <span class="text-xs text-navy-500"><span class="font-mono" x-text="s.card"></span><span x-show="s.grade" x-text="' · Grade ' + s.grade"></span></span>
                            </span>
                        </button>
                    </li>
                </template>
            </ul>
        </section>

        <template x-if="data">
            <div class="mt-6 grid gap-6 lg:grid-cols-3">
                <div class="space-y-4 lg:col-span-2">
                    {{-- Student --}}
                    <div class="panel flex items-center gap-4 p-4">
                        <template x-if="data.student.photo"><img :src="data.student.photo" alt="" class="h-14 w-14 rounded-2xl object-cover"></template>
                        <template x-if="!data.student.photo"><span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-100 text-xl font-bold text-brand-700" x-text="data.student.name.replace(/^([A-Za-z]\.\s*)+/, '')[0] || data.student.name[0]"></span></template>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-lg font-bold" x-text="data.student.name"></p>
                            <p class="text-sm text-navy-500"><span class="font-mono font-semibold" x-text="data.student.card"></span><span x-show="data.student.grade" x-text="' · Grade ' + data.student.grade"></span></p>
                        </div>
                        <button type="button" @click="again()" class="btn-light">Another student</button>
                    </div>

                    <template x-if="data.classes.length === 0">
                        <div class="panel p-8 text-center">
                            <p class="font-semibold">Not in a class yet</p>
                            <a :href="'{{ url('students') }}/' + data.student.id + '/classes'" class="btn-primary mt-4">Add to class</a>
                        </div>
                    </template>

                    {{-- Classes --}}
                    <template x-for="c in data.classes" :key="c.enrollment_id">
                        <section class="panel p-5">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p class="font-semibold" x-text="c.class_name + ' · ' + c.category_name"></p>
                                    <p class="text-sm text-navy-500">
                                        <span x-text="c.fee_type === 'monthly' ? 'Monthly' : 'Per class day'"></span>
                                        <span x-show="!c.free_card" x-text="' · ' + (c.fee_option_name || '') + ' ' + rs(c.amount)"></span>
                                        <span x-show="c.last_paid" x-text="' · Last paid: ' + c.last_paid"></span>
                                    </p>
                                </div>
                                <span x-show="c.free_card" class="chip bg-emerald-50 text-emerald-700">Free card</span>
                                <span x-show="!c.free_card && c.due > 0" class="chip bg-amber-50 text-amber-800" x-text="c.due + ' not paid · ' + rs(c.due_total)"></span>
                                <span x-show="!c.free_card && c.due === 0" class="chip bg-emerald-50 text-emerald-700">All paid</span>
                            </div>

                            {{-- Monthly --}}
                            <template x-if="c.fee_type === 'monthly'">
                                <div class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-3">
                                    <template x-for="m in c.months" :key="m.month">
                                        <div class="rounded-2xl p-3 ring-1 transition" :class="chip(c, m)" @click="toggleMonth(c, m)">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="text-sm font-semibold" x-text="m.label"></span>
                                                <svg x-show="isPicked(c, m.month)" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7"/></svg>
                                            </div>
                                            <div class="mt-1 text-xs opacity-80">
                                                <span x-text="isPicked(c, m.month) ? 'Paying now' : statusText(m)"></span>
                                                <span x-show="m.receipt_no" class="font-mono" x-text="' · ' + m.receipt_no"></span>
                                            </div>
                                            <div class="mt-1 text-xs opacity-70" x-text="m.attendance + (m.attendance === 1 ? ' day present' : ' days present')"></div>
                                            {{-- Tute --}}
                                            <template x-if="isPicked(c, m.month)">
                                                <label @click.stop class="mt-2 flex items-center gap-1.5 text-xs font-semibold">
                                                    <input type="checkbox" x-model="picked[key(c, m.month)].tute" class="h-4 w-4 rounded"> Give tute
                                                </label>
                                            </template>
                                            <div x-show="m.status === 'paid'" class="mt-2 text-xs">
                                                <span x-show="m.tute" class="font-semibold">📘 Tute given</span>
                                                <button type="button" x-show="!m.tute" @click.stop="giveTute(c, m)" class="font-semibold underline">Give tute</button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </template>

                            {{-- Per class day --}}
                            <template x-if="c.fee_type !== 'monthly'">
                                <div class="mt-4">
                                    <p x-show="c.days.length === 0" class="text-sm text-navy-500">No class days present yet.</p>
                                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                        <template x-for="d in c.days" :key="d.session_id">
                                            <div class="rounded-2xl p-3 ring-1 transition" @click="toggleDay(c, d)"
                                                 :class="isPicked(c, 's' + d.session_id) ? 'bg-brand-600 text-white ring-brand-600' : (d.status === 'due' ? 'bg-amber-50 text-amber-900 ring-amber-300 hover:ring-brand-500 cursor-pointer' : 'bg-emerald-50 text-emerald-800 ring-emerald-200')">
                                                <div class="text-sm font-semibold" x-text="d.label"></div>
                                                <div class="mt-1 text-xs opacity-80">
                                                    <span x-text="isPicked(c, 's' + d.session_id) ? 'Paying now' : (d.status === 'due' ? 'Not paid' : (d.status === 'free' ? 'Free' : 'Paid'))"></span>
                                                    <span x-show="d.receipt_no" class="font-mono" x-text="' · ' + d.receipt_no"></span>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </section>
                    </template>
                </div>

                {{-- Pay / receipt --}}
                <aside class="lg:col-span-1">
                    <div class="lg:sticky lg:top-24">
                        <template x-if="!done">
                            <div class="panel p-5">
                                <h2 class="font-semibold">Pay now</h2>
                                <ul class="mt-3 space-y-1 text-sm">
                                    <template x-for="i in items" :key="i.enrollment_id + ':' + (i.month || i.session_id)">
                                        <li class="flex justify-between gap-2">
                                            <span class="truncate text-navy-700" x-text="(data.classes.find(c => c.enrollment_id === i.enrollment_id)?.category_name || '') + ' · ' + (i.month || 'day')"></span>
                                            <span class="font-medium" x-text="rs(i.amount)"></span>
                                        </li>
                                    </template>
                                    <li x-show="items.length === 0" class="text-navy-500">Tick the months or days to pay.</li>
                                </ul>

                                <label class="mt-4 block text-sm font-medium text-navy-700">Paid by</label>
                                <select x-model="method" class="mt-1 block w-full rounded-xl border-0 bg-surface py-2.5 pr-9 pl-3 font-medium ring-1 ring-navy-100 focus:ring-2 focus:ring-brand-500">
                                    <template x-for="(label, k) in methods" :key="k"><option :value="k" x-text="label"></option></template>
                                </select>
                                <input x-show="method !== 'cash'" x-model="reference" maxlength="60" placeholder="Reference number (optional)"
                                       class="mt-2 block w-full rounded-xl border-0 bg-surface px-3.5 py-2.5 text-sm ring-1 ring-navy-100 focus:bg-white focus:ring-2 focus:ring-brand-500">

                                <div class="mt-4 flex items-center justify-between rounded-2xl bg-navy-900 px-4 py-3 text-white">
                                    <span class="text-sm text-white/70">Total</span>
                                    <span class="text-xl font-bold" x-text="rs(total)"></span>
                                </div>
                                <button type="button" @click="pay()" class="btn-primary mt-3 w-full !py-3" :disabled="!items.length || saving" :class="(!items.length || saving) && 'opacity-50'">
                                    <span x-text="saving ? 'Saving…' : 'Pay & receipt'"></span>
                                </button>
                            </div>
                        </template>

                        <template x-if="done">
                            <div class="panel p-5">
                                <div class="flex items-center gap-2 font-semibold text-emerald-700">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7"/></svg>
                                    Paid · <span class="font-mono" x-text="done.receipt.receipt_no"></span>
                                </div>
                                <div x-html="done.html"></div>
                                <div class="mt-4 grid grid-cols-2 gap-2 print:hidden">
                                    <button type="button" onclick="window.print()" class="btn-dark">Print</button>
                                    <button type="button" @click="again()" class="btn-primary">Next student</button>
                                </div>
                                <a :href="done.url" class="mt-2 block text-center text-sm font-semibold text-brand-700 hover:underline print:hidden">Open receipt</a>
                            </div>
                        </template>
                    </div>
                </aside>
            </div>
        </template>
    </div>
</x-layouts.app>
