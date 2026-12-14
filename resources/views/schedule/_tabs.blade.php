{{-- Week / List switch --}}
<div class="inline-flex rounded-2xl bg-white p-1 shadow-soft ring-1 ring-navy-100/70">
    <a href="{{ route('schedule.index', array_filter(['class' => $classId])) }}"
       @class(['rounded-xl px-4 py-2 text-sm font-semibold transition', 'bg-navy-900 text-white' => $view === 'week', 'text-navy-500 hover:text-navy-900' => $view !== 'week'])>Week</a>
    <a href="{{ route('schedule.index', array_filter(['view' => 'list', 'class' => $classId])) }}"
       @class(['rounded-xl px-4 py-2 text-sm font-semibold transition', 'bg-navy-900 text-white' => $view === 'list', 'text-navy-500 hover:text-navy-900' => $view !== 'list'])>List</a>
</div>
