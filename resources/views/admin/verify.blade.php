<x-layouts.guest title="Admin check · Nexora">
    <h1 class="text-2xl font-semibold">Nexora admin</h1>
    <p class="mt-2 text-navy-500">For safety, enter the 6-digit code we sent to <span class="font-medium text-navy-900">{{ $email ?: 'your email' }}</span>.</p>

    @if ($sendError)
        <div class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">{{ $sendError }}</div>
    @endif
    @if (session('status'))
        <div class="mt-4 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-700 ring-1 ring-emerald-200">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('admin.verify') }}" class="mt-8 space-y-5">
        @csrf
        <input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus placeholder="000000"
               class="w-full rounded-xl px-4 py-3 text-center text-3xl font-semibold tracking-[0.5em] ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500">
        @error('code') <p class="text-sm text-red-600">{{ $message }}</p> @enderror

        <button class="w-full rounded-xl bg-navy-900 px-4 py-3 font-semibold text-white hover:bg-navy-700">Open admin panel</button>
    </form>

    <form method="POST" action="{{ route('admin.verify.send') }}" class="mt-4 text-center">
        @csrf
        <button class="text-sm font-medium text-brand-700 hover:underline">Send the code again</button>
    </form>
</x-layouts.guest>
