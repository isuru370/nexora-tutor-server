@props(['title' => 'Nexora Tutor'])

@php
    $user = auth()->user();
    $tenant = $user->tenant;

    // [route name, active pattern, label, svg path]
    $menu = [
        ['classes.index', 'classes.*', 'Classes', 'M4 6h16M4 12h16M4 18h10'],
        ['students.index', 'students.*', 'Students', 'M16 11a4 4 0 1 0-8 0 4 4 0 0 0 8 0zM4 20a8 8 0 0 1 16 0'],
    ];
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
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-navy-50 font-sans text-navy-900 antialiased" x-data="{ menu: false }">

    {{-- Phone / tablet: top bar with the menu button --}}
    <header class="sticky top-0 z-30 flex items-center gap-3 border-b border-navy-100 bg-white/90 px-4 py-3 backdrop-blur lg:hidden">
        <button type="button" @click="menu = true" class="rounded-lg p-2 text-navy-700 hover:bg-navy-50" aria-label="Open menu">
            <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
        <img src="{{ asset('images/nexora-logo.png') }}" alt="Nexora" class="h-8 w-auto">
        <span class="truncate font-semibold">{{ $tenant->name ?? 'Nexora Tutor' }}</span>
    </header>

    {{-- Dark background behind the open menu (phone) --}}
    <div x-show="menu" x-transition.opacity @click="menu = false" class="fixed inset-0 z-40 bg-navy-900/40 lg:hidden" x-cloak></div>

    {{-- Sidebar --}}
    <aside class="fixed inset-y-0 left-0 z-50 flex w-72 -translate-x-full flex-col bg-navy-900 text-white transition-transform duration-200 lg:translate-x-0"
           :class="menu && 'translate-x-0'">

        {{-- Brand --}}
        <div class="flex items-center gap-3 px-5 pt-6 pb-5">
            <div class="rounded-xl bg-white p-1.5">
                <img src="{{ asset('images/nexora-logo.png') }}" alt="Nexora" class="h-9 w-auto">
            </div>
            <div class="min-w-0">
                <p class="truncate font-semibold">{{ $tenant->name ?? 'Nexora Tutor' }}</p>
                <p class="truncate text-xs text-white/60">{{ $tenant->subject ?? 'Nexora Tutor' }}</p>
            </div>
            <button type="button" @click="menu = false" class="ml-auto rounded-lg p-1.5 text-white/70 hover:bg-white/10 lg:hidden" aria-label="Close menu">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>

        {{-- Menu --}}
        <nav class="flex-1 space-y-1 overflow-y-auto px-3">
            {{-- Nexora admin: only the admin menu --}}
            @unless ($user->isSuperAdmin())
            <p class="px-3 pt-2 pb-1 text-[11px] font-semibold uppercase tracking-wider text-white/40">Teaching</p>
            @foreach ($menu as [$route, $pattern, $label, $icon])
                @php $active = request()->routeIs($pattern); @endphp
                <a href="{{ route($route) }}"
                   @class([
                       'group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition',
                       'bg-brand-500 text-white shadow-lg shadow-brand-500/20' => $active,
                       'text-white/70 hover:bg-white/10 hover:text-white' => ! $active,
                   ])>
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                    {{ $label }}
                </a>
            @endforeach
            @endunless

            <p class="px-3 pt-5 pb-1 text-[11px] font-semibold uppercase tracking-wider text-white/40">Account</p>
            @php $active = request()->routeIs('profile.*'); @endphp
            <a href="{{ route('profile.edit') }}"
               @class([
                   'flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition',
                   'bg-brand-500 text-white shadow-lg shadow-brand-500/20' => $active,
                   'text-white/70 hover:bg-white/10 hover:text-white' => ! $active,
               ])>
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0"/></svg>
                My profile
                @if ($user->email && ! $user->email_verified_at)
                    <span class="ml-auto h-2 w-2 rounded-full bg-amber-400" title="Email not verified"></span>
                @endif
            </a>

            {{-- SMS sender ID (approved tutors) --}}
            @if (! $user->isSuperAdmin() && $user->isOwner() && $tenant?->status === 'approved')
                @php $active = request()->routeIs('sender.*'); @endphp
                <a href="{{ route('sender.show') }}"
                   @class([
                       'flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition',
                       'bg-brand-500 text-white shadow-lg shadow-brand-500/20' => $active,
                       'text-white/70 hover:bg-white/10 hover:text-white' => ! $active,
                   ])>
                    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M4 5h16v11H8l-4 4z"/></svg>
                    SMS Sender ID
                    @if ($tenant->sms_sender_status === 'payment')
                        <span class="ml-auto h-2 w-2 rounded-full bg-amber-400" title="Send the receipt"></span>
                    @endif
                </a>
            @endif

            @if ($user->isSuperAdmin())
                @php $receiptsToCheck = \App\Models\SmsSenderPayment::query()->where('status', 'pending')->count(); @endphp
                <p class="px-3 pt-5 pb-1 text-[11px] font-semibold uppercase tracking-wider text-white/40">Nexora admin</p>
                @foreach ($admin as [$route, $pattern, $label, $icon])
                    @php $active = request()->routeIs(...(array) $pattern); @endphp
                    <a href="{{ route($route) }}"
                       @class([
                           'flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition',
                           'bg-white text-navy-900' => $active,
                           'text-white/70 hover:bg-white/10 hover:text-white' => ! $active,
                       ])>
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                        {{ $label }}
                        @if ($route === 'admin.payments.index' && $receiptsToCheck > 0)
                            <span class="ml-auto rounded-full bg-amber-400 px-2 py-0.5 text-xs font-bold text-navy-900">{{ $receiptsToCheck }}</span>
                        @endif
                    </a>
                @endforeach
            @endif
        </nav>

        {{-- Trial --}}
        @if ($tenant?->plan === 'trial' && $tenant->trial_ends_at)
            <div class="mx-4 mb-3 rounded-xl bg-white/10 px-3 py-2.5 text-xs">
                <p class="font-semibold text-brand-300">Free trial</p>
                <p class="text-white/70">Until {{ $tenant->trial_ends_at->format('j M Y') }}</p>
            </div>
        @endif

        {{-- Teacher + log out --}}
        <div class="flex items-center gap-3 border-t border-white/10 px-5 py-4">
            @if ($photo)
                <img src="{{ route('profile.photo') }}?v={{ $photo->version() }}" alt="" class="h-9 w-9 shrink-0 rounded-full object-cover">
            @else
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-500 font-semibold">
                    {{ strtoupper(mb_substr($user->name ?? 'T', 0, 1)) }}
                </span>
            @endif
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium">{{ $user->name }}</p>
                <p class="truncate text-xs text-white/60">{{ \App\Support\Phone::display($user->mobile) }}</p>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="rounded-lg p-2 text-white/70 hover:bg-white/10 hover:text-white" title="Log out" aria-label="Log out">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 17l5-5-5-5M15 12H3"/></svg>
                </button>
            </form>
        </div>
    </aside>

    {{-- Page --}}
    <main class="lg:pl-72">
        <div class="mx-auto max-w-5xl px-4 py-8 sm:px-6">
            @if (session('status'))
                <div class="mb-6 rounded-xl bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700 ring-1 ring-emerald-200">
                    {{ session('status') }}
                </div>
            @endif

            {{-- Warnings / messages from Nexora --}}
            @auth
                @foreach (\App\Models\TutorNotice::unreadFor(auth()->user()->tenant_id) as $notice)
                    <div class="mb-4 flex items-start gap-3 rounded-xl px-4 py-3 text-sm ring-1 {{ $notice->level === 'warning' ? 'bg-amber-50 text-amber-900 ring-amber-200' : 'bg-sky-50 text-sky-900 ring-sky-200' }}">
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
        </div>
    </main>
</body>
</html>
