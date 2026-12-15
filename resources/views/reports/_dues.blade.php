{{-- Fee dues (up to now). $data = Reports::feeDues() --}}
@php $rs = fn ($v) => 'Rs. '.number_format((float) $v, 2); @endphp
<div class="grid grid-cols-2 gap-3 lg:grid-cols-3">
    <div class="col-span-2 rounded-3xl bg-gradient-to-br from-red-600 to-red-800 p-5 text-white lg:col-span-1 print:bg-red-700">
        <div class="text-xs text-white/70">Total due</div>
        <div class="mt-1 text-3xl font-bold tracking-tight">{{ $rs($data['total']) }}</div>
    </div>
    <div class="panel p-5"><div class="text-xs text-navy-500">Students who owe</div><div class="mt-1 text-2xl font-bold">{{ $data['students'] }}</div></div>
    <div class="panel p-5"><div class="text-xs text-navy-500">Class fees not paid</div><div class="mt-1 text-2xl font-bold">{{ $data['rows']->sum('count') }}</div></div>
</div>

<div class="mt-4 overflow-x-auto rounded-2xl ring-1 ring-navy-100">
    <table class="w-full bg-white text-sm">
        <thead>
            <tr class="border-b border-navy-50 text-left text-xs font-semibold uppercase tracking-wide text-navy-500">
                <th class="px-4 py-3">Student</th>
                <th class="px-3 py-3 whitespace-nowrap">Parent mobile</th>
                <th class="px-3 py-3">Class</th>
                <th class="px-3 py-3">Not paid</th>
                <th class="px-3 py-3 text-right">Amount</th>
                <th class="px-4 py-3 print:hidden"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-navy-50">
            @forelse ($page ?? $data['rows'] as $r)
                <tr class="hover:bg-surface">
                    <td class="px-4 py-2.5"><a href="{{ route('students.show', $r['student']->id) }}" class="font-medium hover:text-brand-700">{{ $r['student']->initial_name }}</a>
                        <span class="block font-mono text-xs text-navy-500">{{ $r['student']->card_number }}</span></td>
                    <td class="px-3 py-2.5 whitespace-nowrap">{{ \App\Support\Phone::display($r['student']->guardian_mobile) }}</td>
                    <td class="px-3 py-2.5">{{ $r['class'] }}</td>
                    <td class="px-3 py-2.5">
                        <span class="chip bg-red-50 text-red-700">{{ $r['count'] }} {{ $r['per_class'] ? Str::plural('day', $r['count']) : Str::plural('month', $r['count']) }}</span>
                        <span class="block pt-1 text-xs text-navy-500">{{ implode(', ', array_slice($r['items'], 0, 6)) }}{{ count($r['items']) > 6 ? ' …' : '' }}</span>
                    </td>
                    <td class="px-3 py-2.5 text-right font-semibold whitespace-nowrap text-red-700">{{ $rs($r['amount']) }}</td>
                    <td class="px-4 py-2.5 text-right print:hidden"><a href="{{ route('payments.index', ['student' => $r['student']->id]) }}" class="text-xs font-semibold whitespace-nowrap text-brand-700 hover:underline">Pay &rarr;</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-emerald-700">Nobody owes class fees 🎉</td></tr>
            @endforelse
        </tbody>
        @if ($data['rows']->isNotEmpty())
            <tfoot><tr class="bg-navy-50 font-bold"><td colspan="4" class="px-4 py-2">Total ({{ $data['students'] }} students)</td><td class="px-3 py-2 text-right">{{ $rs($data['total']) }}</td><td class="print:hidden"></td></tr></tfoot>
        @endif
    </table>
</div>
@if ($page)<div class="mt-4 print:hidden">{{ $page->links() }}</div>@endif
<p class="mt-2 text-[11px] text-navy-500">Months up to this month that are not paid (months with no attendance are not counted when that rule is on), and class days the student was present but did not pay. Free cards are not shown.</p>
