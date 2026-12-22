{{-- Reports menu (grouped). $active = tab key or route name --}}
{{-- Phone: one "Report" picker --}}
<label class="mt-5 block sm:hidden">
    <span class="mb-1 block text-xs font-semibold uppercase tracking-wider text-navy-500">Report</span>
    <select class="field w-full" onchange="location.href = this.value">
        @foreach (\App\Http\Controllers\Web\ReportController::menu() as $group => $items)
            <optgroup label="{{ $group }}">
                @foreach ($items as [$route, $tab, $label])
                    @php $url = $tab ? route($route, $tab) : route($route); @endphp
                    <option value="{{ $url }}" @selected($tab ? ($active === $tab) : ($active === $route))>{{ $label }}</option>
                @endforeach
            </optgroup>
        @endforeach
    </select>
</label>

{{-- Computer: the grouped buttons --}}
<nav class="mt-5 hidden flex-wrap gap-x-6 gap-y-3 sm:flex">
    @foreach (\App\Http\Controllers\Web\ReportController::menu() as $group => $items)
        <div>
            <p class="mb-1.5 text-[10px] font-semibold uppercase tracking-[0.14em] text-navy-500">{{ $group }}</p>
            <div class="inline-flex flex-wrap rounded-2xl bg-white p-1 shadow-soft ring-1 ring-navy-100/70">
                @foreach ($items as [$route, $tab, $label])
                    @php $on = $tab ? ($active === $tab) : ($active === $route); @endphp
                    <a href="{{ $tab ? route($route, $tab) : route($route) }}"
                       @class(['rounded-xl px-3 py-1.5 text-sm font-semibold whitespace-nowrap transition', 'bg-navy-900 text-white' => $on, 'text-navy-500 hover:text-navy-900' => ! $on])>{{ $label }}</a>
                @endforeach
            </div>
        </div>
    @endforeach
</nav>
