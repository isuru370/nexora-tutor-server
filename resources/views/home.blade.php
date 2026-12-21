@php
    $phone = config('services.nexora.contact_phone');
    $email = config('services.nexora.admin_email') ?: 'info@nexorait.lk';
    $playUrl = config('services.nexora.play_url');
    $smsRate = number_format(\App\Services\Sms\SmsCredits::rate(), 2);
    $call = $phone ? '+94'.ltrim(preg_replace('/\D/', '', $phone), '0') : null;

    $features = [
        ['M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 3.75 9.375v-4.5ZM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 0 1-1.125-1.125v-4.5ZM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 13.5 9.375v-4.5Z M6.75 6.75h.75v.75h-.75v-.75ZM6.75 16.5h.75v.75h-.75v-.75ZM16.5 6.75h.75v.75h-.75v-.75ZM13.5 13.5h.75v.75h-.75v-.75ZM13.5 19.5h.75v.75h-.75v-.75ZM19.5 13.5h.75v.75h-.75v-.75ZM19.5 19.5h.75v.75h-.75v-.75ZM16.5 16.5h.75v.75h-.75v-.75Z',
            'QR attendance', 'Scan the student ID card with the phone camera. Attendance is marked with a voice message, and you see at once if the fee is paid.'],
        ['M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z',
            'Class fees & receipts', 'Monthly or per-day fees, discounts and free cards. Pay many classes in one receipt. The parent gets the receipt by SMS.'],
        ['M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z',
            'Students & ID cards', 'Register students with a photo, add them to classes, take the admission fee and print QR ID cards.'],
        ['M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5',
            'Class schedule', 'Your week of classes. Add an extra day or cancel a class, and parents are told by SMS.'],
        ['M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z',
            'Reports', 'Class attendance & fees, unpaid students, monthly and daily income, expenses and profit. Share as PDF or Excel.'],
        ['M2.25 12.76c0 1.6 1.123 2.994 2.707 3.227 1.087.16 2.185.283 3.293.369V21l4.076-4.076a1.526 1.526 0 0 1 1.037-.443 48.282 48.282 0 0 0 5.68-.494c1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0 0 12 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018Z',
            'SMS with your own name', 'Messages to parents come from your own Sender ID (e.g. "SAMANSIR"). Top up and pay only Rs '.$smsRate.' per SMS.'],
        ['M10.5 6a7.5 7.5 0 1 0 7.5 7.5h-7.5V6Z M13.5 10.5H21A7.5 7.5 0 0 0 13.5 3v7.5Z',
            'Institute share', 'Teaching at an institute that keeps a share? Set your % for the class. Every fee is split, and your real income is shown.'],
        ['M8.288 15.038a5.25 5.25 0 0 1 7.424 0M5.106 11.856c3.807-3.808 9.98-3.808 13.788 0M1.924 8.674c5.565-5.565 14.587-5.565 20.152 0M12.53 18.22l-.53.53-.53-.53a.75.75 0 0 1 1.06 0Z',
            'Works without internet', 'Mark attendance and add students with no signal. Everything is sent when the phone is online again.'],
        ['M9 17.25v1.007a3 3 0 0 1-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0 1 15 18.257V17.25m6-12V15a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 15V5.25m18 0A2.25 2.25 0 0 0 18.75 3H5.25A2.25 2.25 0 0 0 3 5.25m18 0V12a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 12V5.25',
            'Phone and computer', 'Use the Android app in class and this website at home. One account, the same data, backed up every day.'],
    ];
@endphp
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nexora Tutor · Classes, QR attendance and fees for private tutors</title>
    <meta name="description" content="Nexora Tutor helps private tutors in Sri Lanka run their classes: QR attendance, class fees and SMS receipts, students, schedule and reports. Android app and website.">
    <meta property="og:title" content="Nexora Tutor">
    <meta property="og:description" content="Classes, QR attendance, fees and SMS receipts for private tutors.">
    <meta property="og:image" content="{{ asset('images/home/scan.webp') }}">
    <link rel="icon" href="{{ asset('images/nexora-logo.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-white font-sans text-navy-900 antialiased">

