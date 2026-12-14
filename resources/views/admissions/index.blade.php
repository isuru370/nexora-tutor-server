@php
    $input = 'w-full rounded-xl border-0 bg-surface px-3.5 py-2.5 ring-1 ring-navy-100 focus:bg-white focus:ring-2 focus:ring-brand-500';
    $types = [
        \App\Models\Admission::NEW_STUDENT => ['New student', 'Paid once when a student joins (normal fee or an offer). Shows when you register a student.', 'bg-brand-50 text-brand-700', 'M15 19a6 6 0 0 0-12 0M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM19 8v6M22 11h-6'],
        \App\Models\Admission::CARD_REPLACE => ['Card replace', 'Paid when a lost or damaged card is replaced. Shows in Replace card.', 'bg-amber-50 text-amber-700', 'M3 6h18v12H3zM3 10h18M7 15h3'],
    ];
    $grouped = $admissions->groupBy(fn ($a) => $a->type ?: \App\Models\Admission::NEW_STUDENT);
@endphp

<x-layouts.app title="Admissions · Nexora Tutor">
    <h1 class="text-2xl font-bold tracking-tight">Admissions</h1>
    <p class="mt-1 text-navy-500">Fees a student pays when joining, and the fee for a new card.</p>

    {{-- Add --}}
    <form method="POST" action="{{ route('admissions.store') }}" class="panel mt-6 p-5" x-data="{ type: @js(old('type', \App\Models\Admission::NEW_STUDENT)) }">
        @csrf
        <h2 class="font-semibold">Add</h2>
        <div class="mt-3 grid gap-2 sm:grid-cols-2">
            @foreach ($types as $key => [$label, $help, $chip, $icon])
                <label class="flex cursor-pointer items-start gap-3 rounded-2xl p-3 ring-1 transition"
                       :class="type === @js($key) ? 'bg-brand-50/60 ring-2 ring-brand-500' : 'bg-white ring-navy-100 hover:ring-brand-300'">
                    <input type="radio" name="type" value="{{ $key }}" x-model="type" class="sr-only">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl {{ $chip }}">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                    </span>
                    <span>
                        <span class="block text-sm font-semibold">{{ $label }}</span>
                        <span class="text-xs text-navy-500">{{ $help }}</span>
                    </span>
                </label>
            @endforeach
        </div>
        @error('type', 'add') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror

        <div class="mt-3 flex flex-wrap items-start gap-2">
            <div class="min-w-48 flex-1">
                <input name="name" value="{{ old('name') }}" maxlength="100" class="{{ $input }}"
                       :placeholder="type === @js(\App\Models\Admission::CARD_REPLACE) ? 'Card replace fee' : 'Student Register Admission'">
                @error('name', 'add') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <div class="w-40">
                <input name="amount" type="number" step="0.01" min="0" value="{{ old('amount') }}" placeholder="Rs. 500" class="{{ $input }}">
                @error('amount', 'add') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <button class="btn-primary">Add</button>
        </div>
    </form>

    {{-- Lists by type --}}
    @foreach ($types as $key => [$label, $help, $chip, $icon])
        @php $list = $grouped->get($key, collect()); @endphp
        <section class="mt-8">
            <div class="mb-3 flex items-center gap-2">
                <span class="chip {{ $chip }}">{{ $label }}</span>
                <span class="text-sm text-navy-500">{{ $list->count() }}</span>
            </div>
            <div class="space-y-3">
                @forelse ($list as $a)
                    @php $bag = 'edit'.$a->id; @endphp
                    <form method="POST" action="{{ route('admissions.update', $a->id) }}"
                          @class(['panel flex flex-wrap items-center gap-3 p-4', 'opacity-60' => ! $a->is_active])>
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
                        <select name="type" class="rounded-xl border-0 bg-surface py-2.5 pr-9 pl-3 text-sm font-medium ring-1 ring-navy-100 focus:ring-2 focus:ring-brand-500">
                            @foreach ($types as $k => [$l])
                                <option value="{{ $k }}" @selected(($a->type ?: \App\Models\Admission::NEW_STUDENT) === $k)>{{ $l }}</option>
                            @endforeach
                        </select>
                        <label class="flex items-center gap-2 text-sm font-medium">
                            <input type="checkbox" name="is_active" value="1" @checked($a->is_active) class="h-4 w-4 rounded">
                            Active
                        </label>
                        <button class="btn-light !py-2">Save</button>
                    </form>
                @empty
                    <p class="panel p-6 text-center text-sm text-navy-500">No {{ strtolower($label) }} fee yet. Add one above.</p>
                @endforelse
            </div>
        </section>
    @endforeach
</x-layouts.app>
