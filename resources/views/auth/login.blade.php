<x-layouts.guest title="Log in · Nexora Tutor">
    <h1 class="text-2xl font-bold tracking-tight text-navy-900">Welcome to Nexora Tutor</h1>
    <p class="mt-2 text-navy-500">Enter your mobile number. We will send you a code by SMS. New tutor? The same code registers you.</p>

    <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5">
        @csrf

        <div>
            <label for="mobile" class="block text-sm font-medium">Mobile number</label>
            <input id="mobile" name="mobile" type="tel" inputmode="tel" autocomplete="tel" autofocus
                   value="{{ old('mobile') }}" placeholder="077 123 4567"
                   class="mt-2 w-full rounded-xl border-navy-100 px-4 py-3 text-lg tracking-wide ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500">
            @error('mobile')
                <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <button class="w-full rounded-xl bg-navy-900 px-4 py-3 font-semibold text-white hover:bg-navy-700">
            Send code
        </button>
    </form>
</x-layouts.guest>
