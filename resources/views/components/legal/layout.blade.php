@props(['title'])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · Nexora Tutor</title>
    <link rel="icon" href="{{ asset('images/nexora-logo.png') }}">
    @vite(['resources/css/app.css'])
    <style>
        .legal h2 { font-weight: 700; font-size: 1.15rem; margin-top: 1.8rem; color: #13334c; }
        .legal p, .legal li { margin-top: .6rem; line-height: 1.65; color: #1a4060; }
        .legal ul { list-style: disc; padding-left: 1.3rem; }
        .legal ol { list-style: decimal; padding-left: 1.3rem; }
    </style>
</head>
<body class="min-h-screen bg-surface font-sans text-navy-900 antialiased">
    <header class="hero px-4 py-10 text-white">
        <div class="mx-auto max-w-3xl">
            <a href="{{ url('/') }}" class="inline-flex items-center gap-3">
                <span class="rounded-xl bg-white p-1.5"><img src="{{ asset('images/nexora-logo.png') }}" alt="Nexora" class="h-8 w-auto"></span>
                <span class="font-semibold">Nexora Tutor</span>
            </a>
            <h1 class="mt-6 text-3xl font-bold tracking-tight">{{ $title }}</h1>
        </div>
    </header>
    <main class="mx-auto max-w-3xl px-4 py-8">
        <div class="panel legal p-6 sm:p-8">{{ $slot }}</div>
        <p class="mt-6 text-center text-sm text-navy-500">
            <a href="{{ route('privacy') }}" class="hover:text-brand-700">Privacy policy</a> ·
            <a href="{{ route('delete-account') }}" class="hover:text-brand-700">Delete your account</a> ·
            NexoraIT, Sri Lanka
        </p>
    </main>
</body>
</html>
