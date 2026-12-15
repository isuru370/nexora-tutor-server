@props(['title', 'subtitle' => null])

{{-- Page title + actions (same on every page) --}}
<div {{ $attributes->merge(['class' => 'flex flex-wrap items-end justify-between gap-4']) }}>
    <div class="min-w-0">
        <h1 class="text-2xl font-bold tracking-tight text-navy-900">{{ $title }}</h1>
        @if ($subtitle)
            <p class="mt-1 text-navy-500">{{ $subtitle }}</p>
        @endif
    </div>
    @if (trim($slot) !== '')
        <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
    @endif
</div>
