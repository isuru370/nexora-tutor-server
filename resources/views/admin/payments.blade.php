<x-layouts.app title="SMS receipts · Admin">
    <h1 class="text-2xl font-semibold">SMS sender ID receipts</h1>
    <p class="mt-1 text-navy-500">Receipts tutors uploaded for the sender ID fee. Check the amount, date and account number, then approve.</p>

    @if ($errors->any())
        <div class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">{{ $errors->first() }}</div>
    @endif

    <div class="mt-6 space-y-4">
        @forelse ($payments as $p)
            @php $t = $p->tenant; @endphp
            <article @class([
                'grid gap-5 rounded-2xl bg-white p-5 ring-1 lg:grid-cols-[14rem_1fr]',
                'ring-amber-300' => $p->status === 'pending',
                'ring-navy-100' => $p->status !== 'pending',
            ])>
                {{-- Receipt --}}
                <a href="{{ route('admin.payments.receipt', $p->id) }}" target="_blank"
                   class="flex h-56 items-center justify-center overflow-hidden rounded-xl bg-navy-50 ring-1 ring-navy-100 hover:ring-brand-500">
                    @if ($p->isPdf())
                        <span class="text-center text-sm font-semibold text-navy-700">PDF receipt<br><span class="font-normal text-brand-700">Open &rarr;</span></span>
                    @else
                        <img src="{{ route('admin.payments.receipt', $p->id) }}" alt="Receipt" loading="lazy" class="h-full w-full object-contain">
                    @endif
                </a>

                <div class="flex flex-col">
                    <div class="flex flex-wrap items-start gap-2">
                        <div class="flex-1">
                            <a href="{{ route('admin.tutors.show', $p->tenant_id) }}" class="text-lg font-semibold hover:text-brand-700">{{ $t?->name ?? 'Tutor #'.$p->tenant_id }}</a>
                            <div class="text-sm text-navy-500">
                                {{ $t?->owner?->name }}
                                @if ($t?->owner) · {{ \App\Support\Phone::display($t->owner->mobile) }} @endif
                            </div>
                        </div>
                        @php
                            [$label, $class] = match ($p->status) {
                                'approved' => ['Approved', 'bg-emerald-50 text-emerald-700'],
                                'rejected' => ['Not clear', 'bg-red-50 text-red-700'],
                                default => ['To check', 'bg-amber-50 text-amber-700'],
                            };
                        @endphp
                        <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $class }}">{{ $label }}</span>
                    </div>

                    <dl class="mt-3 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                        <div><dt class="inline text-navy-500">Sender ID:</dt> <dd class="inline font-mono font-semibold">{{ $p->sender_name }}</dd></div>
                        <div><dt class="inline text-navy-500">Amount due:</dt> <dd class="inline font-semibold">Rs. {{ number_format((float) $p->amount, 2) }}</dd></div>
                        <div><dt class="inline text-navy-500">Uploaded:</dt> <dd class="inline">{{ $p->created_at?->format('d M Y, h:i A') }} ({{ $p->created_at?->diffForHumans() }})</dd></div>
                        <div><dt class="inline text-navy-500">File:</dt> <dd class="inline">{{ $p->isPdf() ? 'PDF' : 'Photo' }}, {{ number_format($p->receipt_bytes / 1024) }} KB</dd></div>
                        @if ($p->reviewed_at)
                            <div><dt class="inline text-navy-500">Checked:</dt> <dd class="inline">{{ $p->reviewed_at->format('d M Y, h:i A') }}</dd></div>
                        @endif
                        @if ($p->note)
                            <div class="sm:col-span-2"><dt class="inline text-navy-500">Note:</dt> <dd class="inline">{{ $p->note }}</dd></div>
                        @endif
                    </dl>

                    @if ($p->status === 'pending')
                        <form method="POST" action="{{ route('admin.payments.review', $p->id) }}" class="mt-auto flex flex-wrap gap-2 pt-4" x-data="{ note: '' }">
                            @csrf
                            <button name="decision" value="ok"
                                    class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                                Receipt OK, approve sender ID
                            </button>
                            <input name="note" x-model="note" placeholder="Why not clear (the tutor sees this)"
                                   class="min-w-48 flex-1 rounded-xl px-3 py-2 text-sm ring-1 ring-navy-100">
                            <button name="decision" value="unclear" :disabled="note.trim() === ''"
                                    class="rounded-xl px-4 py-2 text-sm font-semibold text-red-600 ring-1 ring-red-200 hover:bg-red-50 disabled:opacity-40">
                                Not clear, ask again
                            </button>
                        </form>
                    @endif
                </div>
            </article>
        @empty
            <p class="rounded-2xl bg-white p-8 text-center text-navy-500 ring-1 ring-navy-100">No receipts yet.</p>
        @endforelse
    </div>
</x-layouts.app>
