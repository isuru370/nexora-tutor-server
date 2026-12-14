{{-- Class summary (one month). $data = Reports::classSummary() --}}
@php $rs = fn ($v) => number_format((float) $v, 2); @endphp
<div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-3xl bg-white p-5 ring-1 ring-navy-100"><div class="text-xs text-navy-500">Students in classes</div><div class="mt-1 text-2xl font-bold">{{ $data['students'] }}</div></div>
    <div class="rounded-3xl bg-white p-5 ring-1 ring-navy-100"><div class="text-xs text-navy-500">Fees expected</div><div class="mt-1 text-2xl font-bold">Rs. {{ $rs($data['expected']) }}</div></div>
    <div class="rounded-3xl bg-white p-5 ring-1 ring-navy-100"><div class="text-xs text-navy-500">Collected</div><div class="mt-1 text-2xl font-bold text-emerald-700">Rs. {{ $rs($data['collected']) }}</div>
        <div class="text-[11px] text-navy-500">{{ $data['expected'] > 0 ? round($data['collected'] / $data['expected'] * 100) : 0 }}% of expected</div></div>
    <div class="rounded-3xl bg-red-50 p-5 ring-1 ring-red-200"><div class="text-xs text-red-700">Still due</div><div class="mt-1 text-2xl font-bold text-red-700">Rs. {{ $rs($data['due']) }}</div></div>
</div>

<div class="mt-4 overflow-x-auto rounded-2xl ring-1 ring-navy-100">
    <table class="w-full bg-white text-sm">
        <thead>
            <tr class="border-b border-navy-50 text-left text-xs font-semibold uppercase tracking-wide text-navy-500">
                <th class="px-4 py-3">Class</th>
                <th class="px-3 py-3 text-center">Students</th>
                <th class="px-3 py-3 text-center">Days</th>
                <th class="px-3 py-3">Attendance</th>
                <th class="px-3 py-3 text-right">Expected</th>
                <th class="px-3 py-3 text-right">Collected</th>
                <th class="px-4 py-3 text-right">Due</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-navy-50">
            @foreach ($data['rows'] as $r)
                <tr class="hover:bg-surface">
                    <td class="px-4 py-2.5">
                        <a href="{{ route('reports.show', ['tab' => 'class', 'month' => request('month'), 'category' => $r['category']->id]) }}" class="font-medium hover:text-brand-700">{{ $r['name'] }}</a>
                        <span class="block text-xs text-navy-500">{{ $r['monthly'] ? 'Monthly' : 'Per class day' }}</span>
                    </td>
                    <td class="px-3 py-2.5 text-center">{{ $r['students'] }}@if ($r['free']) <span class="text-xs text-sky-700">({{ $r['free'] }} free)</span>@endif</td>
                    <td class="px-3 py-2.5 text-center">{{ $r['days'] }}</td>
                    <td class="px-3 py-2.5">
                        @if ($r['days'])
                            <div class="flex items-center gap-2">
                                <span class="h-1.5 w-20 overflow-hidden rounded-full bg-navy-50 print:hidden"><span class="block h-full bg-emerald-500" style="width: {{ $r['percent'] }}%"></span></span>
                                {{ number_format($r['percent'], 1) }}%
                            </div>
                        @else <span class="text-navy-300">-</span> @endif
                    </td>
                    <td class="px-3 py-2.5 text-right">{{ $rs($r['expected']) }}</td>
                    <td class="px-3 py-2.5 text-right font-semibold text-emerald-700">{{ $rs($r['collected']) }}</td>
                    <td @class(['px-4 py-2.5 text-right font-semibold', 'text-red-600' => $r['due'] > 0, 'text-navy-300' => $r['due'] == 0])>{{ $r['due'] > 0 ? $rs($r['due']) : '-' }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="bg-navy-50 font-bold">
                <td class="px-4 py-2">Total</td>
                <td class="px-3 py-2 text-center">{{ $data['students'] }}</td>
                <td colspan="2"></td>
                <td class="px-3 py-2 text-right">{{ $rs($data['expected']) }}</td>
                <td class="px-3 py-2 text-right">{{ $rs($data['collected']) }}</td>
                <td class="px-4 py-2 text-right text-red-600">{{ $rs($data['due']) }}</td>
            </tr>
        </tfoot>
    </table>
</div>
<p class="mt-2 text-[11px] text-navy-500">Expected = the fee of every paying student in the class that month (monthly: not counting months with no attendance when that rule is on; per class: days they came). Collected = payments for that month, whenever paid.</p>
