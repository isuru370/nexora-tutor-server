<x-layouts.app title="SMS prices · Admin">
    <h1 class="text-2xl font-semibold">SMS prices</h1>
    <p class="mt-1 text-navy-500">Tutors see these prices before they ask for an SMS sender name.</p>

    <form method="POST" action="{{ route('admin.settings.save') }}" class="mt-6 max-w-lg space-y-4 rounded-2xl bg-white p-6 ring-1 ring-navy-100">
        @csrf
        @method('PUT')

        @foreach ($fields as $key => [$label])
            <div>
                <label for="{{ $key }}" class="block text-sm font-medium">{{ $label }}</label>
                <input id="{{ $key }}" name="{{ $key }}" type="number" step="0.01" min="0" value="{{ old($key, $values[$key]) }}"
                       placeholder="Not set" class="mt-1.5 w-full rounded-xl px-3.5 py-2.5 ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500">
                @error($key) <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
        @endforeach

        <button class="w-full rounded-xl bg-navy-900 px-4 py-3 font-semibold text-white hover:bg-navy-700">Save prices</button>
    </form>
</x-layouts.app>
