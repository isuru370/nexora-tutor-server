<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nexora Tutor</title>
    <link rel="icon" href="{{ asset('images/nexora-logo.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-navy-50 font-sans text-navy-900 antialiased">
    <main class="mx-auto flex min-h-screen max-w-md flex-col items-center justify-center px-6 text-center">
        <img src="{{ asset('images/nexora-logo.png') }}" alt="Nexora" class="h-28 w-auto">

        <h1 class="mt-8 text-2xl font-semibold">Nexora Tutor</h1>
        <p class="mt-2 text-navy-500">
            Classes, students, QR attendance and fees, in one place.
        </p>

        <span class="mt-8 inline-flex items-center gap-2 rounded-full bg-brand-100 px-4 py-1.5 text-sm font-medium text-brand-700">
            <span class="h-2 w-2 rounded-full bg-brand-500"></span>
            Teacher web panel coming soon
        </span>
    </main>
</body>
</html>
