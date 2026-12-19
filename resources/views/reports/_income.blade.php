{{-- Monthly income / daily income. $data = Reports::monthlyIncome() or dailyIncome() --}}
@php
    $rs = fn ($v) => 'Rs. '.number_format((float) $v, 2);
    $t = $data['totals'];
@endphp

{{-- Income - expenses = profit --}}
<div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
    <div class="rounded-3xl bg-gradient-to-br from-emerald-600 to-emerald-800 p-5 text-white print:bg-emerald-700">
        <div class="text-xs font-medium text-white/70">Income</div>
        <div class="mt-1 text-3xl font-bold tracking-tight">{{ $rs($t['total']) }}</div>
        <div class="mt-1 text-xs text-white/70">{{ $t['receipts'] }} {{ Str::plural('receipt', $t['receipts']) }}@if ($data['cancelled']) · {{ $data['cancelled'] }} cancelled (not counted)@endif</div>
    </div>
    <div class="rounded-3xl bg-gradient-to-br from-red-600 to-red-800 p-5 text-white print:bg-red-700">
        <div class="text-xs font-medium text-white/70">Expenses</div>
        <div class="mt-1 text-3xl font-bold tracking-tight">{{ $rs($t['expenses']) }}</div>
        <a href="{{ route('expenses.index') }}" class="mt-1 inline-block text-xs text-white/70 underline print:hidden">Add expenses</a>
    </div>
    <div class="hero rounded-3xl p-5 text-white print:bg-navy-900">
        <div class="text-xs font-medium text-white/60">{{ $t['net'] < 0 ? 'Loss' : 'Profit' }}</div>
        <div @class(['mt-1 text-3xl font-bold tracking-tight', 'text-red-300' => $t['net'] < 0])>{{ $rs($t['net']) }}</div>
        <div class="mt-1 text-xs text-white/60">{{ $t['institute'] > 0 ? 'Your share − expenses' : 'Income − expenses' }}</div>
    </div>
</div>

@if ($t['institute'] > 0)
    {{-- Classes held at an institute: the fee is split --}}
    <div class="mt-3 grid grid-cols-2 gap-3">
        <div class="panel p-4">
            <div class="text-xs font-medium text-navy-500">Your share</div>
            <div class="mt-1 text-lg font-bold tracking-tight text-emerald-700">{{ $rs($t['tutor']) }}</div>
            <div class="text-[11px] text-navy-500">Income − institute share</div>
        </div>
        <div class="panel p-4">
            <div class="text-xs font-medium text-navy-500">Institute share</div>
            <div class="mt-1 text-lg font-bold tracking-tight text-amber-700">{{ $rs($t['institute']) }}</div>
            <div class="text-[11px] text-navy-500">Kept by the institute from class fees</div>
        </div>
    </div>
@endif

<div class="mt-3 grid grid-cols-3 gap-3">
    @foreach (\App\Services\Reports\Reports::TYPES as $key => $label)
        <div class="panel p-4">
            <div class="text-xs font-medium text-navy-500">{{ $label }}</div>
            <div class="mt-1 text-lg font-bold tracking-tight">{{ $rs($t[$key]) }}</div>
            <div class="text-[11px] text-navy-500">{{ $t['total'] > 0 ? round($t[$key] / $t['total'] * 100) : 0 }}% of income</div>
        </div>
    @endforeach
</div>

@isset($data['by_class'])
    <div class="mt-4 grid gap-4 lg:grid-cols-3 print:grid-cols-3">
        <div class="panel p-5">
            <h3 class="font-semibold">Class fees by class</h3>
            @php $max = max(1, $data['by_class']->max('total') ?? 1); @endphp
            <ul class="mt-3 space-y-3">
                @forelse ($data['by_class'] as $c)
                    <li>
                        <div class="flex justify-between gap-2 text-sm"><span class="truncate">{{ $c['name'] }} <span class="text-navy-500">· {{ $c['payments'] }}</span></span><span class="font-semibold">{{ $rs($c['total']) }}</span></div>
                        @if ($c['institute'] > 0)
                            <div class="text-[11px] text-navy-500">You {{ $rs($c['tutor']) }} ({{ rtrim(rtrim(number_format($c['tutor_percent'], 2), '0'), '.') }}%) · Institute {{ $rs($c['institute']) }}</div>
                        @endif
                        <div class="mt-1 h-1.5 rounded-full bg-navy-50"><div class="h-full rounded-full bg-brand-600" style="width: {{ round($c['total'] / $max * 100) }}%"></div></div>
                    </li>
                @empty
                    <li class="text-sm text-navy-500">No class fees this month.</li>
                @endforelse
            </ul>
        </div>
        <div class="panel p-5">
            <h3 class="font-semibold">Expenses by category</h3>
            <ul class="mt-3 divide-y divide-navy-50 text-sm">
                @forelse ($data['by_expense'] as $x)
                    <li class="flex justify-between py-2"><span>{{ $x['name'] }} <span class="text-navy-500">· {{ $x['count'] }}</span></span><span class="font-semibold text-red-700">{{ $rs($x['total']) }}</span></li>
                @empty
                    <li class="py-2 text-navy-500">No expenses this month.</li>
                @endforelse
            </ul>
        </div>
        <div class="panel p-5">
            <h3 class="font-semibold">Income by payment method</h3>
            <ul class="mt-3 divide-y divide-navy-50 text-sm">
                @forelse ($data['by_method'] as $m)
                    <li class="flex justify-between py-2"><span>{{ $m['name'] }} <span class="text-navy-500">· {{ $m['receipts'] }}</span></span><span class="font-semibold">{{ $rs($m['total']) }}</span></li>
                @empty
                    <li class="py-2 text-navy-500">No receipts this month.</li>
                @endforelse
            </ul>
        </div>
    </div>
