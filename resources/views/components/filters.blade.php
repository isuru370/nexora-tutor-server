@props(['reset' => null])

{{-- Filter bar: selects submit at once, the search box on Enter --}}
<form method="GET" {{ $attributes->merge(['class' => 'panel mt-6 flex flex-wrap items-center gap-3 p-3']) }}>
    {{ $slot }}
    @if ($reset && count(request()->except('page')) > 0)
        <a href="{{ $reset }}" class="text-sm font-semibold text-navy-500 hover:text-brand-700">Clear</a>
    @endif
</form>
