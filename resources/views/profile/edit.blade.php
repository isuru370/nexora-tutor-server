@php
    $input = 'mt-1.5 w-full rounded-xl px-3.5 py-2.5 ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500';
    $firstTime = $stage === \App\Support\TutorStage::PROFILE;
    $local = fn ($m) => $m ? '0'.substr($m, 2) : '';
@endphp

<x-layouts.app title="My profile · Nexora Tutor">
    <h1 class="text-2xl font-bold tracking-tight text-navy-900">{{ $firstTime ? 'Complete your profile' : 'My profile' }}</h1>
    <p class="mt-1 text-navy-500">
        @if ($firstTime)
            After you save, Nexora will check your profile and approve your account.
        @elseif ($stage === \App\Support\TutorStage::PENDING)
            Your account is waiting for Nexora to approve it.
        @else
            Students and parents see these details in SMS and receipts.
        @endif
    </p>

    @if ($errors->any() && ! $errors->has('email_code'))
        <div class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">Please check the fields marked in red.</div>
    @endif

    <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="mt-6 space-y-6">
        @csrf
        @method('PUT')

        {{-- Photo + logo --}}
        <section class="grid gap-6 panel p-5 sm:grid-cols-2 sm:p-6">
            @foreach ([
                ['photo', 'Profile photo', $photo ? route('profile.photo').'?v='.$photo->version() : null, 'rounded-full'],
                ['logo', 'Class logo', $logo ? route('profile.logo').'?v='.$logo->version() : null, 'rounded-2xl'],
            ] as [$field, $label, $url, $shape])
                <div x-data="{ preview: @js($url), remove: false }" class="flex items-center gap-4">
                    <label class="relative block h-24 w-24 shrink-0 cursor-pointer overflow-hidden {{ $shape }} bg-brand-50 ring-1 ring-navy-100 hover:ring-brand-500">
                        <img x-show="preview && !remove" :src="preview" alt="" class="h-full w-full {{ $field === 'logo' ? 'object-contain p-1' : 'object-cover' }}">
                        <span x-show="!preview || remove" class="flex h-full w-full items-center justify-center text-xs font-medium text-brand-700">Add</span>
                        <input type="file" name="{{ $field }}" accept="image/*" class="hidden"
                               @change="const f = $event.target.files[0]; if (f) { preview = URL.createObjectURL(f); remove = false }">
                    </label>
                    <div>
                        <p class="font-medium">{{ $label }}</p>
                        <p class="text-xs text-navy-500">{{ $field === 'logo' ? 'Shown on receipts. PNG keeps a clear background.' : 'Optional' }}</p>
                        <template x-if="preview && !remove">
                            <button type="button" @click="remove = true" class="mt-1 text-xs font-medium text-red-600 hover:underline">Remove</button>
                        </template>
                        <input type="hidden" name="remove_{{ $field }}" :value="remove ? 1 : 0">
                        @error($field) <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>
            @endforeach
        </section>

        {{-- Details --}}
        <section class="panel p-5 sm:p-6">
            <h2 class="font-semibold">Details</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-medium">Full name</label>
                    <input name="name" value="{{ old('name', $user->name) }}" class="{{ $input }}">
                    @error('name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium">Class name students know</label>
                    <input name="business_name" value="{{ old('business_name', $tenant->name) }}" placeholder="Saman Sir Maths" class="{{ $input }}">
                    @error('business_name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium">Mobile (login)</label>
                    <p class="mt-1.5 rounded-xl bg-navy-50 px-3.5 py-2.5 text-navy-700">{{ \App\Support\Phone::display($user->mobile) }}</p>
                </div>
                <div>
                    <label class="block text-sm font-medium">WhatsApp <span class="text-navy-500">(optional)</span></label>
                    <input name="whatsapp" type="tel" value="{{ old('whatsapp', $local($user->whatsapp)) }}" placeholder="077 123 4567" class="{{ $input }}">
                    @error('whatsapp') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-sm font-medium">
                        Email
                        @if ($user->email && $user->email_verified_at)
                            <span class="ml-2 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">Verified</span>
                        @elseif ($user->email)
                            <span class="ml-2 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700">Not verified</span>
                        @endif
                    </label>
                    <input name="email" type="email" value="{{ old('email', $user->email) }}" placeholder="you@example.com" class="{{ $input }}">
                    @error('email') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    <p class="mt-1 text-xs text-navy-500">If you change it, you verify the new email again.</p>
                </div>
                <div>
                    <label class="block text-sm font-medium">Address <span class="text-navy-500">(optional)</span></label>
                    <input name="address" value="{{ old('address', $tenant->address) }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="block text-sm font-medium">Town <span class="text-navy-500">(optional)</span></label>
                    <input name="town" value="{{ old('town', $tenant->town) }}" placeholder="Gampaha" class="{{ $input }}">
                </div>

                {{-- Subjects / grades: type and press Enter --}}
                @foreach ([
                    ['subjects', 'Subjects you teach', 'Maths', $tenant->profile_subjects ?? []],
                    ['grades', 'Grades you teach', '11', $tenant->profile_grades ?? []],
                ] as [$field, $label, $placeholder, $values])
                    <div class="sm:col-span-2"
                         x-data="{ items: @js(old($field, $values)), text: '',
                                   add() { const t = this.text.trim(); if (t && !this.items.map(i => i.toLowerCase()).includes(t.toLowerCase())) this.items.push(t); this.text = ''; } }">
                        <label class="block text-sm font-medium">{{ $label }}</label>
                        <div class="mt-1.5 flex flex-wrap items-center gap-2 rounded-xl px-2.5 py-2 ring-1 ring-navy-100 focus-within:ring-2 focus-within:ring-brand-500">
                            <template x-for="(item, i) in items" :key="item">
                                <span class="inline-flex items-center gap-1 rounded-lg bg-brand-50 px-2.5 py-1 text-sm font-medium text-brand-700">
                                    <span x-text="{{ $field === 'grades' ? "'Grade ' + item" : 'item' }}"></span>
                                    <button type="button" @click="items.splice(i, 1)" class="text-brand-700/60 hover:text-brand-700">&times;</button>
                                    <input type="hidden" name="{{ $field }}[]" :value="item">
                                </span>
                            </template>
                            <input x-model="text" @keydown.enter.prevent="add()" @keydown.comma.prevent="add()" @blur="add()"
                                   placeholder="{{ $placeholder }} + Enter" class="min-w-32 flex-1 border-0 px-1 py-1 focus:outline-none">
                        </div>
                        @error($field) <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </div>
        </section>

        <div class="flex justify-end">
            <button class="rounded-xl bg-navy-900 px-6 py-3 font-semibold text-white hover:bg-navy-700">
                {{ $firstTime ? 'Save and send to Nexora' : 'Save profile' }}
            </button>
        </div>
    </form>

    {{-- Email code --}}
    @if ($user->email && ! $user->email_verified_at)
        <section class="mt-6 rounded-2xl bg-white p-5 ring-1 ring-amber-200 sm:p-6">
            <h2 class="font-semibold">Verify your email</h2>
            <p class="mt-1 text-sm text-navy-500">We send a 6-digit code to {{ $user->email }}.</p>
            <div class="mt-4 flex flex-wrap gap-3">
                <form method="POST" action="{{ route('profile.email.send') }}">
                    @csrf
                    <button class="rounded-xl px-4 py-2.5 font-medium ring-1 ring-navy-100 hover:bg-navy-50">
                        {{ session('email_code_sent') ? 'Send again' : 'Send code' }}
                    </button>
                </form>
                <form method="POST" action="{{ route('profile.email.verify') }}" class="flex gap-2">
                    @csrf
                    <input name="code" inputmode="numeric" maxlength="6" placeholder="000000"
                           class="w-36 rounded-xl px-3.5 py-2.5 text-center font-semibold tracking-[0.3em] ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500">
                    <button class="rounded-xl bg-brand-500 px-4 py-2.5 font-semibold text-white hover:bg-brand-600">Verify</button>
                </form>
            </div>
            @error('email_code') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
            @error('code') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
        </section>
    @endif

    {{-- SMS sender ID: own page --}}
    @if ($stage === \App\Support\TutorStage::READY && $user->isOwner() && $tenant->sms_sender_status !== 'approved')
        <a href="{{ route('sender.show') }}" class="mt-6 flex items-center gap-3 panel p-5 hover:ring-brand-500">
            <span class="flex-1">
                <span class="block font-semibold">SMS Sender ID</span>
                <span class="text-sm text-navy-500">දෙමාපියන්ට ඔබේ පන්තියේ නමින් SMS යවන්න. මිල ගණන් බලන්න.</span>
            </span>
            <span class="text-brand-700">&rarr;</span>
        </a>
    @endif

    {{-- Delete my account (Google Play rule) --}}
    @if ($user->isOwner() && ! $firstTime)
        <section class="mt-6 panel p-5 ring-red-100 sm:p-6" x-data="{ open: {{ $errors->has('confirm') ? 'true' : 'false' }} }">
            <h2 class="font-semibold text-red-700">Delete my account</h2>
            @if ($tenant->deletion_requested_at)
                <p class="mt-1 text-sm text-navy-700">You asked to delete your account on {{ $tenant->deletion_requested_at->timezone(config('services.nexora.timezone', 'Asia/Colombo'))->format('j M Y') }}.
                    Nexora deletes it and all its data within {{ \App\Services\Account\AccountDeletion::DAYS }} days.</p>
                <form method="POST" action="{{ route('profile.delete.cancel') }}" class="mt-3">
                    @csrf
                    <button class="btn-light">Cancel the request</button>
                </form>
            @else
                <p class="mt-1 text-sm text-navy-500">Deletes your profile, classes, students, photos, attendance, fees and receipts for good.
                    <a href="{{ route('delete-account') }}" class="text-brand-700 underline" target="_blank">More</a></p>
                <button type="button" x-show="!open" @click="open = true" class="mt-3 rounded-xl px-4 py-2 text-sm font-semibold text-red-600 ring-1 ring-red-200 hover:bg-red-50">Delete my account…</button>
                <form x-show="open" x-cloak method="POST" action="{{ route('profile.delete') }}" class="mt-3 space-y-3">
                    @csrf
                    <input name="reason" maxlength="255" placeholder="Why? (optional)" class="field w-full font-normal">
                    <input name="confirm" required placeholder="Type DELETE" autocomplete="off" class="field w-full">
                    @error('confirm') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    <div class="flex gap-2">
                        <button class="rounded-xl bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Delete my account</button>
                        <button type="button" @click="open = false" class="btn-light">Keep it</button>
                    </div>
                </form>
            @endif
        </section>
    @endif
</x-layouts.app>
