@php
    $select = 'field';
    $date = 'field !py-2';
    $query = array_filter(match ($tab) {
        'class' => ['month' => $f['month'], 'category' => $f['category']],
        'income' => ['month' => $f['month']],
        'daily-attendance' => ['from' => $f['from']->toDateString(), 'to' => $f['to']->toDateString(), 'class' => $f['class']],
        'daily-income' => ['from' => $f['from']->toDateString(), 'to' => $f['to']->toDateString()],
        'summary' => ['month' => $f['month'], 'class' => $f['class']],
        'dues', 'students' => ['class' => $f['class']],
    }) + array_filter(['q' => $f['q']]);
@endphp

@php
    $inApp = (bool) session('in_app');
    $label = 'mb-1 block text-xs font-semibold uppercase tracking-wider text-navy-500';
@endphp

<x-layouts.app :title="$title.' · Nexora Tutor'">
    @unless ($inApp)
        <x-page-header title="Reports" :subtitle="$title">
            @include('exports._buttons', ['route' => 'reports.show', 'query' => ['tab' => $tab] + $query])
        </x-page-header>

        @include('reports._menu', ['active' => $tab])
    @else
        {{-- In the app: the app bar already says which report; just its name here --}}
        <h1 class="text-xl font-extrabold tracking-tight text-navy-900">{{ $title }}</h1>
    @endunless

    {{-- Filters: a label over each one --}}
    <form method="GET" action="{{ route('reports.show', $tab) }}"
          class="panel mt-4 grid gap-3 p-4 sm:flex sm:flex-wrap sm:items-end">
        @if (in_array($tab, ['class', 'income', 'summary'], true))
            <label class="block sm:w-48">
                <span class="{{ $label }}">Month</span>
                <select name="month" onchange="this.form.submit()" class="{{ $select }} w-full">
                    @foreach ($months as $value => $text)
                        <option value="{{ $value }}" @selected($f['month'] === $value)>{{ $text }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        @if ($tab === 'class')
            <label class="block sm:min-w-72 sm:flex-1">
                <span class="{{ $label }}">Class</span>
                <select name="category" onchange="this.form.submit()" class="{{ $select }} w-full">
                    @foreach ($categories as $c)
                        <option value="{{ $c->id }}" @selected($f['category'] === $c->id)>{{ $c->tutorClass?->name }} · {{ $c->name }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        @if (in_array($tab, ['dues', 'students', 'summary'], true))
            <label class="block sm:min-w-64">
                <span class="{{ $label }}">Class</span>
                <select name="class" onchange="this.form.submit()" class="{{ $select }} w-full">
                    <option value="">All classes</option>
                    @foreach ($classes as $c)
                        <option value="{{ $c->id }}" @selected($f['class'] === $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        @if (in_array($tab, ['daily-attendance', 'daily-income'], true))
            <div class="grid grid-cols-2 gap-3 sm:flex">
                <label class="block">
                    <span class="{{ $label }}">From</span>
                    <input type="date" name="from" value="{{ $f['from']->toDateString() }}" class="{{ $date }} w-full">
                </label>
                <label class="block">
                    <span class="{{ $label }}">To</span>
                    <input type="date" name="to" value="{{ $f['to']->toDateString() }}" class="{{ $date }} w-full">
                </label>
            </div>
            @if ($tab === 'daily-attendance')
                <label class="block sm:min-w-56">
                    <span class="{{ $label }}">Class</span>
                    <select name="class" class="{{ $select }} w-full">
                        <option value="">All classes</option>
                        @foreach ($classes as $c)
                            <option value="{{ $c->id }}" @selected($f['class'] === $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <div>
                <button class="btn-dark w-full !py-2.5 sm:w-auto">Show</button>
                <p class="mt-1 text-xs text-navy-500">Up to 3 months at a time.</p>
            </div>
        @endif
        @isset(\App\Http\Controllers\Web\ReportController::SEARCH[$tab])
            <div class="sm:min-w-64 sm:flex-1">
                <span class="{{ $label }}">Search</span>
                <x-search name="q" :value="request('q')" :placeholder="\App\Http\Controllers\Web\ReportController::SEARCH[$tab]" />
            </div>
        @endisset
    </form>

    <div class="mt-6">
        @include('reports._body')
    </div>
</x-layouts.app>
