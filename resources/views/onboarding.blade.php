<x-layouts.guest title="About you · Nexora Tutor">
    <h1 class="text-2xl font-semibold">Tell us about you</h1>
    <p class="mt-2 text-navy-500">Your students and parents will see these names in SMS and receipts.</p>

    <form method="POST" action="{{ route('onboarding') }}" class="mt-8 space-y-5">
        @csrf
        @method('PUT')

        @foreach ([
            ['name', 'Your name', 'Saman Perera', $user->name],
            ['business_name', 'Class name students know', 'Saman Sir Maths', $tenant->name],
            ['subject', 'Subject (optional)', 'Mathematics', $tenant->subject],
        ] as [$field, $label, $placeholder, $value])
            <div>
                <label for="{{ $field }}" class="block text-sm font-medium">{{ $label }}</label>
                <input id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $value) }}" placeholder="{{ $placeholder }}"
                       class="mt-2 w-full rounded-xl px-4 py-3 ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500">
                @error($field)
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
        @endforeach

        <button class="w-full rounded-xl bg-navy-900 px-4 py-3 font-semibold text-white hover:bg-navy-700">
            Continue
        </button>
    </form>
</x-layouts.guest>
