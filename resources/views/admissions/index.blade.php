@php
    $input = 'w-full rounded-xl px-3 py-2 ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500';
@endphp

<x-layouts.app title="Admissions · Nexora Tutor">
    <h1 class="text-2xl font-semibold">Admissions</h1>
    <p class="mt-1 text-navy-500">What a new student pays when they join, e.g. Admission fee, Card fee. Only active ones show when you register a student.</p>

    {{-- Add --}}
    <form method="POST" action="{{ route('admissions.store') }}" class="mt-6 flex flex-wrap items-start gap-2 rounded-2xl bg-white p-5 ring-1 ring-navy-100">
        @csrf
        <div class="min-w-48 flex-1">
            <input name="name" value="{{ old('name') }}" placeholder="Admission fee" maxlength="100" class="{{ $input }}">
            @error('name', 'add') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        <div class="w-40">
            <input name="amount" type="number" step="0.01" min="0" value="{{ old('amount') }}" placeholder="Rs. 500" class="{{ $input }}">
            @error('amount', 'add') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        <button class="rounded-xl bg-navy-900 px-5 py-2 font-semibold text-white hover:bg-navy-700">Add</button>
    </form>

    {{-- List --}}
    <div class="mt-6 space-y-3">
        @forelse ($admissions as $a)
            @php $bag = 'edit'.$a->id; @endphp
            <form method="POST" action="{{ route('admissions.update', $a->id) }}"
                  @class(['flex flex-wrap items-center gap-3 rounded-2xl bg-white p-4 ring-1 ring-navy-100', 'opacity-60' => ! $a->is_active])>
                @csrf
                @method('PUT')
                <div class="min-w-48 flex-1">
                    <input name="name" value="{{ $a->name }}" maxlength="100" class="{{ $input }} font-medium">
                    @error('name', $bag) <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="w-36">
                    <input name="amount" type="number" step="0.01" min="0" value="{{ (float) $a->amount }}" class="{{ $input }}">
                    @error('amount', $bag) <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <label class="flex items-center gap-2 text-sm font-medium">
                    <input type="checkbox" name="is_active" value="1" @checked($a->is_active) class="h-4 w-4">
                    Active
                </label>
                <button class="rounded-xl px-4 py-2 text-sm font-semibold ring-1 ring-navy-100 hover:bg-navy-50">Save</button>
            </form>
        @empty
            <p class="rounded-2xl bg-white p-8 text-center text-navy-500 ring-1 ring-navy-100">No admissions yet. Add one above.</p>
        @endforelse
    </div>
</x-layouts.app>
