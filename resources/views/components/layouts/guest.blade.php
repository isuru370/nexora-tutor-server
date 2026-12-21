@props(['title' => 'Nexora Tutor'])

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Nexora Tutor' }}</title>
    <link rel="icon" href="{{ asset('images/nexora-logo.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-navy-50 font-sans text-navy-900 antialiased">
    <main class="flex min-h-screen items-center justify-center px-4 py-10">
        <div class="w-full max-w-md">
            <a href="{{ route('home') }}" title="Home"><img src="{{ asset('images/nexora-logo.png') }}" alt="Nexora" class="mx-auto h-20 w-auto"></a>

            <div class="mt-8 rounded-2xl bg-white p-8 shadow-sm ring-1 ring-navy-100">
                {{ $slot }}
            </div>

            @auth
                <form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">
                    @csrf
                    <button class="text-sm font-medium text-navy-500 hover:text-navy-900">Log out</button>
                </form>
            @endauth

            <p class="mt-6 text-center text-sm text-navy-500">Nexora Tutor &middot; NexoraIT</p>
        </div>
    </main>
</body>
</html>