{{-- ---------- Top bar ---------- --}}
<header class="sticky top-0 z-30 border-b border-navy-100/70 bg-white/90 backdrop-blur">
    <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6">
        <a href="{{ route('home') }}" class="flex items-center gap-2.5">
            <img src="{{ asset('images/nexora-logo.png') }}" alt="" class="h-9 w-auto">
            <span class="text-lg font-bold tracking-tight">Nexora <span class="text-brand-600">Tutor</span></span>
        </a>
        <nav class="hidden items-center gap-7 text-sm font-medium text-navy-500 md:flex">
            <a href="#features" class="hover:text-navy-900">Features</a>
            <a href="#start" class="hover:text-navy-900">How to start</a>
            <a href="#sms" class="hover:text-navy-900">SMS</a>
            <a href="#contact" class="hover:text-navy-900">Contact</a>
        </nav>
        <a href="{{ route('login') }}" class="rounded-xl bg-navy-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-navy-700">
            Log in
        </a>
    </div>
</header>

{{-- ---------- Hero ---------- --}}
<section class="relative overflow-hidden bg-navy-950 text-white">
    <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(60%_60%_at_80%_20%,rgb(54_195_215/0.28),transparent_70%)]"></div>
    <div class="relative mx-auto grid max-w-6xl items-center gap-12 px-4 pt-14 pb-0 sm:px-6 lg:grid-cols-2 lg:pt-20">
        <div class="pb-6 lg:pb-20">
            <span class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-semibold text-brand-300 ring-1 ring-white/15">
                For private tutors in Sri Lanka
            </span>
            <h1 class="mt-5 text-4xl font-extrabold leading-tight tracking-tight sm:text-5xl">
                Run your classes<br>from your <span class="text-brand-400">phone</span>.
            </h1>
            <p class="mt-5 max-w-xl text-lg text-white/75">
                QR attendance, class fees and SMS receipts, students, your weekly schedule and income reports.
                All in one app and website.
            </p>
            <div class="mt-8 flex flex-wrap gap-3">
                <a href="{{ route('login') }}" class="rounded-xl bg-brand-500 px-6 py-3.5 text-base font-bold text-navy-950 shadow-lg shadow-brand-500/20 hover:bg-brand-400">
                    Log in or register
                </a>
                @if ($playUrl)
                    <a href="{{ $playUrl }}" rel="noopener" class="flex items-center gap-2 rounded-xl bg-white/10 px-5 py-3.5 text-base font-semibold ring-1 ring-white/20 hover:bg-white/15">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3.6 1.8 13.4 12l-9.8 10.2c-.4-.2-.6-.6-.6-1.1V2.9c0-.5.2-.9.6-1.1Zm11 11.4 2.4 2.4-11.4 6.5 9-8.9Zm3.6-4.2 3 1.7c.8.5.8 1.8 0 2.3l-3 1.7-2.7-2.7 2.7-3Zm-1.2-.6-2.4 2.4-9-8.9L17 8.4Z"/></svg>
                        Get the Android app
                    </a>
                @endif
            </div>
            <p class="mt-4 text-sm text-white/55">Enter your mobile number. New here? You are registered with the same code.</p>
        </div>

        <div class="relative flex justify-center gap-4 self-end lg:justify-end">
            <img src="{{ asset('images/home/scan.webp') }}" alt="Scanning a student ID card for attendance"
                 class="w-56 drop-shadow-2xl sm:w-64">
            <img src="{{ asset('images/home/dashboard.webp') }}" alt="The tutor's dashboard"
                 class="hidden w-56 translate-y-12 drop-shadow-2xl sm:block sm:w-64">
        </div>
    </div>
