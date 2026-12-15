@php
    $canSms = $tenant->canSendSms();
    $minutes = [0, 15, 30, 45, 60, 90, 120, 180];
    $minText = fn (int $m) => $m === 0 ? '0 minutes' : ($m % 60 === 0 ? ($m === 60 ? '1 hour' : ($m / 60).' hours') : ($m > 60 ? intdiv($m, 60).' h '.($m % 60).' min' : $m.' minutes'));
    $clock = fn (int $mins) => \Carbon\Carbon::today()->addMinutes(max(0, min(1439, $mins)))->format('g:i A');
    $sms = [
        'sms_receipts' => ['Receipts', 'Receipt number and amount after a payment.', 'M9 14l2 2 4-4M7 3h10l2 3v15l-3-2-2 2-2-2-2 2-2-2-3 2V6z'],
        'sms_attendance' => ['Attendance', 'When the student comes to class.', 'M16 11a4 4 0 1 0-8 0 4 4 0 0 0 8 0zM4 20a8 8 0 0 1 16 0'],
        'sms_class_fee' => ['Class fees', 'When a class fee is paid.', 'M3 7h18v10H3zM7 12h.01M17 12h.01M12 14a2 2 0 1 0 0-4 2 2 0 0 0 0 4z'],
        'sms_schedule' => ['Class day changes', 'When a class day is moved or cancelled.', 'M7 3v3M17 3v3M4 8h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z'],
    ];
@endphp

