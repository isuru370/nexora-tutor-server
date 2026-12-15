@php
    $select = 'field';
    $date = 'field !py-2';
    $query = array_filter(match ($tab) {
        'class' => ['month' => $f['month'], 'category' => $f['category']],
        'income' => ['month' => $f['month']],
        'daily-attendance' => ['from' => $f['from']->toDateString(), 'to' => $f['to']->toDateString(), 'class' => $f['class']],
        'daily-income' => ['from' => $f['from']->toDateString(), 'to' => $f['to']->toDateString()],
        'summary' => ['month' => $f['month']],
        'dues', 'students' => ['class' => $f['class']],
    }) + array_filter(['q' => $f['q']]);
@endphp

<x-layouts.app :title="$title.' · Nexora Tutor'">
    <x-page-header title="Reports" :subtitle="$title">
        @include('exports._buttons', ['route' => 'reports.show', 'query' => ['tab' => $tab] + $query])
    </x-page-header>

    @include('reports._menu', ['active' => $tab])

    {{-- Filters --}}
    <form method="GET" action="{{ route('reports.show', $tab) }}" class="panel mt-4 flex flex-wrap items-center gap-3 p-3">
        @if (in_array($tab, ['class', 'income', 'summary'], true))
            <select name="month" onchange="this.form.submit()" class="{{ $select }}">
                @foreach ($months as $value => $label)
                    <option value="{{ $value }}" @selected($f['month'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        @endif
        @if ($tab === 'class')
            <select name="category" onchange="this.form.submit()" class="{{ $select }} min-w-60">
                @foreach ($categories as $c)
                    <option value="{{ $c->id }}" @selected($f['category'] === $c->id)>{{ $c->tutorClass?->name }} · {{ $c->name }}</option>
                @endforeach
            </select>
        @endif
        @if (in_array($tab, ['dues', 'students'], true))
            <select name="class" onchange="this.form.submit()" class="{{ $select }}">
                <option value="">All classes</option>
                @foreach ($classes as $c)
                    <option value="{{ $c->id }}" @selected($f['class'] === $c->id)>{{ $c->name }}</option>
                @endforeach
            </select>
        @endif
        @if (in_array($tab, ['daily-attendance', 'daily-income'], true))
            <label class="flex items-center gap-2 text-sm text-navy-500">From <input type="date" name="from" value="{{ $f['from']->toDateString() }}" class="{{ $date }}"></label>
            <label class="flex items-center gap-2 text-sm text-navy-500">To <input type="date" name="to" value="{{ $f['to']->toDateString() }}" class="{{ $date }}"></label>
            @if ($tab === 'daily-attendance')
                <select name="class" class="{{ $select }}">
                    <option value="">All classes</option>
                    @foreach ($classes as $c)
                        <option value="{{ $c->id }}" @selected($f['class'] === $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            @endif
            <button class="btn-dark !py-2">Show</button>
            <span class="text-xs text-navy-500">Up to 3 months at a time.</span>
        @endif
        @isset(\App\Http\Controllers\Web\ReportController::SEARCH[$tab])
            <x-search name="q" :value="request('q')" :placeholder="\App\Http\Controllers\Web\ReportController::SEARCH[$tab]" />
        @endisset
    </form>

    <div class="mt-6">
        @include('reports._body')
    </div>
</x-layouts.app>