</section>

{{-- ---------- Features ---------- --}}
<section id="features" class="scroll-mt-16 bg-surface py-20">
    <div class="mx-auto max-w-6xl px-4 sm:px-6">
        <div class="max-w-2xl">
            <p class="text-sm font-bold tracking-wider text-brand-700 uppercase">Features</p>
            <h2 class="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl">Everything a tutor does, in one place</h2>
            <p class="mt-3 text-lg text-navy-500">No more books, Excel sheets or paper receipts.</p>
        </div>

        <div class="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($features as [$icon, $title, $text])
                <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-navy-100">
                    <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-50 text-brand-700 ring-1 ring-brand-100">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/>
                        </svg>
                    </div>
                    <h3 class="mt-4 text-lg font-bold">{{ $title }}</h3>
                    <p class="mt-1.5 text-navy-500">{{ $text }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ---------- A closer look ---------- --}}
<section class="py-20">
    <div class="mx-auto max-w-6xl px-4 sm:px-6">
        <div class="max-w-2xl">
            <p class="text-sm font-bold tracking-wider text-brand-700 uppercase">The app</p>
            <h2 class="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl">Made for the class room</h2>
            <p class="mt-3 text-lg text-navy-500">Big buttons, clear colours, and it talks to you while you scan.</p>
        </div>
        <div class="mt-12 grid grid-cols-2 gap-5 md:grid-cols-4">
            @foreach ([['fees', 'Collect fees in seconds', 'Many classes, one receipt'], ['unpaid', 'Present, but not paid?', 'See them every day'], ['report', 'Monthly class reports', 'Share as PDF'], ['schedule', 'Your week of classes', 'Add or cancel a day']] as [$img, $title, $text])
                <figure class="overflow-hidden rounded-3xl bg-white ring-1 ring-navy-100">
                    <div class="bg-gradient-to-b from-brand-50 to-navy-50 px-5 pt-6">
                        <img src="{{ asset('images/home/'.$img.'.webp') }}" alt="{{ $title }}" loading="lazy" class="mx-auto block w-full max-w-60 drop-shadow-xl">
                    </div>
                    <figcaption class="border-t border-navy-100 px-4 py-4">
                        <div class="font-bold">{{ $title }}</div>
                        <div class="text-sm text-navy-500">{{ $text }}</div>
                    </figcaption>
                </figure>
            @endforeach
        </div>
    </div>
</section>

{{-- ---------- How to start ---------- --}}
<section id="start" class="scroll-mt-16 bg-surface py-20">
    <div class="mx-auto max-w-6xl px-4 sm:px-6">
        <div class="max-w-2xl">
            <p class="text-sm font-bold tracking-wider text-brand-700 uppercase">How to start</p>
            <h2 class="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl">Ready in a few minutes</h2>
        </div>
        <ol class="mt-12 grid gap-5 md:grid-cols-3">
            @foreach ([
                ['Log in with your mobile', 'Enter your number and the 6-digit code we send by SMS. Already using the app? You go straight to your account.'],
                ['Fill in your profile', 'New tutors add their name, class name and subjects once. Your account is checked and switched on by NexoraIT.'],
                ['Add classes and students', 'Create your classes with fees and times, register students, print ID cards and start scanning.'],
            ] as $i => [$title, $text])
                <li class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-navy-100">
                    <span class="flex h-10 w-10 items-center justify-center rounded-full bg-navy-900 text-lg font-bold text-white">{{ $i + 1 }}</span>
                    <h3 class="mt-4 text-lg font-bold">{{ $title }}</h3>
                    <p class="mt-1.5 text-navy-500">{{ $text }}</p>
                </li>
            @endforeach
        </ol>
        <div class="mt-10">
            <a href="{{ route('login') }}" class="inline-block rounded-xl bg-navy-900 px-6 py-3.5 font-bold text-white hover:bg-navy-700">Log in or register →</a>
        </div>
    </div>
