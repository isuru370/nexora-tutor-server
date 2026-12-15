{{-- Daily attendance (date range). $data = Reports::dailyAttendance() --}}
<div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="hero col-span-2 rounded-3xl p-5 text-white print:bg-navy-900">
        <div class="text-xs font-medium text-white/60">Attendance</div>
        <div class="mt-1 text-3xl font-bold tracking-tight">{{ number_format($data['percent'], 1) }}%</div>
        <div class="mt-1 text-xs text-white/60">{{ $data['came'] }} present · {{ $data['absent'] }} absent</div>
    </div>
    <div class="panel p-5">
        <div class="text-xs font-medium text-navy-500">Class days held</div>
        <div class="mt-1 text-2xl font-bold">{{ $data['held'] }}</div>
    </div>
    <div class="panel p-5">
        <div class="text-xs font-medium text-navy-500">Cancelled</div>
        <div class="mt-1 text-2xl font-bold text-red-600">{{ $data['cancelled'] }}</div>
    </div>
</div>

<div class="mt-4 overflow-x-auto rounded-2xl ring-1 ring-navy-100">
    <table class="w-full bg-white text-sm">
        <thead>
            <tr class="border-b border-navy-50 text-left text-xs font-semibold uppercase tracking-wide text-navy-500">
                <th class="px-4 py-3">Date</th>
                <th class="px-3 py-3">Class</th>
                <th class="px-3 py-3">Time</th>
                <th class="px-3 py-3 text-center">In class</th>
                <th class="px-3 py-3 text-center">Present</th>
                <th class="px-3 py-3 text-center">Absent</th>
                <th class="px-4 py-3 text-right">%</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-navy-50">
            @forelse ($page ?? $data['rows'] as $r)
                @php $s = $r['session']; @endphp
                <tr @class(['bg-red-50/50 text-navy-500' => $r['cancelled'], 'hover:bg-surface' => ! $r['cancelled']])>
                    <td class="px-4 py-2 whitespace-nowrap font-medium">{{ $s->date->format('D, j M') }}</td>
                    <td class="px-3 py-2">{{ $s->tutorClass?->name }} <span class="text-navy-500">· {{ $s->category?->name }}</span>
                        @if ($r['cancelled']) <span class="ml-1 text-xs font-semibold text-red-600">{{ $s->auto_cancelled ? 'No attendance' : 'Cancelled' }}</span> @endif
                    </td>
                    <td class="px-3 py-2 whitespace-nowrap">{{ substr($s->start_time, 0, 5) }} – {{ substr($s->end_time, 0, 5) }}</td>
                    <td class="px-3 py-2 text-center">{{ $r['in_class'] }}</td>
                    <td class="px-3 py-2 text-center font-semibold text-emerald-700">{{ $r['cancelled'] ? '-' : $r['came'] }}</td>
                    <td class="px-3 py-2 text-center text-red-600">{{ $r['cancelled'] ? '-' : $r['absent'] }}</td>
                    <td class="px-4 py-2 text-right">
                        @if ($r['percent'] !== null)
                            <div class="flex items-center justify-end gap-2">
                                <span class="hidden h-1.5 w-16 overflow-hidden rounded-full bg-navy-50 sm:inline-block print:hidden"><span class="block h-full bg-emerald-500" style="width: {{ $r['percent'] }}%"></span></span>
                                {{ number_format($r['percent'], 1) }}%
                            </div>
                        @else - @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-4 py-8 text-center text-navy-500">No class days in these dates.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="bg-navy-50 font-bold">
                <td colspan="4" class="px-4 py-2">Total ({{ $data['held'] }} held)</td>
                <td class="px-3 py-2 text-center">{{ $data['came'] }}</td>
                <td class="px-3 py-2 text-center">{{ $data['absent'] }}</td>
                <td class="px-4 py-2 text-right">{{ number_format($data['percent'], 1) }}%</td>
            </tr>
        </tfoot>
    </table>
</div>
@if ($page)<div class="mt-4 print:hidden">{{ $page->links() }}</div>@endif
