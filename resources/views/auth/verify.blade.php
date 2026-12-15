<x-layouts.guest title="Enter the code · Nexora Tutor">
    <h1 class="text-2xl font-bold tracking-tight text-navy-900">Enter the code</h1>
    <p class="mt-2 text-navy-500">We sent a 6-digit code to {{ $mobile }}.</p>

    <form method="POST" action="{{ route('login.verify') }}" class="mt-8 space-y-5">
        @csrf

        <div>
            <label for="code" class="sr-only">Code</label>
            <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus
                   placeholder="000000"
                   class="w-full rounded-xl px-4 py-3 text-center text-3xl font-semibold tracking-[0.5em] ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500">
            @error('code')
                <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <button class="w-full rounded-xl bg-navy-900 px-4 py-3 font-semibold text-white hover:bg-navy-700">
            Log in
        </button>
    </form>

    <div class="mt-6 flex justify-between text-sm">
        <a href="{{ route('login') }}" class="font-medium text-brand-700 hover:underline">Change number</a>
        <form method="POST" action="{{ route('login') }}">
            @csrf
            <input type="hidden" name="mobile" value="{{ $mobile }}">
            <button class="font-medium text-brand-700 hover:underline">Send the code again</button>
        </form>
    </div>
</x-layouts.guest>
