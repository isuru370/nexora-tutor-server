@php
    $rs = fn ($v) => 'Rs. '.number_format((float) $v, 2);
    $tz = \App\Services\Reports\AdmissionReport::tz();
    $query = array_filter(['month' => $month ?? 'all', 'search' => $search]);
    $reasons = ['lost' => ['Lost', '🔍'], 'damaged' => ['Damaged', '💔'], 'stolen' => ['Stolen', '🚨'], 'other' => ['Other', '✏️']];
@endphp

<x-layouts.app title="Admission report · Card replace · Nexora Tutor">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Admission report</h1>
            <p class="mt-1 text-navy-500">{{ $month ? \Carbon\Carbon::createFromFormat('Y-m', $month)->format('F Y') : 'All months' }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @include('exports._buttons', ['route' => 'cards.report.export', 'query' => $query])
            <a href="{{ route('cards.replace') }}" class="btn-dark">Replace a card</a>
        </div>
    </div>

    <form method="GET" class="panel mt-6 flex flex-wrap items-center gap-3 p-3">
        <select name="month" onchange="this.form.submit()" class="rounded-xl border-0 bg-surface py-2.5 pr-9 pl-3 text-sm font-semibold ring-1 ring-navy-100 focus:ring-2 focus:ring-brand-500">
            @foreach ($months as $value => $label)
                <option value="{{ $value }}" @selected($month === $value)>{{ $label }}</option>
            @endforeach
            <option value="all" @selected($month === null)>All months</option>
        </select>
        <div class="relative min-w-52 flex-1">
            <input name="search" value="{{ $search }}" placeholder="Name or card"
                   class="block w-full rounded-xl border-0 bg-surface py-2.5 pr-3.5 pl-10 text-sm ring-1 ring-navy-100 focus:bg-white focus:ring-2 focus:ring-brand-500">
            <svg class="absolute top-2.5 left-3 h-5 w-5 text-navy-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M21 21l-4.3-4.3M10.5 18a7.5 7.5 0 1 0 0-15 7.5 7.5 0 0 0 0 15z"/></svg>
        </div>
    </form>

    {{-- Tabs --}}
    <div class="mt-4">
        @include('unpaid._tabs', ['tab' => 'cards', 'counts' => ['cards' => $count]])
    </div>

    {{-- Totals --}}
    <div class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="hero col-span-2 rounded-3xl p-5 text-white shadow-lg shadow-navy-900/20">
            <div class="text-xs font-medium text-white/60">Money from card replace</div>
            <div class="mt-1 text-3xl font-bold tracking-tight">{{ $rs($total) }}</div>
            <div class="mt-1 text-xs text-white/60">{{ $paid }} paid · {{ $count - $paid }} free</div>
        </div>
        <div class="panel p-5">
            <div class="text-xs font-medium text-navy-500">Cards replaced</div>
            <div class="mt-1 text-3xl font-bold tracking-tight">{{ $count }}</div>
        </div>
        <div class="panel p-5">
            <div class="text-xs font-medium text-navy-500">Why</div>
            <div class="mt-2 flex flex-wrap gap-1.5">
                @foreach ($reasons as $key => [$name, $icon])
                    @if ($byReason->get($key))
                        <span class="chip bg-navy-50 text-navy-700">{{ $icon }} {{ $name }} {{ $byReason->get($key) }}</span>
                    @endif
                @endforeach
                @if ($count === 0) <span class="text-sm text-navy-500">—</span> @endif
            </div>
        </div>
    </div>

    @if ($rows->isEmpty())
        <div class="panel mt-6 p-10 text-center"><p class="font-semibold">No cards replaced {{ $month ? 'this month' : 'yet' }}</p></div>
    @else
        <div class="panel mt-6 overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-navy-50 text-left text-xs font-semibold uppercase tracking-wide text-navy-500">
                        <th class="px-5 py-3">Date</th>
                        <th class="px-3 py-3">Student</th>
                        <th class="px-3 py-3">Card</th>
                        <th class="px-3 py-3">Why</th>
                        <th class="px-3 py-3">Receipt</th>
                        <th class="px-5 py-3 text-right">Fee</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-navy-50">
                    @foreach ($rows as $r)
                        @php $valid = $r->receipt && ! $r->receipt->cancelled_at; @endphp
                        <tr class="hover:bg-surface">
                            <td class="px-5 py-3 whitespace-nowrap text-navy-700">{{ $r->created_at?->setTimezone($tz)->format('j M, g:i A') }}</td>
                            <td class="px-3 py-3">
                                @if ($r->student)
                                    <a href="{{ route('students.show', $r->student->id) }}" class="font-medium hover:text-brand-700">{{ $r->student->initial_name }}</a>
                                @endif
                            </td>
                            <td class="px-3 py-3 font-mono text-xs whitespace-nowrap">
                                <span class="text-navy-500 line-through">{{ $r->old_card }}</span> &rarr; <span class="font-semibold">{{ $r->new_card }}</span>
                            </td>
                            <td class="px-3 py-3">
                                <span class="chip bg-navy-50 text-navy-700">{{ ($reasons[$r->reason][1] ?? '').' '.($reasons[$r->reason][0] ?? ucfirst($r->reason)) }}</span>
                                @if ($r->note) <span class="block pt-1 text-xs text-navy-500">{{ $r->note }}</span> @endif
                            </td>
                            <td class="px-3 py-3 whitespace-nowrap">
                                @if ($r->receipt)
                                    <a href="{{ route('receipts.show', $r->receipt->id) }}" @class(['font-mono font-semibold text-brand-700 hover:underline', 'line-through' => ! $valid])>{{ $r->receipt->receipt_no }}</a>
                                    @unless ($valid) <span class="block text-xs text-red-700">Cancelled</span> @endunless
                                @else
                                    <span class="chip bg-emerald-50 text-emerald-700">Free</span>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-right font-semibold whitespace-nowrap">{{ $valid ? $rs($r->receipt->total) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.app>
