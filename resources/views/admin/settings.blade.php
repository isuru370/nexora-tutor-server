<x-layouts.app title="SMS prices · Admin">
    <h1 class="text-2xl font-semibold">SMS prices &amp; bank</h1>
    <p class="mt-1 text-navy-500">Tutors see these prices and this bank account before they ask for an SMS sender ID.</p>

    <form method="POST" action="{{ route('admin.settings.save') }}" class="mt-6 max-w-lg space-y-6">
        @csrf
        @method('PUT')

        @foreach (['money' => 'Prices', 'text' => 'Bank account for the sender ID fee'] as $type => $heading)
            <section class="space-y-4 rounded-2xl bg-white p-6 ring-1 ring-navy-100">
                <h2 class="font-semibold">{{ $heading }}</h2>
                @foreach ($fields as $key => [$label, , $fieldType])
                    @continue($fieldType !== $type)
                    <div>
                        <label for="{{ $key }}" class="block text-sm font-medium">{{ $label }}</label>
                        <input id="{{ $key }}" name="{{ $key }}" value="{{ old($key, $values[$key]) }}" placeholder="Not set"
                               @if ($type === 'money') type="number" step="0.01" min="0" @else maxlength="100" @endif
                               class="mt-1.5 w-full rounded-xl px-3.5 py-2.5 ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500">
                        @error($key) <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </section>
        @endforeach

        <button class="w-full rounded-xl bg-navy-900 px-4 py-3 font-semibold text-white hover:bg-navy-700">Save</button>
    </form>
</x-layouts.app>
