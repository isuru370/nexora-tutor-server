@php
    $reasons = ['lost' => ['Lost', '🔍'], 'damaged' => ['Damaged', '💔'], 'stolen' => ['Stolen', '🚨'], 'other' => ['Other', '✏️']];
    $input = 'block w-full rounded-xl border-0 bg-surface px-3.5 py-3 font-mono text-lg font-semibold uppercase tracking-wide ring-1 ring-navy-100 focus:bg-white focus:ring-2 focus:ring-brand-500';
    $err = fn ($key) => $errors->first($key);
@endphp

<x-layouts.app title="Replace card · Nexora Tutor">
    <h1 class="text-2xl font-bold tracking-tight text-navy-900">Replace card</h1>
    <p class="mt-1 text-navy-500">The old card stops working and the new card goes to the student.</p>

    <div class="mt-6 grid gap-6 lg:grid-cols-5">
        <form method="POST" action="{{ route('cards.replace.store') }}" class="panel p-6 lg:col-span-3"
              x-data="{
                  old: @js(old('old_card', $card)),
                  student: null,
                  notFound: false,
                  busy: false,
                  timer: null,
                  reason: @js(old('reason', '')),
                  picked: @js(array_map('intval', old('admission_ids', []))),
                  fees: @js($fees->map(fn ($f) => ['id' => $f->id, 'amount' => (float) $f->amount])->values()),
                  get total() { return this.fees.filter(f => this.picked.includes(f.id)).reduce((t, f) => t + f.amount, 0) },
                  lookup() {
                      clearTimeout(this.timer);
                      this.student = null; this.notFound = false;
                      this.timer = setTimeout(async () => {
                          const q = this.old.trim();
                          if (!q) return;
                          this.busy = true;
                          try {
                              const r = await fetch('{{ route('students.find') }}?exact=1&q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
                              const data = (await r.json()).data;
                              this.student = data[0] || null;
                              this.notFound = !this.student;
                              if (this.student) { this.old = this.student.card; this.$refs.newCard.focus(); }
                          } finally { this.busy = false; }
                      }, 350);
                  },
                  rs(v) { return 'Rs. ' + Number(v).toLocaleString('en-LK', { minimumFractionDigits: 2 }) },
                  init() { if (this.old) this.lookup(); else this.$nextTick(() => this.$refs.oldCard.focus()) },
              }"
              @keydown.enter="if ($event.target.tagName === 'INPUT' && $event.target.name !== 'note') { $event.preventDefault() }">
            @csrf
            <input type="hidden" name="client_uuid" value="{{ old('client_uuid', $clientUuid) }}">

            {{-- 1. Old card --}}
            <label class="text-sm font-semibold text-navy-700"><span class="mr-1 text-brand-700">1</span> Card the student has now</label>
            <div class="relative mt-2">
                <input x-ref="oldCard" name="old_card" x-model="old" @input="lookup()" autocomplete="off" placeholder="ST001 or scan it" class="{{ $input }}">
                <span x-show="busy" class="absolute top-4 right-3 h-5 w-5 animate-spin rounded-full border-2 border-brand-500 border-t-transparent"></span>
            </div>
            @if ($err('old_card')) <p class="mt-1 text-sm text-red-600">{{ $err('old_card') }}</p> @endif

            <template x-if="student">
                <div class="mt-3 flex items-center gap-3 rounded-2xl bg-emerald-50/70 p-3 ring-1 ring-emerald-200">
                    <template x-if="student.photo"><img :src="student.photo" alt="" class="h-11 w-11 rounded-full object-cover"></template>
                    <template x-if="!student.photo"><span class="flex h-11 w-11 items-center justify-center rounded-full bg-brand-100 font-semibold text-brand-700" x-text="student.letter"></span></template>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate font-semibold" x-text="student.name"></span>
                        <span class="text-xs text-navy-500" x-text="student.grade ? 'Grade ' + student.grade : ''"></span>
                    </span>
                    <svg class="h-6 w-6 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                </div>
            </template>
            <p x-show="notFound" x-cloak class="mt-2 text-sm font-medium text-red-600">No student has this card.</p>

            {{-- 2. New card --}}
            <label class="mt-6 block text-sm font-semibold text-navy-700"><span class="mr-1 text-brand-700">2</span> New card</label>
            <input x-ref="newCard" name="new_card" value="{{ old('new_card') }}" autocomplete="off" placeholder="New card number or scan it" class="mt-2 {{ $input }}">
            @if ($err('new_card')) <p class="mt-1 text-sm text-red-600">{{ $err('new_card') }}</p> @endif

            {{-- 3. Reason --}}
            <p class="mt-6 text-sm font-semibold text-navy-700"><span class="mr-1 text-brand-700">3</span> Why?</p>
            <input type="hidden" name="reason" :value="reason">
            <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                @foreach ($reasons as $key => [$name, $icon])
                    <button type="button" @click="reason = '{{ $key }}'"
                            class="rounded-2xl px-3 py-3 text-center ring-1 transition"
                            :class="reason === '{{ $key }}' ? 'bg-brand-50 ring-2 ring-brand-500' : 'bg-white ring-navy-100 hover:ring-brand-300'">
                        <span class="block text-xl">{{ $icon }}</span>
                        <span class="text-sm font-semibold">{{ $name }}</span>
                    </button>
                @endforeach
            </div>
            @if ($err('reason')) <p class="mt-1 text-sm text-red-600">{{ $err('reason') }}</p> @endif
            <input name="note" value="{{ old('note') }}" maxlength="255" placeholder="Note (optional)"
                   class="mt-3 block w-full rounded-xl border-0 bg-surface px-3.5 py-2.5 ring-1 ring-navy-100 focus:bg-white focus:ring-2 focus:ring-brand-500">

            {{-- 4. Fee --}}
            <p class="mt-6 text-sm font-semibold text-navy-700"><span class="mr-1 text-brand-700">4</span> Card fee</p>
            @if ($fees->isEmpty())
                <p class="mt-2 rounded-2xl bg-surface p-4 text-sm text-navy-500">
                    No card replace fee is set, so this is free.
                    <a href="{{ route('admissions.index') }}" class="font-semibold text-brand-700 hover:underline">Add a fee</a>
                </p>
            @else
                <div class="mt-2 space-y-2">
                    @foreach ($fees as $fee)
                        <label class="flex cursor-pointer items-center justify-between rounded-2xl px-4 py-3 ring-1 transition"
                               :class="picked.includes({{ $fee->id }}) ? 'bg-brand-50 ring-2 ring-brand-500' : 'bg-white ring-navy-100 hover:ring-brand-300'">
                            <span class="flex items-center gap-3">
                                <input type="checkbox" name="admission_ids[]" value="{{ $fee->id }}" x-model.number="picked" class="h-5 w-5 rounded border-navy-100 text-brand-600 focus:ring-brand-500">
                                <span class="font-medium">{{ $fee->name }}</span>
                            </span>
                            <span class="font-semibold">Rs. {{ number_format((float) $fee->amount, 2) }}</span>
                        </label>
                    @endforeach
                </div>
                @if ($err('admission_ids')) <p class="mt-1 text-sm text-red-600">{{ $err('admission_ids') }}</p> @endif
            @endif

            <div class="mt-6 flex items-center justify-between rounded-2xl bg-navy-900 px-5 py-4 text-white">
                <span class="text-sm text-white/70" x-text="total > 0 ? 'Pay now (receipt)' : 'Free (no receipt)'"></span>
                <span class="text-xl font-bold" x-text="total > 0 ? rs(total) : 'Rs. 0.00'"></span>
            </div>

            <button class="btn-primary mt-4 w-full !py-3" :disabled="!student || !reason" :class="(!student || !reason) && 'opacity-50'">Replace card</button>
        </form>

        {{-- Recent --}}
        <aside class="lg:col-span-2">
            @include('cards._stock')

            <h2 class="mb-3 text-lg font-semibold">Recently replaced</h2>
            @if ($recent->isEmpty())
                <p class="panel p-6 text-sm text-navy-500">No cards replaced yet.</p>
            @else
                <ul class="panel divide-y divide-navy-50">
                    @foreach ($recent as $r)
                        <li class="px-4 py-3 text-sm">
                            <div class="flex items-center justify-between gap-2">
                                <span class="truncate font-medium">{{ $r->student?->initial_name }}</span>
                                <span class="chip bg-navy-50 text-navy-700">{{ $reasons[$r->reason][0] ?? $r->reason }}</span>
                            </div>
                            <p class="mt-0.5 font-mono text-xs text-navy-500">
                                <span class="line-through">{{ $r->old_card }}</span> &rarr; <span class="font-semibold text-navy-900">{{ $r->new_card }}</span>
                                · {{ $r->created_at?->format('j M') }}
                            </p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </aside>
    </div>
</x-layouts.app>
