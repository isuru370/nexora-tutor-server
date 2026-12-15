@props(['name' => 'search', 'value' => null, 'placeholder' => 'Search'])

<div class="relative min-w-52 flex-1">
    <input name="{{ $name }}" value="{{ $value }}" placeholder="{{ $placeholder }}" type="search"
           class="field w-full pl-10 font-normal">
    <svg class="pointer-events-none absolute top-2.5 left-3 h-5 w-5 text-navy-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M21 21l-4.3-4.3M10.5 18a7.5 7.5 0 1 0 0-15 7.5 7.5 0 0 0 0 15z"/></svg>
</div>
