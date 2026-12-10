@props(['title' => 'Nexora Tutor'])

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
<body class="min-h-screen bg-navy-50 font-sans text-navy-900 antialiased">
    <header class="border-b border-navy-100 bg-white">
        <div class="mx-auto flex max-w-5xl items-center gap-6 px-4 py-3">
            <a href="{{ route('classes.index') }}" class="flex items-center gap-3">
                <img src="{{ asset('images/nexora-logo.png') }}" alt="Nexora" class="h-9 w-auto">
                <span class="hidden font-semibold sm:inline">{{ request()->routeIs('admin.*') ? 'Nexora Admin' : (auth()->user()->tenant->name ?? 'Nexora Tutor') }}</span>
            </a>

            <nav class="flex items-center gap-1 text-sm font-medium">
                <a href="{{ route('classes.index') }}"
                   @class([
                       'rounded-lg px-3 py-2',
                       'bg-brand-50 text-brand-700' => request()->routeIs('classes.*'),
                       'text-navy-500 hover:bg-navy-50' => ! request()->routeIs('classes.*'),
                   ])>Classes</a>
                <a href="{{ route('students.index') }}"
                   @class([
                       'rounded-lg px-3 py-2',
                       'bg-brand-50 text-brand-700' => request()->routeIs('students.*'),
                       'text-navy-500 hover:bg-navy-50' => ! request()->routeIs('students.*'),
                   ])>Students</a>
                @if (auth()->user()->isSuperAdmin())
                    <a href="{{ route('admin.index') }}"
                       @class([
                           'rounded-lg px-3 py-2',
                           'bg-navy-900 text-white' => request()->routeIs('admin.*'),
                           'text-navy-500 hover:bg-navy-50' => ! request()->routeIs('admin.*'),
                       ])>Admin</a>
                @endif
            </nav>

            <div class="ml-auto flex items-center gap-3 text-sm">
                <span class="hidden text-navy-500 md:inline">{{ auth()->user()->name }}</span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="rounded-lg px-3 py-2 text-navy-500 hover:bg-navy-50">Log out</button>
                </form>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-5xl px-4 py-8">
        @if (session('status'))
            <div class="mb-6 rounded-xl bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700 ring-1 ring-emerald-200">
                {{ session('status') }}
            </div>
        @endif

        {{ $slot }}
    </main>
</body>
</html>
