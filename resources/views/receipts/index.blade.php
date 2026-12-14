@php
    $rs = fn ($v) => 'Rs. '.number_format((float) $v, 2);
    $tz = \App\Services\Reports\AdmissionReport::tz();
    $query = array_filter(['month' => $filters['month'] ?? 'all', 'type' => $filters['type'], 'status' => $filters['status'], 'search' => $filters['search']]);
    $select = 'rounded-xl border-0 bg-surface py-2.5 pr-9 pl-3 text-sm font-semibold ring-1 ring-navy-100 focus:ring-2 focus:ring-brand-500';
@endphp

<x-layouts.app title="Receipts · Nexora Tutor">
    <div x-data="{ cancel: null }" @keydown.escape.window="cancel = null">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Receipts</h1>
                <p class="mt-1 text-navy-500">{{ $filters['month'] ? \Carbon\Carbon::createFromFormat('Y-m', $filters['month'])->format('F Y') : 'All months' }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @include('exports._buttons', ['route' => 'receipts.export', 'query' => $query])
            </div>
        </div>

        {{-- Filters --}}
        <form method="GET" class="panel mt-6 flex flex-wrap items-center gap-3 p-3">
            <select name="month" onchange="this.form.submit()" class="{{ $select }}">
                @foreach ($months as $value => $label)
                    <option value="{{ $value }}" @selected($filters['month'] === $value)>{{ $label }}</option>
                @endforeach
                <option value="all" @selected($filters['month'] === null)>All months</option>
            </select>
            <select name="type" onchange="this.form.submit()" class="{{ $select }}">
                <option value="">All types</option>
                @foreach (\App\Http\Controllers\Web\ReceiptController::TYPES as $key => $label)
                    <option value="{{ $key }}" @selected($filters['type'] === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="status" onchange="this.form.submit()" class="{{ $select }}">
                <option value="">Valid + cancelled</option>
                <option value="valid" @selected($filters['status'] === 'valid')>Valid only</option>
                <option value="cancelled" @selected($filters['status'] === 'cancelled')>Cancelled only</option>
            </select>
            <div class="relative min-w-52 flex-1">
                <input name="search" value="{{ $filters['search'] }}" placeholder="Receipt, name or card"
                       class="block w-full rounded-xl border-0 bg-surface py-2.5 pr-3.5 pl-10 text-sm ring-1 ring-navy-100 focus:bg-white focus:ring-2 focus:ring-brand-500">
                <svg class="absolute top-2.5 left-3 h-5 w-5 text-navy-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M21 21l-4.3-4.3M10.5 18a7.5 7.5 0 1 0 0-15 7.5 7.5 0 0 0 0 15z"/></svg>
            </div>
        </form>

        {{-- Totals --}}
        <div class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-5">
            <div class="hero col-span-2 rounded-3xl p-5 text-white shadow-lg shadow-navy-900/20 lg:col-span-2">
                <div class="text-xs font-medium text-white/60">Total received</div>
                <div class="mt-1 text-3xl font-bold tracking-tight">{{ $rs($total) }}</div>
                <div class="mt-1 text-xs text-white/60">{{ $count }} valid {{ Str::plural('receipt', $count) }}@if ($cancelledCount) · {{ $cancelledCount }} cancelled (not counted)@endif</div>
            </div>
            @foreach (\App\Http\Controllers\Web\ReceiptController::TYPES as $key => $label)
                <div class="panel p-5">
                    <div class="text-xs font-medium text-navy-500">{{ $label }}</div>
                    <div class="mt-1 text-xl font-bold tracking-tight">{{ $rs($byType[$key] ?? 0) }}</div>
                </div>
            @endforeach
        </div>

        @if (session('errors') && $errors->has('reason'))
            <div class="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-700 ring-1 ring-red-200">{{ $errors->first('reason') }}</div>
        @endif

        {{-- List --}}
        @if ($receipts->isEmpty())
            <div class="panel mt-6 p-10 text-center"><p class="font-semibold">No receipts</p></div>
        @else
            <div class="panel mt-6 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-navy-50 text-left text-xs font-semibold uppercase tracking-wide text-navy-500">
                            <th class="px-5 py-3">Receipt</th>
                            <th class="px-3 py-3">Date</th>
                            <th class="px-3 py-3">Student</th>
                            <th class="px-3 py-3">For</th>
                            <th class="px-3 py-3 text-right">Amount</th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-navy-50">
                        @foreach ($receipts as $r)
                            <tr @class(['hover:bg-surface', 'bg-red-50/40' => $r->cancelled_at])>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <a href="{{ route('receipts.show', $r->id) }}" @class(['font-mono font-semibold text-brand-700 hover:underline', 'line-through' => $r->cancelled_at])>{{ $r->receipt_no }}</a>
                                    @if ($r->offline_receipt_no) <span class="block font-mono text-[11px] text-navy-500">{{ $r->offline_receipt_no }}</span> @endif
                                </td>
                                <td class="px-3 py-3 whitespace-nowrap text-navy-700">{{ $r->paid_at?->setTimezone($tz)->format('j M, g:i A') }}</td>
                                <td class="px-3 py-3">
                                    @if ($r->student)
                                        <a href="{{ route('students.show', $r->student->id) }}" class="font-medium hover:text-brand-700">{{ $r->student->initial_name }}</a>
                                        <span class="block font-mono text-xs text-navy-500">{{ $r->student->card_number }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3">
                                    <span class="chip bg-navy-50 text-navy-700">{{ \App\Http\Controllers\Web\ReceiptController::typeText($r) }}</span>
                                    <span class="block pt-1 text-xs text-navy-500">{{ $r->items->pluck('description')->join(', ') }}</span>
                                    @if ($r->cancelled_at) <span class="block text-xs font-medium text-red-700">Cancelled: {{ $r->cancel_reason }}</span> @endif
                                </td>
                                <td @class(['px-3 py-3 text-right font-semibold whitespace-nowrap', 'text-navy-500 line-through' => $r->cancelled_at])>{{ $rs($r->total) }}</td>
                                <td class="px-5 py-3 text-right whitespace-nowrap">
                                    @unless ($r->cancelled_at)
                                        <button type="button" @click="cancel = { id: {{ $r->id }}, no: @js($r->receipt_no), name: @js($r->student?->initial_name), total: @js($rs($r->total)) }"
                                                class="rounded-lg px-2.5 py-1 text-xs font-semibold text-red-600 hover:bg-red-50">Cancel</button>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $receipts->links() }}</div>
        @endif

        @include('receipts._cancel')
    </div>
</x-layouts.app>
