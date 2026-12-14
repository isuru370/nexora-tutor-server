{{-- Tutor: ID cards from Nexora. In stock below the limit: call Nexora. --}}
@php
    $stock = app(\App\Services\Cards\CardService::class)->stockFor(auth()->user()->tenant);
    $phone = $stock['contact'];
@endphp
<section @class([
    'mb-6 rounded-2xl p-5 ring-1',
    'bg-red-50 ring-red-200' => $stock['low'],
    'bg-white ring-navy-100' => ! $stock['low'],
])>
    <h2 class="font-semibold">ID cards</h2>
    <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([
            'Issued' => $stock['issued'],
            'Given' => $stock['given'],
            'In stock' => $stock['free'],
            'Replaced' => $stock['replaced'],
        ] as $label => $value)
            <div @class([
                'rounded-xl px-4 py-3',
                'bg-red-100' => $label === 'In stock' && $stock['low'],
                'bg-navy-50' => ! ($label === 'In stock' && $stock['low']),
            ])>
                <div @class(['text-2xl font-semibold', 'text-red-700' => $label === 'In stock' && $stock['low']])>{{ $value }}</div>
                <div class="text-xs text-navy-500">{{ $label }}</div>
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