</section>

{{-- ---------- SMS ---------- --}}
<section id="sms" class="scroll-mt-16 py-20">
    <div class="mx-auto grid max-w-6xl items-center gap-10 px-4 sm:px-6 lg:grid-cols-2">
        <div>
            <p class="text-sm font-bold tracking-wider text-brand-700 uppercase">SMS to parents</p>
            <h2 class="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl">Parents know, without a phone call</h2>
            <ul class="mt-6 space-y-3 text-navy-700">
                <li class="flex gap-3"><span class="mt-1 text-brand-600">✓</span> Fee receipts, attendance and class changes by SMS</li>
                <li class="flex gap-3"><span class="mt-1 text-brand-600">✓</span> Sent from your own Sender ID, with your class name</li>
                <li class="flex gap-3"><span class="mt-1 text-brand-600">✓</span> Top up by bank transfer, upload the slip in the app</li>
                <li class="flex gap-3"><span class="mt-1 text-brand-600">✓</span> Turn each kind of SMS on or off in Settings</li>
            </ul>
        </div>
        <div class="rounded-3xl bg-navy-950 p-8 text-white">
            <div class="text-sm font-medium text-white/60">Price per SMS</div>
            <div class="mt-1 text-5xl font-extrabold tracking-tight">Rs {{ $smsRate }}</div>
            <div class="mt-6 grid grid-cols-2 gap-3 text-sm">
                @foreach ([1000, 2000] as $amount)
                    <div class="rounded-2xl bg-white/10 p-4 ring-1 ring-white/15">
                        <div class="text-white/60">Top up Rs {{ number_format($amount) }}</div>
                        <div class="mt-1 text-xl font-bold text-brand-300">{{ number_format(\App\Services\Sms\SmsCredits::smsFor($amount)) }} SMS</div>
                    </div>
                @endforeach
            </div>
            <p class="mt-5 text-sm text-white/55">Your login codes are free. You only pay for SMS sent to parents.</p>
        </div>
    </div>
</section>

{{-- ---------- Contact / footer ---------- --}}
<section id="contact" class="scroll-mt-16 bg-navy-950 py-16 text-white">
    <div class="mx-auto max-w-6xl px-4 text-center sm:px-6">
        <h2 class="text-3xl font-extrabold tracking-tight">Questions? Talk to us.</h2>
        <p class="mt-3 text-white/70">We help you set up your classes.</p>
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            @if ($call)
                <a href="tel:{{ $call }}" class="rounded-xl bg-white/10 px-5 py-3 font-semibold ring-1 ring-white/20 hover:bg-white/15">📞 {{ $phone }}</a>
                <a href="https://wa.me/{{ ltrim($call, '+') }}" rel="noopener" class="rounded-xl bg-white/10 px-5 py-3 font-semibold ring-1 ring-white/20 hover:bg-white/15">💬 WhatsApp</a>
            @endif
            <a href="mailto:{{ $email }}" class="rounded-xl bg-white/10 px-5 py-3 font-semibold ring-1 ring-white/20 hover:bg-white/15">✉️ {{ $email }}</a>
        </div>
        <a href="{{ route('login') }}" class="mt-10 inline-block rounded-xl bg-brand-500 px-6 py-3.5 font-bold text-navy-950 hover:bg-brand-400">Log in or register</a>
    </div>
</section>

<footer class="bg-navy-950 pb-8 text-sm text-white/50">
    <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 border-t border-white/10 px-4 pt-6 sm:px-6">
        <span>© {{ now()->year }} NexoraIT · Nexora Tutor</span>
        <span class="flex gap-5">
            <a href="{{ route('privacy') }}" class="hover:text-white">Privacy policy</a>
            <a href="{{ route('delete-account') }}" class="hover:text-white">Delete account</a>
        </span>
    </div>
</footer>

</body>
</html>
