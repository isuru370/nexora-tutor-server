@php
    $rs = fn ($v) => number_format((float) $v, 2);
    $paidAt = \Illuminate\Support\Carbon::parse($receipt['paid_at'])->timezone(config('app.timezone'));
@endphp

<x-layouts.app :title="$receipt['receipt_no'].' · Nexora Tutor'">
    {{-- Paper size for the browser print: 58 mm thermal roll --}}
    <style>
        @media print {
            @page { size: 58mm auto; margin: 0; }
            body * { visibility: hidden; }
            #receipt, #receipt * { visibility: visible; }
            #receipt { position: absolute; left: 0; top: 0; width: 58mm; padding: 2mm 3mm; box-shadow: none; border: 0; border-radius: 0; }
        }
    </style>

    <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
        <a href="{{ route('students.show', $receipt['student']['id']) }}" class="text-sm font-medium text-brand-700 hover:underline">&larr; {{ $receipt['student']['name'] }}</a>
        <div class="flex gap-2">
            <button type="button" onclick="window.print()" class="rounded-xl bg-navy-900 px-4 py-2 font-semibold text-white hover:bg-navy-700">Print</button>
            <a href="{{ route('students.show', $receipt['student']['id']) }}" class="rounded-xl px-4 py-2 font-semibold ring-1 ring-navy-100 hover:bg-white">Next &rarr;</a>
        </div>
    </div>

    @if ($receipt['cancelled'])
        <div class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200 print:hidden">
            Cancelled: {{ $receipt['cancel_reason'] }}. This receipt is not counted as income.
        </div>
    @endif
    @if (collect($receipt['items'])->contains('duplicate', true))
        <div class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm font-medium text-red-700 ring-1 ring-red-200 print:hidden">
            Duplicate: this student already paid the item marked below on another receipt.
        </div>
    @endif

    {{-- The receipt --}}
    <div id="receipt" class="mx-auto mt-6 w-[58mm] max-w-full rounded-xl bg-white p-4 font-mono text-[11px] leading-snug text-black ring-1 ring-navy-100">
        <div class="text-center">
            <div class="text-[13px] font-bold">{{ $receipt['tutor']['name'] }}</div>
            <div>RECEIPT</div>
        </div>
        <div class="my-2 border-t border-dashed border-black"></div>

        <div class="flex justify-between"><span>No</span><span class="font-bold">{{ $receipt['receipt_no'] }}</span></div>
        @if ($receipt['offline_receipt_no'])
            <div class="flex justify-between"><span>Phone no</span><span>{{ $receipt['offline_receipt_no'] }}</span></div>
        @endif
        <div class="flex justify-between"><span>Date</span><span>{{ $paidAt->format('Y-m-d h:i A') }}</span></div>
        <div class="flex justify-between"><span>Student</span><span class="text-right">{{ $receipt['student']['name'] }}</span></div>
        <div class="flex justify-between"><span>Card</span><span>{{ $receipt['student']['card_number'] }}</span></div>

        <div class="my-2 border-t border-dashed border-black"></div>
        @foreach ($receipt['items'] as $item)
            <div class="flex justify-between gap-2">
                <span>{{ $item['description'] }} @if ($item['duplicate']) <b class="print:hidden text-red-600">(duplicate)</b> @endif</span>
                <span>{{ $rs($item['amount']) }}</span>
            </div>
        @endforeach
        <div class="my-2 border-t border-dashed border-black"></div>
        <div class="flex justify-between text-[13px] font-bold"><span>TOTAL Rs.</span><span>{{ $rs($receipt['total']) }}</span></div>
        @if ($receipt['cancelled'])
            <div class="mt-1 text-center font-bold">*** CANCELLED ***</div>
        @endif

        <div class="my-2 border-t border-dashed border-black"></div>
        <div class="text-center">Thank you!<br><span class="text-[9px]">Nexora Tutor</span></div>
    </div>
</x-layouts.app>
