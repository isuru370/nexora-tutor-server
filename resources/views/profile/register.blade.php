<x-layouts.guest title="Register · Nexora Tutor">
    <h1 class="text-2xl font-bold tracking-tight text-navy-900">Create your account</h1>
    <p class="mt-2 text-navy-500">Your number {{ \App\Support\Phone::display(auth()->user()->mobile) }} is verified. What is your name?</p>

    <form method="POST" action="{{ route('register') }}" class="mt-8 space-y-5">
        @csrf
        @method('PUT')

        <div>
            <label for="name" class="block text-sm font-medium">Full name</label>
            <input id="name" name="name" value="{{ old('name') }}" autofocus placeholder="Saman Perera"
                   class="mt-2 w-full rounded-xl px-4 py-3 ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500">
            @error('name') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>

        <button class="w-full rounded-xl bg-navy-900 px-4 py-3 font-semibold text-white hover:bg-navy-700">Continue</button>
    </form>
</x-layouts.guest>
