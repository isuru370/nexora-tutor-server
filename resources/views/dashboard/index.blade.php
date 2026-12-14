@php
    $user = auth()->user();
    $tz = config('services.nexora.timezone', 'Asia/Colombo');
    $hour = (int) now($tz)->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $first = explode(' ', trim($user->name ?? 'Tutor'))[0];
    $time = fn ($t) => \Carbon\Carbon::createFromFormat('H:i', substr((string) $t, 0, 5))->format('g:i A');

    // [label, href, svg path, primary]
    $actions = array_values(array_filter([
        \Illuminate\Support\Facades\Route::has('attendance.index') ? ['Scan attendance', route('attendance.index'), 'M4 7V5a1 1 0 0 1 1-1h2M17 4h2a1 1 0 0 1 1 1v2M20 17v2a1 1 0 0 1-1 1h-2M7 20H5a1 1 0 0 1-1-1v-2M7 12h10', true] : null,
        ['New student', route('students.create'), 'M15 19a6 6 0 0 0-12 0M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM19 8v6M22 11h-6', ! \Illuminate\Support\Facades\Route::has('attendance.index')],
        ['New class', route('classes.create'), 'M12 5v14M5 12h14', false],
        \Illuminate\Support\Facades\Route::has('schedule.index') ? ['Schedule', route('schedule.index'), 'M7 3v3M17 3v3M4 8h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z', false] : ['Admissions', route('admissions.index'), 'M9 14l2 2 4-4M7 3h10l2 3v15l-3-2-2 2-2-2-2 2-2-2-3 2V6z', false],
    ]));
@endphp

