@props(['title' => 'Nexora Tutor'])

@php
    $user = auth()->user();
    $tenant = $user->tenant;

    // [route name, active pattern, label, svg path] (a page shows when its route exists)
    $groups = [
        'Today' => [
            ['dashboard', 'dashboard', 'Dashboard', 'M4 13h6V4H4zM14 20h6v-9h-6zM4 20h6v-3H4zM14 7h6V4h-6z'],
            ['attendance.index', 'attendance.*', 'Attendance', 'M4 7V5a1 1 0 0 1 1-1h2M17 4h2a1 1 0 0 1 1 1v2M20 17v2a1 1 0 0 1-1 1h-2M7 20H5a1 1 0 0 1-1-1v-2M8 8h3v3H8zM13 13h3v3h-3zM13 8h3M8 16h2'],
            ['payments.index', 'payments.*', 'Class fees', 'M3 7h18v10H3zM7 12h.01M17 12h.01M12 14a2 2 0 1 0 0-4 2 2 0 0 0 0 4z'],
            ['schedule.index', 'schedule.*', 'Schedule', 'M7 3v3M17 3v3M4 8h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z'],
        ],
        'Students & classes' => [
            ['students.index', ['students.*', 'enrollments.create'], 'Students', 'M16 11a4 4 0 1 0-8 0 4 4 0 0 0 8 0zM4 20a8 8 0 0 1 16 0'],
            ['enrollments.quick', 'enrollments.quick', 'Add to class', 'M15 19a6 6 0 0 0-12 0M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM19 8v6M22 11h-6'],
            ['classes.index', 'classes.*', 'Classes', 'M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5zM4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5'],
            ['cards.replace', ['cards.replace', 'cards.replace.*'], 'Replace card', 'M3 6h18v12H3zM3 10h18M7 15h3'],
        ],
        'Money' => [
            ['receipts.index', ['receipts.index', 'receipts.show'], 'Receipts', 'M9 14l2 2 4-4M7 3h10l2 3v15l-3-2-2 2-2-2-2 2-2-2-3 2V6z'],
            ['expenses.index', 'expenses.*', 'Expenses', 'M12 3v18M17 7H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6'],
            ['reports.show', ['reports.*', 'unpaid.*', 'cards.report*'], 'Reports', 'M4 19V5M4 19h16M8 15v-4M12 15V8M16 15v-6'],
        ],
        'Settings' => [
            ['profile.edit', 'profile.*', 'My profile', 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0'],
            ['admissions.index', 'admissions.*', 'Admissions', 'M9 14l2 2 4-4M7 3h10l2 3v15l-3-2-2 2-2-2-2 2-2-2-3 2V6z'],
            ['settings.edit', 'settings.*', 'Settings', 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-2.9 1.2V21a2 2 0 1 1-4 0v-.1A1.7 1.7 0 0 0 7 19.4l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1A1.7 1.7 0 0 0 3 13.7H3a2 2 0 1 1 0-4h.1A1.7 1.7 0 0 0 4.6 7l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1A1.7 1.7 0 0 0 10.3 3V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 2.9 1.2l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0 1.2 2.9H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z'],
        ],
    ];
    $canTeach = ! $user->isSuperAdmin() && $tenant?->status === 'approved';
    $today = now(config('services.nexora.timezone', 'Asia/Colombo'));
    $admin = [
        ['admin.index', ['admin.index', 'admin.tutors.*'], 'Tutors & ID cards', 'M3 7h18v12H3zM7 11h4M7 15h7M16 11h2'],
        ['admin.payments.index', 'admin.payments.*', 'SMS receipts', 'M9 14l2 2 4-4M7 3h10l2 3v15l-3-2-2 2-2-2-2 2-2-2-3 2V6z'],
        ['admin.settings', 'admin.settings*', 'SMS prices & bank', 'M12 3v18M17 7H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6'],
    ];
    $photo = \App\Models\Image::for(\App\Models\Image::USER_PHOTO, $user->id);
@endphp

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Nexora Tutor' }}</title>
    <link rel="icon" href="{{ asset('images/nexora-logo.png') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-surface font-sans text-navy-900 antialiased" x-data="{ menu: false }">

    @php $inApp = (bool) session('in_app'); @endphp
    @unless ($inApp)
    {{-- Dark background behind the open menu (phone) --}}
    <div x-show="menu" x-transition.opacity @click="menu = false" class="fixed inset-0 z-40 bg-navy-950/50 backdrop-blur-sm lg:hidden" x-cloak></div>

    {{-- Sidebar --}}
    <aside class="sidebar fixed inset-y-0 left-0 z-50 flex w-72 -translate-x-full flex-col text-white transition-transform duration-300 lg:translate-x-0"
           :class="menu && 'translate-x-0'">

        {{-- Brand --}}
        <div class="flex items-center gap-3 px-5 pt-6 pb-6">
            <div class="rounded-2xl bg-white p-1.5 shadow-lg shadow-black/20">
                <img src="{{ asset('images/nexora-logo.png') }}" alt="Nexora" class="h-9 w-auto">
            </div>
            <div class="min-w-0">
                <p class="truncate font-semibold tracking-tight">{{ $tenant->name ?? 'Nexora Tutor' }}</p>
                <p class="truncate text-xs text-brand-100/70">{{ $tenant->subject ?? 'Nexora Tutor' }}</p>
            </div>
            <button type="button" @click="menu = false" class="ml-auto rounded-lg p-1.5 text-white/70 hover:bg-white/10 lg:hidden" aria-label="Close menu">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>

        {{-- Menu --}}
        <nav class="flex-1 space-y-0.5 overflow-y-auto px-3 pb-4">
            @foreach ($groups as $group => $items)
                @continue($user->isSuperAdmin() && $group !== 'Settings')
                <p class="px-3 pt-4 pb-1.5 text-[11px] font-semibold uppercase tracking-[0.14em] text-white/35">{{ $group }}</p>
                @foreach ($items as [$route, $pattern, $label, $icon])
                    @continue(! \Illuminate\Support\Facades\Route::has($route))
                    @continue($group !== 'Settings' && ! $canTeach)
                    @continue($user->isSuperAdmin() && $route !== 'profile.edit')
                    @continue(in_array($route, ['admissions.index', 'settings.edit'], true) && ! $canTeach)
                    @php $active = request()->routeIs(...(array) $pattern); @endphp
                    <a href="{{ route($route) }}" @class(['nav-item', 'nav-item-active' => $active])>
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                        <span class="flex-1">{{ $label }}</span>
                        @if ($route === 'profile.edit' && $user->email && ! $user->email_verified_at)
                            <span class="h-2 w-2 rounded-full bg-amber-400" title="Email not verified"></span>
                        @endif
                    </a>
                @endforeach
            @endforeach

            {{-- SMS sender ID (approved tutors) --}}
            @if ($canTeach && $user->isOwner())
                @php $active = request()->routeIs('sender.*'); @endphp
                <a href="{{ route('sender.show') }}" @class(['nav-item', 'nav-item-active' => $active])>
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M4 5h16v11H8l-4 4z"/></svg>
                    <span class="flex-1">SMS Sender ID</span>
                    @if ($tenant->sms_sender_status === 'payment')
                        <span class="h-2 w-2 rounded-full bg-amber-400" title="Send the receipt"></span>
                    @elseif ($tenant->sms_sender_status === 'approved')
                        <span class="rounded-md bg-emerald-400/15 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-300">ON</span>
                    @endif
                </a>
                {{-- SMS balance (after the sender ID is approved) --}}
                @if ($tenant->sms_sender_status === 'approved')
                    @php $active = request()->routeIs('sms.*'); @endphp
                    <a href="{{ route('sms.index') }}" @class(['nav-item', 'nav-item-active' => $active])>
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12 3v18M17 7H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                        <span class="flex-1">SMS balance</span>
                        <span @class(['rounded-md px-1.5 py-0.5 text-[10px] font-semibold tabular-nums',
                                      'bg-red-400/20 text-red-200' => $tenant->sms_balance < 50,
                                      'bg-white/10 text-white/70' => $tenant->sms_balance >= 50])>{{ number_format($tenant->sms_balance) }}</span>
                    </a>
                @endif
            @endif

            @if ($user->isSuperAdmin())
                @php $receiptsToCheck = \App\Models\SmsSenderPayment::query()->where('status', 'pending')->count()
                    + \App\Models\SmsTopup::query()->where('status', 'pending')->count(); @endphp
                <p class="px-3 pt-4 pb-1.5 text-[11px] font-semibold uppercase tracking-[0.14em] text-white/35">Nexora admin</p>
                @foreach ($admin as [$route, $pattern, $label, $icon])
                    @php $active = request()->routeIs(...(array) $pattern); @endphp
                    <a href="{{ route($route) }}" @class(['nav-item', 'nav-item-active' => $active])>
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                        <span class="flex-1">{{ $label }}</span>
                        @if ($route === 'admin.payments.index' && $receiptsToCheck > 0)
                            <span class="rounded-full bg-amber-400 px-2 py-0.5 text-xs font-bold text-navy-900">{{ $receiptsToCheck }}</span>
                        @endif
                    </a>
                @endforeach
            @endif
        </nav>

        {{-- Teacher + log out --}}
        <div class="m-3 flex items-center gap-3 rounded-2xl bg-white/[0.06] px-3 py-3 ring-1 ring-white/10">
            @if ($photo)
                <img src="{{ route('profile.photo') }}?v={{ $photo->version() }}" alt="" class="h-10 w-10 shrink-0 rounded-xl object-cover">
            @else
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-400 to-brand-700 font-semibold">
                    {{ strtoupper(mb_substr($user->name ?? 'T', 0, 1)) }}
                </span>
            @endif
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold">{{ $user->name }}</p>
                <p class="truncate text-xs text-white/55">{{ \App\Support\Phone::display($user->mobile) }}</p>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="rounded-lg p-2 text-white/60 hover:bg-white/10 hover:text-white" title="Log out" aria-label="Log out">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 17l5-5-5-5M15 12H3"/></svg>
                </button>
            </form>
        </div>
    </aside>
    @endunless

    {{-- Page --}}
    <div @class(['lg:pl-72' => ! $inApp])>
        @unless ($inApp)
        {{-- Top bar --}}
        <header class="sticky top-0 z-30 border-b border-navy-100/70 bg-white/80 backdrop-blur-xl">
            <div class="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3 sm:px-6">
                <button type="button" @click="menu = true" class="rounded-xl p-2 text-navy-700 hover:bg-navy-50 lg:hidden" aria-label="Open menu">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <img src="{{ asset('images/nexora-logo.png') }}" alt="Nexora" class="h-8 w-auto lg:hidden">
                <div class="hidden lg:block">
                    <p class="text-sm font-semibold text-navy-900">{{ $today->format('l') }}</p>
                    <p class="text-xs text-navy-500">{{ $today->format('j F Y') }}</p>
                </div>
                <div class="ml-auto flex items-center gap-2">
                    @if ($canTeach && \Illuminate\Support\Facades\Route::has('attendance.index'))
                        <a href="{{ route('attendance.index') }}" class="btn-primary">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M4 7V5a1 1 0 0 1 1-1h2M17 4h2a1 1 0 0 1 1 1v2M20 17v2a1 1 0 0 1-1 1h-2M7 20H5a1 1 0 0 1-1-1v-2M7 12h10"/></svg>
                            <span class="hidden sm:inline">Scan attendance</span>
                        </a>
                    @endif
                </div>
            </div>
        </header>
        @endunless

        <main @class(['mx-auto max-w-6xl px-4 sm:px-6', 'py-8' => ! $inApp, 'py-4' => $inApp])>
            @if (session('status'))
                <div class="mb-6 flex items-center gap-3 rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 ring-1 ring-emerald-200">
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    {{ session('status') }}
                </div>
            @endif

            {{-- Warnings / messages from Nexora --}}
            @auth
                @foreach (\App\Models\TutorNotice::unreadFor(auth()->user()->tenant_id) as $notice)
                    <div class="mb-4 flex items-start gap-3 rounded-2xl px-4 py-3 text-sm ring-1 {{ $notice->level === 'warning' ? 'bg-amber-50 text-amber-900 ring-amber-200' : 'bg-sky-50 text-sky-900 ring-sky-200' }}">
                        <div class="flex-1">
                            <div class="font-semibold">{{ $notice->level === 'warning' ? 'Warning from Nexora' : 'Message from Nexora' }}</div>
                            <div class="mt-0.5">{{ $notice->message }}</div>
                            <div class="mt-1 text-xs opacity-70">{{ $notice->created_at?->format('d M Y, h:i A') }}</div>
                        </div>
                        <form method="POST" action="{{ route('notices.read', $notice->id) }}">
                            @csrf
                            <button class="rounded-lg px-2 py-1 text-xs font-semibold ring-1 ring-current/30 hover:bg-white/60">OK</button>
                        </form>
                    </div>
                @endforeach
            @endauth

            {{ $slot }}
        </main>
    </div>
</body>
</html>
