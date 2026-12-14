{{-- Tutor: ID cards from Nexora. In stock below the limit: call Nexora. --}}
@php
    $stock = app(\App\Services\Cards\CardService::class)->stockFor(auth()->user()->tenant);
    $phone = $stock['contact'];
@endphp
<section @class([
    'mb-6 rounded-3xl p-5 shadow-soft ring-1',
    'bg-gradient-to-br from-red-50 to-white ring-red-200' => $stock['low'],
    'bg-white ring-navy-100/70' => ! $stock['low'],
])>
    <div class="flex items-center gap-3">
        <span @class([
            'flex h-10 w-10 items-center justify-center rounded-xl',
            'bg-red-100 text-red-700' => $stock['low'],
            'bg-brand-50 text-brand-700' => ! $stock['low'],
        ])>
            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M3 6h18v12H3zM7 10h4M7 14h7M16 10h2"/></svg>
        </span>
        <div>
            <h2 class="font-semibold">ID cards</h2>
            <p class="text-xs text-navy-500">From Nexora</p>
        </div>
    </div>
    <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([
            'Issued' => $stock['issued'],
            'Given' => $stock['given'],
            'In stock' => $stock['free'],
            'Replaced' => $stock['replaced'],
        ] as $label => $value)
            @php $alert = $label === 'In stock' && $stock['low']; @endphp
            <div @class(['rounded-2xl px-4 py-3', 'bg-red-100' => $alert, 'bg-surface' => ! $alert])>
                <div @class(['text-2xl font-bold tracking-tight', 'text-red-700' => $alert])>{{ $value }}</div>
                <div class="text-xs font-medium text-navy-500">{{ $label }}</div>
            </div>
        @endforeach
    </div>
    @if ($stock['low'])
        <p class="mt-3 text-sm text-red-800">
            කාඩ්පත් {{ $stock['low_limit'] }} කට වඩා අඩුයි. අලුත් කාඩ්පත් සඳහා Nexora අමතන්න:
            <a href="tel:{{ $phone }}" class="font-semibold underline">{{ $phone }}</a>
        </p>
    @endif
</section>
