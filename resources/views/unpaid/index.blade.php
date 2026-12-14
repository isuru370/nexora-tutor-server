@php
    $rs = fn ($v) => 'Rs. '.number_format((float) $v, 2);
@endphp

<x-layouts.app title="Admission report · Nexora Tutor">
    <div x-data="{ pay: null }" @keydown.escape.window="pay = null">

        @php
            $q = array_filter(['month' => $month ?? 'all', 'search' => $search ?: null]);
            $tabUrl = fn ($t) => route('unpaid.index', $q + ['tab' => $t]);
        @endphp
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Admission report</h1>
                <p class="mt-1 text-navy-500">{{ $month ? \Carbon\Carbon::createFromFormat('Y-m', $month)->format('F Y') : 'All months' }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('unpaid.export', $q + ['tab' => $tab, 'format' => 'xlsx']) }}" class="btn-light">
                    <svg class="h-5 w-5 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9zM14 3v6h6M8 13l4 4M12 13l-4 4"/></svg>
                    Excel
                </a>
                <a href="{{ route('unpaid.export', $q + ['tab' => $tab, 'format' => 'pdf']) }}" target="_blank" class="btn-light">
                    <svg class="h-5 w-5 text-red-600" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9zM14 3v6h6M9 15h6M9 18h4"/></svg>
                    PDF
                </a>
            </div>
        </div>

        {{-- Filters --}}
        <form method="GET" class="panel mt-6 flex flex-wrap items-center gap-3 p-3">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <select name="month" onchange="this.form.submit()" class="rounded-xl border-0 bg-surface py-2.5 pr-9 pl-3 text-sm font-semibold ring-1 ring-navy-100 focus:ring-2 focus:ring-brand-500">
                @foreach ($months as $value => $label)
                    <option value="{{ $value }}" @selected($month === $value)>{{ $label }}</option>
                @endforeach
                <option value="all" @selected($month === null)>All months</option>
            </select>
            <div class="relative min-w-52 flex-1">
                <input name="search" value="{{ $search }}" placeholder="Name, card or receipt"
                       class="block w-full rounded-xl border-0 bg-surface py-2.5 pr-3.5 pl-10 text-sm ring-1 ring-navy-100 focus:bg-white focus:ring-2 focus:ring-brand-500">
                <svg class="absolute top-2.5 left-3 h-5 w-5 text-navy-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M21 21l-4.3-4.3M10.5 18a7.5 7.5 0 1 0 0-15 7.5 7.5 0 0 0 0 15z"/></svg>
            </div>
        </form>

        {{-- Summary --}}
        <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div class="hero rounded-3xl p-5 text-white shadow-lg shadow-navy-900/20">
                <div class="text-xs font-medium text-white/60">Admission total</div>
                <div class="mt-1 text-3xl font-bold tracking-tight">Rs. {{ number_format($paidTotal, 2) }}</div>
                <div class="mt-1 text-xs text-white/60">{{ $paid->count() }} paid</div>
            </div>
            <div class="panel p-5">
                <div class="text-xs font-medium text-navy-500">Not paid</div>
                <div class="mt-1 text-3xl font-bold tracking-tight text-amber-700">{{ count($rows) }}</div>
                <div class="mt-1 text-xs text-navy-500">{{ $month ? 'joined this month' : 'students' }}</div>
            </div>
            <div class="panel p-5">
                <div class="text-xs font-medium text-navy-500">Still to collect (at least)</div>
                <div class="mt-1 text-3xl font-bold tracking-tight">{{ $rs($total) }}</div>
            </div>
        </div>

        {{-- Tabs --}}
        <div class="mt-6 inline-flex rounded-2xl bg-white p-1 shadow-soft ring-1 ring-navy-100/70">
            <a href="{{ $tabUrl('paid') }}" @class(['rounded-xl px-4 py-2 text-sm font-semibold transition', 'bg-navy-900 text-white' => $tab === 'paid', 'text-navy-500 hover:text-navy-900' => $tab !== 'paid'])>
                Paid <span class="ml-1 opacity-70">{{ $paid->count() }}</span>
            </a>
            <a href="{{ $tabUrl('unpaid') }}" @class(['rounded-xl px-4 py-2 text-sm font-semibold transition', 'bg-navy-900 text-white' => $tab === 'unpaid', 'text-navy-500 hover:text-navy-900' => $tab !== 'unpaid'])>
                Not paid <span class="ml-1 opacity-70">{{ count($rows) }}</span>
            </a>
        </div>

        @error('items')
            <div class="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-700 ring-1 ring-red-200">{{ $message }}</div>
        @enderror

        @if ($tab === 'paid')
            @if ($paid->isEmpty())
                <div class="panel mt-4 p-10 text-center">
                    <p class="font-semibold">No admission paid {{ $month ? 'this month' : 'yet' }}</p>
                </div>
            @else
                <div class="panel mt-4 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-navy-50 text-left text-xs font-semibold uppercase tracking-wide text-navy-500">
                                <th class="px-5 py-3">Date</th>
                                <th class="px-3 py-3">Receipt</th>
                                <th class="px-3 py-3">Student</th>
                                <th class="px-3 py-3">Admission</th>
                                <th class="px-5 py-3 text-right">Amount</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-navy-50">
                            @foreach ($paid as $p)
                                <tr class="hover:bg-surface">
                                    <td class="px-5 py-3 whitespace-nowrap text-navy-700">{{ $p['date']->format('j M, g:i A') }}</td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        <a href="{{ route('receipts.show', $p['receipt_id']) }}" class="font-mono font-semibold text-brand-700 hover:underline">{{ $p['receipt_no'] }}</a>
                                        @if ($p['offline_no']) <span class="block font-mono text-[11px] text-navy-500">{{ $p['offline_no'] }}</span> @endif
                                    </td>
                                    <td class="px-3 py-3">
                                        <a href="{{ route('students.show', $p['student_id']) }}" class="font-medium hover:text-brand-700">{{ $p['student'] }}</a>
                                        <span class="block font-mono text-xs text-navy-500">{{ $p['card'] }}</span>
                                    </td>
                                    <td class="px-3 py-3 text-navy-700">{{ $p['admission'] }}</td>
                                    <td class="px-5 py-3 text-right font-semibold whitespace-nowrap">{{ $rs($p['amount']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="border-t-2 border-navy-100">
                                <td colspan="4" class="px-5 py-3 font-semibold">Total</td>
                                <td class="px-5 py-3 text-right text-base font-bold whitespace-nowrap">{{ $rs($paidTotal) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        @elseif (empty($rows))
            <div class="panel mt-4 p-10 text-center">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-50 text-2xl">🎉</div>
                <p class="mt-4 font-semibold">{{ $search !== '' ? 'No unpaid student found' : ($month ? 'Everyone who joined this month has paid' : 'Everyone has paid') }}</p>
                <p class="mt-1 text-sm text-navy-500">{{ $search !== '' ? 'Try another name or card.' : 'No admission is waiting.' }}</p>
            </div>
        @else
            <ul class="panel mt-4 divide-y divide-navy-50">
                @foreach ($rows as ['student' => $s, 'admissions' => $admissions, 'total' => $min])
                    @php
                        $popup = [
                            'id' => $s->id,
                            'name' => $s->initial_name,
                            'card' => $s->card_number,
                            'admissions' => $admissions->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'amount' => (float) $a->amount])->values(),
                        ];
                    @endphp
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3 sm:px-5">
                        <a href="{{ route('students.show', $s->id) }}" class="flex min-w-0 flex-1 items-center gap-3">
                            @include('students.partials.avatar', ['student' => $s, 'size' => 'h-10 w-10 text-sm'])
                            <span class="min-w-0">
                                <span class="block truncate font-semibold">{{ $s->initial_name }}</span>
                                <span class="text-xs text-navy-500">
                                    <span class="font-mono">{{ $s->card_number }}</span>
                                    @if ($s->grade) · Grade {{ $s->grade->name }} @endif
                                    · joined {{ $s->created_at?->diffForHumans() }}
                                </span>
                            </span>
                        </a>
                        <span class="chip bg-amber-50 text-amber-700">{{ $admissions->count() > 1 ? 'From '.$rs($min) : $rs($min) }}</span>
                        <button type="button" @click="pay = @js($popup)" class="btn-dark !py-2">Pay</button>
                    </li>
                @endforeach
            </ul>
        @endif

        {{-- Pay: choose ONE admission (normal fee or an offer) --}}
        <template x-if="pay">
            <div class="fixed inset-0 z-50 flex items-end justify-center bg-navy-950/50 p-4 backdrop-blur-sm sm:items-center" @click.self="pay = null">
                <form method="POST" :action="'{{ url('students') }}/' + pay.id + '/admissions'" class="panel w-full max-w-md p-6"
                      x-data="{ chosen: pay.admissions.length === 1 ? String(pay.admissions[0].id) : '' }">
                    @csrf
                    <input type="hidden" name="client_uuid" value="{{ \App\Http\Controllers\Web\ReceiptController::newClientUuid() }}">
                    <input type="hidden" name="back" value="unpaid">
                    <input type="hidden" name="admission_ids[]" :value="chosen">

                    <h2 class="text-lg font-semibold">Admission</h2>
                    <p class="text-sm text-navy-500"><span x-text="pay.name"></span> · <span class="font-mono" x-text="pay.card"></span></p>

                    <div class="mt-5 space-y-2">
                        <template x-for="a in pay.admissions" :key="a.id">
                            <button type="button" @click="chosen = String(a.id)"
                                    class="flex w-full items-center justify-between rounded-2xl px-4 py-3 text-left ring-1 transition"
                                    :class="chosen === String(a.id) ? 'bg-brand-50 ring-2 ring-brand-500' : 'bg-white ring-navy-100 hover:ring-brand-300'">
                                <span class="flex items-center gap-3">
                                    <span class="flex h-5 w-5 items-center justify-center rounded-full ring-2" :class="chosen === String(a.id) ? 'ring-brand-600' : 'ring-navy-100'">
                                        <span x-show="chosen === String(a.id)" class="h-2.5 w-2.5 rounded-full bg-brand-600"></span>
                                    </span>
                                    <span class="font-medium" x-text="a.name"></span>
                                </span>
                                <span class="font-semibold" x-text="'Rs. ' + a.amount.toLocaleString('en-LK', { minimumFractionDigits: 2 })"></span>
                            </button>
                        </template>
                    </div>
                    <p class="mt-3 text-xs text-navy-500">Choose one. Admission is paid only once.</p>

                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" @click="pay = null" class="btn-light">Later</button>
                        <button class="btn-primary" :disabled="!chosen" :class="!chosen && 'opacity-50'">Pay &amp; receipt</button>
                    </div>
                </form>
            </div>
        </template>
    </div>
</x-layouts.app>
