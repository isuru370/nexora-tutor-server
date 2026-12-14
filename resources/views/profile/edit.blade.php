@php
    $input = 'mt-1.5 w-full rounded-xl px-3.5 py-2.5 ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500';
    $firstTime = $stage === \App\Support\TutorStage::PROFILE;
    $local = fn ($m) => $m ? '0'.substr($m, 2) : '';
    $money = fn ($v) => $v === null ? 'ask Nexora' : 'Rs. '.number_format($v, 2);
    $senderStatus = [
        'requested' => ['Waiting for Nexora', 'bg-amber-50 text-amber-700 ring-amber-200'],
        'approved' => ['Active', 'bg-emerald-50 text-emerald-700 ring-emerald-200'],
        'rejected' => ['Not approved', 'bg-red-50 text-red-700 ring-red-200'],
    ][$tenant->sms_sender_status] ?? null;
@endphp

<x-layouts.app title="My profile · Nexora Tutor">
    <h1 class="text-2xl font-semibold">{{ $firstTime ? 'Complete your profile' : 'My profile' }}</h1>
    <p class="mt-1 text-navy-500">
        @if ($firstTime)
            After you save, Nexora will check your profile and approve your account.
        @elseif ($stage === \App\Support\TutorStage::PENDING)
            Your account is waiting for Nexora to approve it.
        @else
            Students and parents see these details in SMS and receipts.
        @endif
    </p>

    @if ($errors->any() && ! $errors->has('email_code') && ! $errors->has('sender_name'))
        <div class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">Please check the fields marked in red.</div>
    @endif

    <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="mt-6 space-y-6">
        @csrf
        @method('PUT')

        {{-- Photo + logo --}}
        <section class="grid gap-6 rounded-2xl bg-white p-5 ring-1 ring-navy-100 sm:grid-cols-2 sm:p-6">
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
        <section class="rounded-2xl bg-white p-5 ring-1 ring-navy-100 sm:p-6">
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

    {{-- SMS sender name --}}
    @if ($user->isOwner() && ! $firstTime)
        <section class="mt-6 rounded-2xl bg-white p-5 ring-1 ring-navy-100 sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold">SMS sender name</h2>
                @if ($senderStatus)
                    <span class="rounded-full px-3 py-1 text-xs font-medium ring-1 {{ $senderStatus[1] }}">
                        {{ $tenant->sms_sender_name }} · {{ $senderStatus[0] }}
                    </span>
                @endif
            </div>
            <p class="mt-1 text-sm text-navy-500">
                Parents see this name instead of a number when your SMS arrive (e.g. <span class="font-mono">SamanMaths</span>).
                Without it, SMS come from <span class="font-mono">{{ config('services.sms.sender_id') }}</span>.
            </p>

            <dl class="mt-4 grid gap-3 rounded-xl bg-navy-50 p-4 text-sm sm:grid-cols-3">
                <div><dt class="text-navy-500">Sender name (one time)</dt><dd class="font-semibold">{{ $money($pricing['sender_id_fee']) }}</dd></div>
                <div><dt class="text-navy-500">English SMS (160 letters)</dt><dd class="font-semibold">{{ $money($pricing['sms_rate_english']) }}</dd></div>
                <div><dt class="text-navy-500">Sinhala / Tamil SMS (70 letters)</dt><dd class="font-semibold">{{ $money($pricing['sms_rate_sinhala']) }}</dd></div>
            </dl>
            <p class="mt-2 text-xs text-navy-500">A longer message is sent as 2 or more SMS and costs that many times.</p>

            <form method="POST" action="{{ route('profile.sender') }}" class="mt-4 flex flex-wrap gap-2">
                @csrf
                <input name="sender_name" maxlength="11" value="{{ old('sender_name', $tenant->sms_sender_status === 'rejected' ? '' : $tenant->sms_sender_name) }}"
                       placeholder="SamanMaths" class="w-56 rounded-xl px-3.5 py-2.5 font-mono ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500">
                <button class="rounded-xl bg-navy-900 px-4 py-2.5 font-semibold text-white hover:bg-navy-700">
                    {{ $tenant->sms_sender_status === 'none' ? 'Ask for this name' : 'Ask again' }}
                </button>
            </form>
            @error('sender_name') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
            <p class="mt-2 text-xs text-navy-500">Up to 11 English letters or numbers. Nexora contacts you about the payment.</p>
        </section>
    @endif
</x-layouts.app>
