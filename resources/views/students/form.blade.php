@php
    $editing = $student->exists;
    $input = 'mt-1.5 w-full rounded-xl px-3.5 py-2.5 ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500';
    $display = fn ($mobile) => $mobile ? '0'.substr($mobile, 2) : '';
@endphp

<x-layouts.app :title="($editing ? 'Edit student' : 'New student').' · Nexora Tutor'">
    <a href="{{ $editing ? route('students.show', $student->id) : route('students.index') }}" class="text-sm font-medium text-brand-700 hover:underline">&larr; Back</a>
    <h1 class="mt-3 text-2xl font-semibold">{{ $editing ? 'Edit '.$student->initial_name : 'New student' }}</h1>
    @if (! $editing && ($saved ?? null))
        <p class="mt-1 text-sm font-medium text-emerald-700">{{ $saved->initial_name }} ({{ $saved->card_number }}) saved. Add the next student below.</p>
    @endif

    <form method="POST" enctype="multipart/form-data"
          action="{{ $editing ? route('students.update', $student->id) : route('students.store') }}"
          class="mt-6 space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        @if ($errors->any())
            <div class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">Please check the fields marked in red.</div>
        @endif

        {{-- Main (same as the phone) --}}
        <section class="rounded-2xl bg-white p-5 ring-1 ring-navy-100 sm:p-6">
            <h2 class="font-semibold">Student</h2>

            <div class="mt-4 flex flex-col gap-6 sm:flex-row">
                {{-- Photo --}}
                <div x-data="{ preview: @js($student->hasPhoto() ? route('students.photo', $student->id).'?v='.$student->photo_updated_at->timestamp : null) }"
                     class="flex flex-col items-center gap-2">
                    <label class="relative block h-28 w-28 cursor-pointer overflow-hidden rounded-full bg-brand-50 ring-1 ring-navy-100 hover:ring-brand-500">
                        <img x-show="preview" :src="preview" alt="" class="h-full w-full object-cover">
                        <span x-show="!preview" class="flex h-full w-full items-center justify-center text-center text-xs font-medium text-brand-700">Add<br>photo</span>
                        <input type="file" name="photo" accept="image/*" class="hidden"
                               @change="const f = $event.target.files[0]; if (f) preview = URL.createObjectURL(f)">
                    </label>
                    <span class="text-xs text-navy-500">Optional</span>
                    @if ($editing && $student->hasPhoto())
                        <label class="flex items-center gap-1.5 text-xs text-red-600">
                            <input type="checkbox" name="remove_photo" value="1" class="rounded"> Remove photo
                        </label>
                    @endif
                    @error('photo') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="grid flex-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-sm font-medium">ID card number</label>
                        @if ($editing)
                            {{-- The card changes only with "Replace card" in the app --}}
                            <p class="mt-1.5 rounded-xl bg-navy-50 px-3.5 py-2.5 font-mono font-semibold">{{ $student->card_number }}</p>
                        @else
                            <input name="card_number" value="{{ old('card_number') }}" placeholder="From the printed QR card"
                                   class="{{ $input }} font-mono uppercase">
                        @endif
                        @error('card_number') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium">Name with initials</label>
                        <input name="initial_name" value="{{ old('initial_name', $student->initial_name) }}" placeholder="S. Perera" class="{{ $input }}">
                        @error('initial_name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium">Grade</label>
                        <input name="grade" list="grades" value="{{ old('grade', $student->grade?->name) }}" placeholder="11" class="{{ $input }}">
                        <datalist id="grades">
                            @foreach ($grades as $name) <option value="{{ $name }}"> @endforeach
                        </datalist>
                        @error('grade') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <span class="block text-sm font-medium">Gender</span>
                        <div class="mt-1.5 grid grid-cols-2 gap-2">
                            @foreach (['male' => 'Male', 'female' => 'Female'] as $value => $label)
                                <label class="cursor-pointer">
                                    <input type="radio" name="gender" value="{{ $value }}" class="peer sr-only" @checked(old('gender', $student->gender) === $value)>
                                    <span class="block rounded-xl px-3 py-2.5 text-center font-medium ring-1 ring-navy-100 peer-checked:bg-navy-900 peer-checked:text-white peer-checked:ring-navy-900">{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('gender') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-sm font-medium">Parent mobile <span class="text-navy-500">(SMS go here)</span></label>
                        <input name="guardian_mobile" type="tel" value="{{ old('guardian_mobile', $display($student->guardian_mobile)) }}" placeholder="077 123 4567" class="{{ $input }}">
                        @error('guardian_mobile') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>
        </section>

        {{-- More details (web) --}}
        <section class="rounded-2xl bg-white p-5 ring-1 ring-navy-100 sm:p-6">
            <h2 class="font-semibold">More details <span class="text-sm font-normal text-navy-500">(all optional)</span></h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                @foreach ([
                    ['full_name', 'Full name', 'Sandun Perera', 'text'],
                    ['birthday', 'Birthday', '', 'date'],
                    ['school', 'School', 'Royal College', 'text'],
                    ['nic', 'NIC', '', 'text'],
                    ['student_mobile', 'Student mobile', '077 123 4567', 'tel'],
                    ['whatsapp_mobile', 'WhatsApp', '077 123 4567', 'tel'],
                    ['email', 'Email', '', 'email'],
                    ['address', 'Address', '', 'text'],
                ] as [$field, $label, $placeholder, $type])
                    @php
                        $value = $student->{$field};
                        if ($field === 'birthday') $value = $value?->toDateString();
                        if (str_ends_with($field, 'mobile')) $value = $display($value);
                    @endphp
                    <div @class(['sm:col-span-2' => $field === 'address'])>
                        <label class="block text-sm font-medium">{{ $label }}</label>
                        <input name="{{ $field }}" type="{{ $type }}" value="{{ old($field, $value) }}" placeholder="{{ $placeholder }}" class="{{ $input }}">
                        @error($field) <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </div>

            <h3 class="mt-6 text-sm font-semibold uppercase tracking-wide text-navy-500">Parent / guardian</h3>
            <div class="mt-2 grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-medium">Name</label>
                    <input name="guardian_name" value="{{ old('guardian_name', $student->guardian_name) }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="block text-sm font-medium">NIC</label>
                    <input name="guardian_nic" value="{{ old('guardian_nic', $student->guardian_nic) }}" class="{{ $input }}">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-sm font-medium">Note</label>
                    <textarea name="note" rows="2" class="{{ $input }}">{{ old('note', $student->note) }}</textarea>
                </div>
            </div>
        </section>

        <div class="flex justify-end gap-3">
            <a href="{{ $editing ? route('students.show', $student->id) : route('students.index') }}" class="rounded-xl px-5 py-3 font-medium text-navy-500 hover:bg-navy-100">Cancel</a>
            <button class="rounded-xl bg-navy-900 px-6 py-3 font-semibold text-white hover:bg-navy-700">Save student</button>
        </div>
    </form>

    @if (! $editing && ($saved ?? null))
        @include('students._after_save')
    @endif
</x-layouts.app>