<x-layouts.app title="Dashboard · Nexora Tutor">

    {{-- Hero --}}
    <section class="hero relative overflow-hidden rounded-[2rem] p-6 text-white shadow-xl shadow-navy-900/20 sm:p-8">
        <div class="pointer-events-none absolute -right-16 -bottom-24 h-64 w-64 rounded-full border border-white/10"></div>
        <div class="pointer-events-none absolute -right-4 -bottom-10 h-40 w-40 rounded-full border border-white/10"></div>

        <p class="text-sm font-medium text-brand-100/80">{{ $greeting }},</p>
        <h1 class="mt-1 text-3xl font-bold tracking-tight sm:text-4xl">{{ $first }} 👋</h1>
        <p class="mt-2 text-white/70">
            @if ($stats['today'] === 0)
                No classes today.
            @else
                {{ $stats['today'] }} {{ Str::plural('class', $stats['today']) }} today
                @if ($stats['present'] > 0) &middot; {{ $stats['present'] }} present so far @endif
            @endif
        </p>

        <div class="relative mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
            @foreach ([
                ['Classes', $stats['classes'], route('classes.index')],
                ['Students', $stats['students'], route('students.index')],
                ['Today', $stats['today'], null],
                ['Present today', $stats['present'], null],
            ] as [$label, $value, $href])
                <{{ $href ? 'a' : 'div' }} @if ($href) href="{{ $href }}" @endif
                    class="rounded-2xl bg-white/[0.08] px-4 py-3 ring-1 ring-white/10 backdrop-blur transition {{ $href ? 'hover:bg-white/[0.14]' : '' }}">
                    <div class="text-2xl font-bold tracking-tight">{{ $value }}</div>
                    <div class="text-xs font-medium text-white/60">{{ $label }}</div>
                </{{ $href ? 'a' : 'div' }}>
            @endforeach
        </div>
    </section>

    {{-- Quick actions --}}
    <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ($actions as [$label, $href, $icon, $primary])
            <a href="{{ $href }}" @class([
                'group flex items-center gap-3 rounded-2xl p-4 transition hover:-translate-y-0.5',
                'bg-gradient-to-br from-brand-500 to-brand-700 text-white shadow-lg shadow-brand-600/25' => $primary,
                'bg-white text-navy-900 shadow-soft ring-1 ring-navy-100/70 hover:ring-brand-300' => ! $primary,
            ])>
                <span @class([
                    'flex h-10 w-10 shrink-0 items-center justify-center rounded-xl',
                    'bg-white/20' => $primary,
                    'bg-brand-50 text-brand-700' => ! $primary,
                ])>
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                </span>
                <span class="text-sm font-semibold">{{ $label }}</span>
            </a>
        @endforeach
    </div>

    <div class="mt-8 grid gap-6 lg:grid-cols-5">

        {{-- Today --}}
        <section class="lg:col-span-3">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-lg font-semibold">Today's classes</h2>
                @if (\Illuminate\Support\Facades\Route::has('schedule.index'))
                    <a href="{{ route('schedule.index') }}" class="text-sm font-semibold text-brand-700 hover:text-brand-600">Schedule &rarr;</a>
                @endif
            </div>

            @if ($sessions->isEmpty())
                <div class="panel p-10 text-center">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-50 text-2xl">☕</div>
                    <p class="mt-4 font-semibold">No classes today</p>
                    <p class="mt-1 text-sm text-navy-500">Enjoy the free day.</p>
                </div>
            @else
                <ol class="relative space-y-3 before:absolute before:top-3 before:bottom-3 before:left-[19px] before:w-px before:bg-navy-100">
                    @foreach ($sessions as ['session' => $s, 'present' => $present, 'enrolled' => $enrolled, 'state' => $state])
                        <li class="relative flex gap-4">
                            <span @class([
                                'relative z-10 mt-4 flex h-10 w-10 shrink-0 items-center justify-center rounded-full ring-4 ring-surface',
                                'bg-emerald-500 text-white' => $state === 'live',
                                'bg-navy-900 text-white' => $state === 'later',
                                'bg-navy-100 text-navy-500' => $state === 'done',
                                'bg-red-100 text-red-600' => $state === 'cancelled',
                            ])>
                                @if ($state === 'live')
                                    <span class="absolute inset-0 animate-ping rounded-full bg-emerald-400/40"></span>
                                @endif
                                @php $dot = ['done' => 'M5 13l4 4L19 7', 'cancelled' => 'M6 6l12 12M18 6L6 18'][$state] ?? 'M12 7v5l3 2'; @endphp
                                <svg class="relative h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $dot }}"/></svg>
                            </span>

                            <div @class(['panel flex-1 p-4', 'opacity-70' => $state === 'cancelled'])>
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p @class(['font-semibold', 'line-through' => $state === 'cancelled'])>{{ $s->tutorClass?->name }}</p>
                                        <p class="text-sm text-navy-500">
                                            {{ $s->category?->name }}
                                            @if ($s->hall) &middot; {{ $s->hall }} @endif
                                        </p>
                                    </div>
                                    @php
                                        [$chip, $chipClass] = match ($state) {
                                            'live' => ['Now', 'bg-emerald-50 text-emerald-700'],
                                            'done' => $s->status === \App\Models\ClassSession::COMPLETED ? ['Completed', 'bg-emerald-50 text-emerald-700'] : ['Finished', 'bg-navy-50 text-navy-500'],
                                            'cancelled' => $s->auto_cancelled ? ['No attendance', 'bg-red-50 text-red-700'] : ['Cancelled', 'bg-red-50 text-red-700'],
                                            default => ['Later', 'bg-brand-50 text-brand-700'],
                                        };
                                    @endphp
                                    <span class="chip {{ $chipClass }}">{{ $chip }}</span>
                                </div>

                                <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
                                    <span class="inline-flex items-center gap-1.5 font-medium text-navy-700">
                                        <svg class="h-4 w-4 text-navy-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z"/></svg>
                                        {{ $time($s->start_time) }} – {{ $time($s->end_time) }}
                                    </span>
                                    @if ($state !== 'cancelled')
                                        <span class="inline-flex items-center gap-1.5 text-navy-700">
                                            <svg class="h-4 w-4 text-navy-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 11a4 4 0 1 0-8 0 4 4 0 0 0 8 0zM4 20a8 8 0 0 1 16 0"/></svg>
                                            <b>{{ $present }}</b>/{{ $enrolled }} present
                                        </span>
                                    @elseif ($s->note)
                                        <span class="text-red-700">{{ $s->note }}</span>
                                    @endif
                                </div>

                                @if ($state !== 'cancelled' && $enrolled > 0)
                                    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-navy-50">
                                        <div class="h-full rounded-full bg-gradient-to-r from-brand-400 to-brand-700" style="width: {{ min(100, round($present / $enrolled * 100)) }}%"></div>
                                    </div>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>

        {{-- Side --}}
        <aside class="space-y-0 lg:col-span-2">
            @include('sender._dashboard_card')

            @if ($unpaid > 0 && \Illuminate\Support\Facades\Route::has('unpaid.index'))
                <a href="{{ route('unpaid.index') }}" class="mb-6 flex items-center gap-4 rounded-3xl bg-gradient-to-br from-amber-50 to-white p-5 shadow-soft ring-1 ring-amber-200 transition hover:ring-amber-300">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-lg font-bold text-amber-800">{{ $unpaid }}</span>
                    <span class="flex-1">
                        <span class="block font-semibold">Unpaid admissions</span>
                        <span class="text-sm text-navy-500">{{ Str::plural('student', $unpaid) }} not paid yet</span>
                    </span>
                    <span class="text-amber-700">&rarr;</span>
                </a>
            @elseif ($unpaid > 0)
                <div class="mb-6 flex items-center gap-4 rounded-3xl bg-gradient-to-br from-amber-50 to-white p-5 shadow-soft ring-1 ring-amber-200">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-lg font-bold text-amber-800">{{ $unpaid }}</span>
                    <span>
                        <span class="block font-semibold">Unpaid admissions</span>
                        <span class="text-sm text-navy-500">{{ Str::plural('student', $unpaid) }} not paid yet</span>
                    </span>
                </div>
            @endif

            @include('cards._stock')
        </aside>
    </div>
</x-layouts.app>
