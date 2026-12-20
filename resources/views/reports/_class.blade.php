{{-- Monthly class attendance + fee (one category). $data = Reports::classMonth() --}}
@php
    $rs = fn ($v) => number_format((float) $v, 2);
    $status = [
        'paid' => ['Paid', 'text-emerald-700'],
        'part' => ['Partly paid', 'text-amber-700'],
        'unpaid' => ['Unpaid', 'text-red-600'],
        'free' => ['Free card', 'text-sky-700'],
        'no_attendance' => ['No attendance', 'text-navy-500'],
        'no_fee' => ['No fee set', 'text-navy-500'],
    ];
    $c = $data['counts'];
@endphp

<div class="grid grid-cols-2 gap-px overflow-hidden rounded-2xl bg-navy-100 ring-1 ring-navy-100 sm:grid-cols-4 lg:grid-cols-7 print:grid-cols-7">
    @foreach ([
        [$c['paid'] ?? 0, 'Paid', 'text-emerald-700'],
        [$c['part'] ?? 0, 'Partly paid', 'text-amber-700'],
        [$c['unpaid'] ?? 0, 'Unpaid', 'text-red-600'],
        [$c['free'] ?? 0, 'Free card', 'text-sky-700'],
        [$c['no_attendance'] ?? 0, 'No attendance (no fee)', 'text-navy-500'],
        [$data['alerts'], 'Present, not paid', 'text-red-600'],
    ] as [$n, $label, $color])
        <div @class(['px-3 py-3 text-center', 'bg-red-50' => $label === 'Present, not paid', 'bg-white' => $label !== 'Present, not paid'])>
            <div class="text-2xl font-bold {{ $color }}">{{ $n }}</div>
            <div class="text-[11px] text-navy-500">{{ $label }}</div>
        </div>
    @endforeach
    <div class="col-span-2 bg-white px-3 py-3 text-center sm:col-span-1">
        <div class="text-xl font-bold">Rs. {{ $rs($data['collected']) }}</div>
        <div class="text-[11px] text-navy-500">{{ $data['monthly'] ? \Carbon\Carbon::createFromFormat('Y-m', $data['month'])->format('M').' fee collected' : 'Class day fees collected' }}</div>
        @if ($data['institute'] > 0)
            <div class="mt-1 text-[11px] font-medium text-navy-700">You Rs. {{ $rs($data['tutor_share']) }} · Institute Rs. {{ $rs($data['institute']) }}</div>
        @endif
    </div>
</div>

<div class="mt-4 overflow-x-auto rounded-2xl ring-1 ring-navy-100">
    <table class="w-full bg-white text-xs">
        <thead>
            <tr class="bg-navy-900 text-white">
                <th class="px-2 py-2">#</th>
                <th class="px-2 py-2 text-left">Card</th>
                <th class="px-2 py-2 text-left">Student</th>
                @foreach ($data['days'] as $d)
                    <th class="px-1.5 py-2 text-center leading-tight">{{ $d->date->format('d') }}<br><span class="font-normal opacity-80">{{ $d->date->format('D') }}</span></th>
                @endforeach
                <th class="px-2 py-2">Present</th>
                <th class="px-2 py-2">Absent</th>
                <th class="px-2 py-2">%</th>
                <th class="px-2 py-2">{{ $data['monthly'] ? \Carbon\Carbon::createFromFormat('Y-m', $data['month'])->format('M').' fee' : 'Fee' }}</th>
                <th class="px-2 py-2 text-right">Paid (Rs.)</th>
                <th class="px-2 py-2">Paid on</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-navy-50">
            @forelse ($data['rows'] as $i => $r)
                <tr @class(['bg-red-50/70' => $r['alert'], 'odd:bg-white even:bg-surface/60' => ! $r['alert']])>
                    <td class="px-2 py-1.5 text-center text-navy-500">{{ $i + 1 }}</td>
                    <td class="px-2 py-1.5 font-mono">{{ $r['card'] }}</td>
                    <td class="px-2 py-1.5 whitespace-nowrap">{{ $r['name'] }}</td>
                    @foreach ($r['marks'] as $m)
                        <td @class(['px-1.5 py-1.5 text-center font-bold', 'text-emerald-600' => $m === true, 'text-red-500' => $m === false, 'text-navy-300' => $m === null])>{{ $m === null ? '-' : ($m ? '✔' : '✘') }}</td>
                    @endforeach
                    <td class="px-2 py-1.5 text-center">{{ $r['came'] }}</td>
                    <td class="px-2 py-1.5 text-center">{{ $r['absent'] }}</td>
                    <td @class(['px-2 py-1.5 text-center', 'font-bold text-red-600' => $r['percent'] == 0])>{{ number_format($r['percent'], 1) }}%</td>
                    <td class="px-2 py-1.5 text-center font-bold {{ $status[$r['status']][1] ?? '' }}">{{ $status[$r['status']][0] ?? $r['status'] }}</td>
                    <td class="px-2 py-1.5 text-right">{{ $r['paid'] > 0 ? $rs($r['paid']) : '-' }}</td>
                    <td class="px-2 py-1.5 text-center whitespace-nowrap">{{ $r['paid_on'] ?? '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ 9 + $data['days']->count() }}" class="px-4 py-8 text-center text-navy-500">No students in this class.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="bg-navy-50 font-bold">
                <td colspan="3" class="px-2 py-2">Total ({{ $data['rows']->count() }} students)</td>
                @foreach ($data['per_day'] as $n)
                    <td class="px-1.5 py-2 text-center">{{ $n }}</td>
                @endforeach
                <td class="px-2 py-2 text-center">{{ $data['came'] }}</td>
                <td class="px-2 py-2 text-center">{{ $data['absent'] }}</td>
                <td class="px-2 py-2 text-center">{{ number_format($data['percent'], 1) }}%</td>
                <td class="px-2 py-2 text-center">{{ $c['paid'] ?? 0 }} paid</td>
                <td class="px-2 py-2 text-right">{{ $rs($data['collected']) }}</td>
                <td></td>
            </tr>
        </tfoot>
    </table>
</div>
<p class="mt-2 text-[11px] leading-relaxed text-navy-500">
    ✔ present · ✘ absent · - not in the class that day (joined later). Total row under a day = students present that day.
    Only class days held so far are shown. Fee = payments for this {{ $data['monthly'] ? 'month' : 'month\'s class days' }}, whatever day they were paid.
    Red rows: present in class but not (fully) paid.
</p>
