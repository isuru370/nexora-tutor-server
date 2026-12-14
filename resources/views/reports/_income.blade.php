{{-- Monthly income / daily income. $data = Reports::monthlyIncome() or dailyIncome() --}}
@php
    $rs = fn ($v) => 'Rs. '.number_format((float) $v, 2);
    $t = $data['totals'];
@endphp

<div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
    <div class="hero col-span-2 rounded-3xl p-5 text-white print:bg-navy-900">
        <div class="text-xs font-medium text-white/60">Total received</div>
        <div class="mt-1 text-3xl font-bold tracking-tight">{{ $rs($t['total']) }}</div>
        <div class="mt-1 text-xs text-white/60">{{ $t['receipts'] }} {{ Str::plural('receipt', $t['receipts']) }}@if ($data['cancelled']) · {{ $data['cancelled'] }} cancelled (not counted)@endif</div>
    </div>
    @foreach (\App\Services\Reports\Reports::TYPES as $key => $label)
        <div class="rounded-3xl bg-white p-5 ring-1 ring-navy-100">
            <div class="text-xs font-medium text-navy-500">{{ $label }}</div>
            <div class="mt-1 text-xl font-bold tracking-tight">{{ $rs($t[$key]) }}</div>
            <div class="text-[11px] text-navy-500">{{ $t['total'] > 0 ? round($t[$key] / $t['total'] * 100) : 0 }}%</div>
        </div>
    @endforeach
</div>

@isset($data['by_class'])
    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <div class="rounded-3xl bg-white p-5 ring-1 ring-navy-100">
            <h3 class="font-semibold">Class fees by class</h3>
            @php $max = max(1, $data['by_class']->max('total') ?? 1); @endphp
            <ul class="mt-3 space-y-3">
                @forelse ($data['by_class'] as $c)
                    <li>
                        <div class="flex justify-between gap-2 text-sm"><span class="truncate">{{ $c['name'] }} <span class="text-navy-500">· {{ $c['payments'] }}</span></span><span class="font-semibold">{{ $rs($c['total']) }}</span></div>
                        <div class="mt-1 h-1.5 rounded-full bg-navy-50"><div class="h-full rounded-full bg-brand-600" style="width: {{ round($c['total'] / $max * 100) }}%"></div></div>
                    </li>
                @empty
                    <li class="text-sm text-navy-500">No class fees this month.</li>
                @endforelse
            </ul>
        </div>
        <div class="rounded-3xl bg-white p-5 ring-1 ring-navy-100">
            <h3 class="font-semibold">By payment method</h3>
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
                <th class="px-4 py-3 text-right">Total</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-navy-50">
            @foreach ($data['rows'] as $r)
                <tr @class(['text-navy-300' => $r['total'] == 0, 'hover:bg-surface'])>
                    <td class="px-4 py-2 whitespace-nowrap">{{ $r['date']->format('D, j M') }}</td>
                    <td class="px-3 py-2 text-center">{{ $r['receipts'] ?: '-' }}</td>
                    <td class="px-3 py-2 text-right">{{ $r['admission'] ? number_format($r['admission'], 2) : '-' }}</td>
                    <td class="px-3 py-2 text-right">{{ $r['class_fee'] ? number_format($r['class_fee'], 2) : '-' }}</td>
                    <td class="px-3 py-2 text-right">{{ $r['card_replace'] ? number_format($r['card_replace'], 2) : '-' }}</td>
                    <td class="px-4 py-2 text-right font-semibold">
                        <div class="flex items-center justify-end gap-2">
                            @if ($r['total'] > 0)<span class="hidden h-1.5 rounded-full bg-brand-500/60 sm:inline-block print:hidden" style="width: {{ max(4, round($r['total'] / $max * 80)) }}px"></span>@endif
                            {{ $r['total'] ? number_format($r['total'], 2) : '-' }}
                        </div>
                    </td>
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
                <td class="px-4 py-2 text-right">{{ number_format($t['total'], 2) }}</td>
            </tr>
        </tfoot>
    </table>
</div>