@endisset

@php $max = max(1, $data['rows']->max('total')); @endphp
<div class="mt-4 overflow-x-auto rounded-2xl ring-1 ring-navy-100">
    <table class="w-full bg-white text-sm">
        <thead>
            <tr class="border-b border-navy-50 text-left text-xs font-semibold uppercase tracking-wide text-navy-500">
                <th class="px-4 py-3">Date</th>
                <th class="px-3 py-3 text-center">Receipts</th>
                <th class="px-3 py-3 text-right">Admission</th>
                <th class="px-3 py-3 text-right">Class fees</th>
                <th class="px-3 py-3 text-right">Card replace</th>
                <th class="px-3 py-3 text-right">Income</th>
                @if ($t['institute'] > 0)<th class="px-3 py-3 text-right">Institute</th>@endif
                <th class="px-3 py-3 text-right">Expenses</th>
                <th class="px-4 py-3 text-right">Profit</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-navy-50">
            @foreach ($data['rows'] as $r)
                <tr @class(['text-navy-300' => $r['total'] == 0 && $r['expenses'] == 0, 'hover:bg-surface'])>
                    <td class="px-4 py-2 whitespace-nowrap">{{ $r['date']->format('D, j M') }}</td>
                    <td class="px-3 py-2 text-center">{{ $r['receipts'] ?: '-' }}</td>
                    <td class="px-3 py-2 text-right">{{ $r['admission'] ? number_format($r['admission'], 2) : '-' }}</td>
                    <td class="px-3 py-2 text-right">{{ $r['class_fee'] ? number_format($r['class_fee'], 2) : '-' }}</td>
                    <td class="px-3 py-2 text-right">{{ $r['card_replace'] ? number_format($r['card_replace'], 2) : '-' }}</td>
                    <td class="px-3 py-2 text-right font-semibold">
                        <div class="flex items-center justify-end gap-2">
                            @if ($r['total'] > 0)<span class="hidden h-1.5 rounded-full bg-brand-500/60 sm:inline-block print:hidden" style="width: {{ max(4, round($r['total'] / $max * 80)) }}px"></span>@endif
                            {{ $r['total'] ? number_format($r['total'], 2) : '-' }}
                        </div>
                    </td>
                    @if ($t['institute'] > 0)<td class="px-3 py-2 text-right text-amber-700">{{ $r['institute'] ? number_format($r['institute'], 2) : '-' }}</td>@endif
                    <td class="px-3 py-2 text-right text-red-700">{{ $r['expenses'] ? number_format($r['expenses'], 2) : '-' }}</td>
                    <td @class(['px-4 py-2 text-right font-semibold', 'text-red-700' => $r['net'] < 0])>{{ $r['net'] ? number_format($r['net'], 2) : '-' }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="bg-navy-50 font-bold">
                <td class="px-4 py-2">Total</td>
                <td class="px-3 py-2 text-center">{{ $t['receipts'] }}</td>
                <td class="px-3 py-2 text-right">{{ number_format($t['admission'], 2) }}</td>
                <td class="px-3 py-2 text-right">{{ number_format($t['class_fee'], 2) }}</td>
                <td class="px-3 py-2 text-right">{{ number_format($t['card_replace'], 2) }}</td>
                <td class="px-3 py-2 text-right">{{ number_format($t['total'], 2) }}</td>
                @if ($t['institute'] > 0)<td class="px-3 py-2 text-right text-amber-700">{{ number_format($t['institute'], 2) }}</td>@endif
                <td class="px-3 py-2 text-right text-red-700">{{ number_format($t['expenses'], 2) }}</td>
                <td @class(['px-4 py-2 text-right', 'text-red-700' => $t['net'] < 0])>{{ number_format($t['net'], 2) }}</td>
            </tr>
        </tfoot>
    </table>
</div>
