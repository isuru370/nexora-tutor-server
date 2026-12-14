@php
    $select = 'rounded-xl border-0 bg-surface py-2.5 pr-9 pl-3 text-sm font-semibold ring-1 ring-navy-100 focus:ring-2 focus:ring-brand-500';
    $date = 'rounded-xl border-0 bg-surface px-3 py-2 text-sm font-semibold ring-1 ring-navy-100 focus:ring-2 focus:ring-brand-500';
    $query = array_filter(match ($tab) {
        'class' => ['month' => $f['month'], 'category' => $f['category']],
        'income' => ['month' => $f['month']],
        'daily-attendance' => ['from' => $f['from']->toDateString(), 'to' => $f['to']->toDateString(), 'class' => $f['class']],
        'daily-income' => ['from' => $f['from']->toDateString(), 'to' => $f['to']->toDateString()],
        'summary' => ['month' => $f['month']],
        'dues', 'students' => ['class' => $f['class']],
    });
@endphp

<x-layouts.app :title="$title.' · Nexora Tutor'">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Reports</h1>
            <p class="mt-1 text-navy-500">{{ $title }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @include('exports._buttons', ['route' => 'reports.show', 'query' => ['tab' => $tab] + $query])
        </div>
    </div>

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
    </form>

    <div class="mt-6">
        @include('reports._body')
    </div>
</x-layouts.app>