<x-layouts.app title="Settings · Nexora Tutor">
    <h1 class="text-2xl font-bold tracking-tight text-navy-900">Settings</h1>
    <p class="mt-1 text-navy-500">Saved at once when you change something.</p>

    @if ($errors->any())
        <div class="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-700 ring-1 ring-red-200">{{ $errors->first() }}</div>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-2">

        {{-- ---------- Attendance ---------- --}}
        <form method="POST" action="{{ route('settings.update') }}" class="panel p-6">
            @csrf
            @method('PUT')
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12 7v5l3 2M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z"/></svg>
                </span>
                <div>
                    <h2 class="font-semibold">Attendance time</h2>
                    <p class="text-xs text-navy-500">When a card can be marked for a class.</p>
                </div>
            </div>

            <div class="mt-5 flex items-center justify-between gap-4 rounded-2xl bg-surface p-4">
                <span>
                    <span class="block font-semibold">No time limit</span>
                    <span class="text-sm text-navy-500">Any time on the class day.</span>
                </span>
                <button name="attendance_no_time_limit" value="{{ $tenant->attendance_no_time_limit ? 0 : 1 }}" role="switch" aria-checked="{{ $tenant->attendance_no_time_limit ? 'true' : 'false' }}"
                        @class(['relative h-7 w-12 shrink-0 rounded-full transition', 'bg-brand-600' => $tenant->attendance_no_time_limit, 'bg-navy-100' => ! $tenant->attendance_no_time_limit])>
                    <span @class(['absolute top-0.5 left-0.5 h-6 w-6 rounded-full bg-white shadow transition', 'translate-x-5' => $tenant->attendance_no_time_limit])></span>
                </button>
            </div>

            @unless ($tenant->attendance_no_time_limit)
                <div class="mt-4 grid grid-cols-2 gap-3">
                    <label class="block">
                        <span class="text-sm font-medium text-navy-700">Open before the class</span>
                        <select name="attendance_before_minutes" onchange="this.form.submit()"
                                class="mt-1 block w-full rounded-xl border-0 bg-surface py-2.5 pr-9 pl-3 font-medium ring-1 ring-navy-100 focus:ring-2 focus:ring-brand-500">
                            @foreach (collect([...$minutes, (int) $tenant->attendance_before_minutes])->unique()->sort() as $m)
                                <option value="{{ $m }}" @selected((int) $tenant->attendance_before_minutes === $m)>{{ $minText($m) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block">
                        <span class="text-sm font-medium text-navy-700">Stay open after</span>
                        <select name="attendance_after_minutes" onchange="this.form.submit()"
                                class="mt-1 block w-full rounded-xl border-0 bg-surface py-2.5 pr-9 pl-3 font-medium ring-1 ring-navy-100 focus:ring-2 focus:ring-brand-500">
                            @foreach (collect([...$minutes, (int) $tenant->attendance_after_minutes])->unique()->sort() as $m)
                                <option value="{{ $m }}" @selected((int) $tenant->attendance_after_minutes === $m)>{{ $minText($m) }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <p class="mt-3 rounded-xl bg-brand-50/60 px-3 py-2 text-sm text-navy-700">
                    Example: a <b>4:00 PM – 6:00 PM</b> class opens at
                    <b>{{ $clock(16 * 60 - (int) $tenant->attendance_before_minutes) }}</b> and closes at
                    <b>{{ $clock(18 * 60 + (int) $tenant->attendance_after_minutes) }}</b>.
                </p>
            @endunless
        </form>

        {{-- ---------- Voice (this browser) ---------- --}}
        <div class="panel p-6" x-data="voiceSettings">
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M11 5 6 9H2v6h4l5 4zM15.5 8.5a5 5 0 0 1 0 7M19 5a10 10 0 0 1 0 14"/></svg>
                </span>
                <div>
                    <h2 class="font-semibold">Voice</h2>
                    <p class="text-xs text-navy-500">Speaks after a scan · this computer only</p>
                </div>
            </div>

            <template x-if="!supported">
                <p class="mt-5 rounded-2xl bg-amber-50 p-4 text-sm text-amber-800">This browser cannot speak. Use Chrome or Edge.</p>
            </template>

            <template x-if="supported">
                <div>
                    <div class="mt-5 flex items-center justify-between gap-4 rounded-2xl bg-surface p-4">
                        <span>
                            <span class="block font-semibold">Speak after a scan</span>
                            <span class="text-sm text-navy-500">The name, then “පැමිණීම සටහන් කළා”.</span>
                        </span>
                        <button type="button" role="switch" :aria-checked="on" @click="toggle()"
                                class="relative h-7 w-12 shrink-0 rounded-full transition" :class="on ? 'bg-brand-600' : 'bg-navy-100'">
                            <span class="absolute top-0.5 left-0.5 h-6 w-6 rounded-full bg-white shadow transition" :class="on && 'translate-x-5'"></span>
                        </button>
                    </div>

                    <div x-show="on" class="mt-4">
                        <div class="flex items-center justify-between text-sm">
                            <span class="font-medium text-navy-700">Speed</span>
                            <span class="font-semibold text-brand-700" x-text="speed"></span>
                        </div>
                        <input type="range" min="0.6" max="1.4" step="0.2" x-model.number="rate" @change="saveRate()" class="mt-2 w-full accent-brand-600">

                        <div class="mt-4 flex flex-wrap items-center gap-3">
                            <button type="button" @click="test()" class="btn-light">
                                <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                Test
                            </button>
                            <span x-show="sinhala === true" class="chip bg-emerald-50 text-emerald-700">Sinhala voice ✓</span>
                            <span x-show="sinhala === false" class="text-xs text-amber-700">No Sinhala voice on this computer: English is used.</span>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        {{-- ---------- SMS ---------- --}}
        <form method="POST" action="{{ route('settings.update') }}" class="panel p-6">
            @csrf
            @method('PUT')
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M4 5h16v11H8l-4 4z"/></svg>
                </span>
                <div class="flex-1">
                    <h2 class="font-semibold">SMS to parents</h2>
                    <p class="text-xs text-navy-500">{{ $canSms ? 'Sent in your name: '.$tenant->sms_sender_name : 'Locked: you need an approved SMS Sender ID.' }}</p>
                </div>
                @unless ($canSms)
                    <svg class="h-5 w-5 text-navy-500" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M6 11h12v10H6zM8 11V7a4 4 0 0 1 8 0v4"/></svg>
                @endunless
            </div>

            <ul class="mt-4 divide-y divide-navy-50">
                @foreach ($sms as $key => [$label, $help, $icon])
                    @php $on = $canSms && $tenant->{$key}; @endphp
                    <li class="flex items-center gap-3 py-3">
                        <svg class="h-5 w-5 shrink-0 text-navy-500" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                        <span class="flex-1">
                            <span class="block text-sm font-semibold">{{ $label }}</span>
                            <span class="text-xs text-navy-500">{{ $help }}</span>
                        </span>
                        <button name="{{ $key }}" value="{{ $on ? 0 : 1 }}" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" @disabled(! $canSms)
                                @class(['relative h-7 w-12 shrink-0 rounded-full transition disabled:cursor-not-allowed disabled:opacity-50', 'bg-brand-600' => $on, 'bg-navy-100' => ! $on])>
                            <span @class(['absolute top-0.5 left-0.5 h-6 w-6 rounded-full bg-white shadow transition', 'translate-x-5' => $on])></span>
                        </button>
                    </li>
                @endforeach
            </ul>

            @unless ($canSms)
                @if (auth()->user()->isOwner())
                    <a href="{{ route('sender.show') }}" class="btn-primary mt-3">Get an SMS Sender ID &rarr;</a>
                @endif
            @endunless
        </form>

        {{-- ---------- Class fees ---------- --}}
        <form method="POST" action="{{ route('settings.update') }}" class="panel p-6">
            @csrf
            @method('PUT')
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M3 7h18v10H3zM7 12h.01M17 12h.01M12 14a2 2 0 1 0 0-4 2 2 0 0 0 0 4z"/></svg>
                </span>
                <div>
                    <h2 class="font-semibold">Class fees</h2>
                    <p class="text-xs text-navy-500">Monthly classes.</p>
                </div>
            </div>
            <div class="mt-5 flex items-center justify-between gap-4 rounded-2xl bg-surface p-4">
                <span>
                    <span class="block font-semibold">No attendance, no fee</span>
                    <span class="text-sm text-navy-500">A past month the student was never present is not counted as unpaid.</span>
                </span>
                <button name="payment_no_attendance" value="{{ $tenant->payment_no_attendance ? 0 : 1 }}" role="switch" aria-checked="{{ $tenant->payment_no_attendance ? 'true' : 'false' }}"
                        @class(['relative h-7 w-12 shrink-0 rounded-full transition', 'bg-brand-600' => $tenant->payment_no_attendance, 'bg-navy-100' => ! $tenant->payment_no_attendance])>
                    <span @class(['absolute top-0.5 left-0.5 h-6 w-6 rounded-full bg-white shadow transition', 'translate-x-5' => $tenant->payment_no_attendance])></span>
                </button>
            </div>
            <div class="mt-3 flex items-center justify-between gap-4 rounded-2xl bg-surface p-4">
                <span>
                    <span class="block font-semibold">Inactive after {{ \App\Services\Students\InactiveStudents::DAYS }} days</span>
                    <span class="text-sm text-navy-500">A student who does not come for {{ \App\Services\Students\InactiveStudents::DAYS }} days becomes inactive (not deleted). Scanning the card makes them active again.</span>
                </span>
                <button name="auto_inactive" value="{{ $tenant->auto_inactive ? 0 : 1 }}" role="switch" aria-checked="{{ $tenant->auto_inactive ? 'true' : 'false' }}"
                        @class(['relative h-7 w-12 shrink-0 rounded-full transition', 'bg-brand-600' => $tenant->auto_inactive, 'bg-navy-100' => ! $tenant->auto_inactive])>
                    <span @class(['absolute top-0.5 left-0.5 h-6 w-6 rounded-full bg-white shadow transition', 'translate-x-5' => $tenant->auto_inactive])></span>
                </button>
            </div>
        </form>

        {{-- ---------- Receipts ---------- --}}
        <form method="POST" action="{{ route('settings.update') }}" class="panel p-6">
            @csrf
            @method('PUT')
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-700">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z"/></svg>
                </span>
                <div>
                    <h2 class="font-semibold">Receipts</h2>
                    <p class="text-xs text-navy-500">Printing on the app (Bluetooth printer).</p>
                </div>
            </div>
            <div class="mt-5 flex items-center justify-between gap-4 rounded-2xl bg-surface p-4">
                <span>
                    <span class="block font-semibold">Print receipts</span>
                    <span class="text-sm text-navy-500">ON: every receipt prints after a payment.</span>
                </span>
                <button name="print_receipts" value="{{ $tenant->print_receipts ? 0 : 1 }}" role="switch" aria-checked="{{ $tenant->print_receipts ? 'true' : 'false' }}"
                        @class(['relative h-7 w-12 shrink-0 rounded-full transition', 'bg-brand-600' => $tenant->print_receipts, 'bg-navy-100' => ! $tenant->print_receipts])>
                    <span @class(['absolute top-0.5 left-0.5 h-6 w-6 rounded-full bg-white shadow transition', 'translate-x-5' => $tenant->print_receipts])></span>
                </button>
            </div>
            <p class="mt-3 text-xs text-navy-500">On the web, every receipt page has a Print button.</p>
        </form>
    </div>
</x-layouts.app>
