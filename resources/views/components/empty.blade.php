@props(['title', 'icon' => '🔍'])

{{-- Nothing to show --}}
<div {{ $attributes->merge(['class' => 'panel mt-6 px-6 py-12 text-center']) }}>
    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-50 text-2xl ring-1 ring-brand-100">{{ $icon }}</div>
    <h2 class="mt-4 font-semibold text-navy-900">{{ $title }}</h2>
    @if (trim($slot) !== '')
        <div class="mx-auto mt-1 max-w-md text-sm text-navy-500">{{ $slot }}</div>
    @endif
</div>
