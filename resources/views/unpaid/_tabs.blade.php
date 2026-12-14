{{-- Admission report tabs: Paid · Not paid · Card replace (same month) --}}
@php
    $q = array_filter(['month' => $month ?? 'all', 'search' => ($search ?? '') ?: null]);
    $tabs = [
        'paid' => ['Paid', route('unpaid.index', $q + ['tab' => 'paid']), $counts['paid'] ?? null],
        'unpaid' => ['Not paid', route('unpaid.index', $q + ['tab' => 'unpaid']), $counts['unpaid'] ?? null],
        'cards' => ['Card replace', route('cards.report', $q), $counts['cards'] ?? null],
    ];
@endphp
<div class="inline-flex flex-wrap rounded-2xl bg-white p-1 shadow-soft ring-1 ring-navy-100/70">
    @foreach ($tabs as $key => [$label, $url, $n])
        <a href="{{ $url }}" @class(['rounded-xl px-4 py-2 text-sm font-semibold transition', 'bg-navy-900 text-white' => $tab === $key, 'text-navy-500 hover:text-navy-900' => $tab !== $key])>
            {{ $label }} @if ($n !== null)<span class="ml-1 opacity-70">{{ $n }}</span>@endif
        </a>
    @endforeach
</div>
