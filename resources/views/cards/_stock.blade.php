{{-- Tutor: free ID cards left. Below the limit: call Nexora. --}}
@php
    $stock = app(\App\Services\Cards\CardService::class)->stockFor(auth()->user()->tenant);
    $phone = $stock['contact'];
@endphp
<div @class([
    'mb-6 flex flex-wrap items-center gap-4 rounded-2xl p-5 ring-1',
    'bg-red-50 ring-red-200' => $stock['low'],
    'bg-white ring-navy-100' => ! $stock['low'],
])>
    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl {{ $stock['low'] ? 'bg-red-100 text-red-700' : 'bg-brand-50 text-brand-700' }}">
        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M3 6h18v12H3zM7 10h4M7 14h6M15 10h2"/></svg>
    </div>
    <div class="flex-1">
        <div class="font-semibold">
            ID cards in stock: <span class="text-2xl {{ $stock['low'] ? 'text-red-700' : '' }}">{{ $stock['free'] }}</span>
        </div>
        @if ($stock['low'])
            <p class="text-sm text-red-800">
                කාඩ්පත් {{ $stock['low_limit'] }} කට වඩා අඩුයි. අලුත් කාඩ්පත් සඳහා Nexora අමතන්න:
                <a href="tel:{{ $phone }}" class="font-semibold underline">{{ $phone }}</a>
            </p>
        @else
            <p class="text-sm text-navy-500">Free cards you can give to new students.</p>
        @endif
    </div>
</div>
