@if ($tab === 'class')
    @if ($data)
        <div class="mb-3 flex flex-wrap gap-x-6 gap-y-1 rounded-2xl bg-white px-4 py-3 text-sm ring-1 ring-navy-100">
            <span><b>Class:</b> {{ $data['class']?->name }}</span>
            <span><b>Category:</b> {{ $data['category']->name }}</span>
            <span><b>Month:</b> {{ $data['month_label'] }}</span>
            <span><b>Class days:</b> {{ $data['days']->count() }}</span>
            <span><b>Students:</b> {{ $data['rows']->count() }}</span>
            <span><b>Attendance:</b> {{ number_format($data['percent'], 1) }}%</span>
        </div>
        @include('reports._class')
    @else
        <div class="rounded-3xl bg-white p-10 text-center ring-1 ring-navy-100"><p class="font-semibold">No classes yet</p></div>
    @endif
@elseif ($tab === 'summary')
    @include('reports._summary')
@elseif ($tab === 'dues')
    @include('reports._dues')
@elseif ($tab === 'students')
    @include('reports._students')
@elseif ($tab === 'daily-attendance')
    @include('reports._daily_attendance')
@else
    @include('reports._income')
@endif
