@if ($tab === 'class')
    @if ($data)
        <div class="mb-3 rounded-2xl bg-white p-4 ring-1 ring-navy-100">
            <p class="font-bold text-navy-900">{{ $data['class']?->name }} · {{ $data['category']->name }}</p>
            <p class="text-sm text-navy-500">{{ $data['month_label'] }}</p>
            <div class="mt-3 grid grid-cols-3 gap-2 text-center">
                <div class="rounded-xl bg-navy-50 py-2">
                    <p class="text-lg font-extrabold text-navy-900">{{ $data['days']->count() }}</p>
                    <p class="text-[11px] text-navy-500">Class days</p>
                </div>
                <div class="rounded-xl bg-navy-50 py-2">
                    <p class="text-lg font-extrabold text-navy-900">{{ $data['rows']->count() }}</p>
                    <p class="text-[11px] text-navy-500">Students</p>
                </div>
                <div class="rounded-xl bg-brand-50 py-2">
                    <p class="text-lg font-extrabold text-brand-700">{{ number_format($data['percent'], 1) }}%</p>
                    <p class="text-[11px] text-navy-500">Attendance</p>
                </div>
            </div>
        </div>
        @include('reports._class')
    @else
        <x-empty title="No classes yet" icon="📚" class="!mt-0">Create a class to see its attendance and fees here.</x-empty>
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
