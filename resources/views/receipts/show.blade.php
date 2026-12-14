
<x-layouts.app :title="$receipt['receipt_no'].' · Nexora Tutor'">
<div x-data="{ cancel: null }" @keydown.escape.window="cancel = null">

    <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
        <a href="{{ route('students.show', $receipt['student']['id']) }}" class="text-sm font-medium text-brand-700 hover:underline">&larr; {{ $receipt['student']['name'] }}</a>
        <div class="flex gap-2">
            @unless ($receipt['cancelled'])
                <button type="button" @click="cancel = { id: {{ $model->id }}, no: @js($receipt['receipt_no']), name: @js($receipt['student']['name']), total: @js('Rs. '.number_format((float) $receipt['total'], 2)) }"
                        class="rounded-xl px-4 py-2 font-semibold text-red-600 ring-1 ring-red-200 hover:bg-red-50">Cancel</button>
            @endunless
            <button type="button" onclick="window.print()" class="rounded-xl bg-navy-900 px-4 py-2 font-semibold text-white hover:bg-navy-700">Print</button>
            <a href="{{ request('next') === 'unpaid' ? route('unpaid.index') : route('students.show', $receipt['student']['id']) }}" class="rounded-xl px-4 py-2 font-semibold ring-1 ring-navy-100 hover:bg-white">Next &rarr;</a>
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

    @include('receipts._paper', ['receipt' => $receipt])
    @error('reason') <p class="mt-3 text-sm font-medium text-red-600 print:hidden">{{ $message }}</p> @enderror
    @include('receipts._cancel')
</div>
</x-layouts.app>
