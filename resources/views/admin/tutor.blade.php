@php
    $input = 'w-full rounded-xl px-3 py-2 ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500';
    $sample = $nextNumber ?? 'ST001';
@endphp

<x-layouts.app :title="($tenant->name ?? 'Tutor').' · Admin'">
    <a href="{{ route('admin.index') }}" class="text-sm font-medium text-brand-700 hover:underline">&larr; All tutors</a>

    <div class="mt-3">
        <h1 class="text-2xl font-semibold">{{ $tenant->name ?? 'Not set up yet' }}</h1>
        <p class="mt-1 text-navy-500">
            {{ $tenant->owner?->name }} @if ($tenant->owner) · {{ \App\Support\Phone::display($tenant->owner->mobile) }} @endif
        </p>
    </div>

    {{-- Numbers + dates --}}
    <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([
            'Classes' => $counts['classes'],
            'Students' => $counts['students'],
            'ID cards made' => $stats['total'],
            'ID cards given' => $stats['given'],
        ] as $label => $value)
            <div class="rounded-2xl bg-white px-4 py-3 ring-1 ring-navy-100">
                <div class="text-2xl font-semibold">{{ number_format($value) }}</div>
                <div class="text-xs text-navy-500">{{ $label }}</div>
            </div>
        @endforeach
    </div>

    <dl class="mt-3 grid gap-x-6 gap-y-1 rounded-2xl bg-white px-5 py-4 text-sm ring-1 ring-navy-100 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ([
            'Joined' => $tenant->created_at,
            'Profile finished' => $tenant->profile_completed_at,
            'Profile updated' => $updatedAt,
            'Approved' => $tenant->approved_at,
            'Last login' => $tenant->owner?->last_login_at,
        ] as $label => $date)
            <div>
                <dt class="inline text-navy-500">{{ $label }}:</dt>
                <dd class="inline">{{ $date ? $date->format('d M Y, h:i A') : '—' }}</dd>
            </div>
        @endforeach
    </dl>

    {{-- Approval + profile --}}
    <section class="mt-6 grid gap-6 rounded-2xl bg-white p-5 ring-1 ring-navy-100 sm:p-6 lg:grid-cols-[auto_1fr_auto]">
        <div class="h-20 w-20 overflow-hidden rounded-2xl bg-navy-50 ring-1 ring-navy-100">
            @if ($logo)
                <img src="{{ route('admin.tutors.logo', $tenant->id) }}?v={{ $logo->version() }}" alt="" class="h-full w-full object-contain p-1">
            @endif
        </div>
        <dl class="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
            <div><dt class="inline text-navy-500">Email:</dt> <dd class="inline">{{ $tenant->owner?->email ?? '—' }} @if ($tenant->owner?->email_verified_at) <span class="text-emerald-600">✓</span> @endif</dd></div>
            <div><dt class="inline text-navy-500">WhatsApp:</dt> <dd class="inline">{{ $tenant->owner?->whatsapp ? \App\Support\Phone::display($tenant->owner->whatsapp) : '—' }}</dd></div>
            <div><dt class="inline text-navy-500">Town:</dt> <dd class="inline">{{ $tenant->town ?? '—' }}</dd></div>
            <div><dt class="inline text-navy-500">Address:</dt> <dd class="inline">{{ $tenant->address ?? '—' }}</dd></div>
            <div><dt class="inline text-navy-500">Subjects:</dt> <dd class="inline">{{ implode(', ', $tenant->profile_subjects ?? []) ?: '—' }}</dd></div>
            <div><dt class="inline text-navy-500">Grades:</dt> <dd class="inline">{{ implode(', ', $tenant->profile_grades ?? []) ?: '—' }}</dd></div>
            <div><dt class="inline text-navy-500">Status:</dt> <dd class="inline font-semibold">{{ ucfirst($tenant->status) }}</dd> @if (! $tenant->profile_completed_at) <span class="text-navy-500">(profile not finished)</span> @endif</div>
            @if ($tenant->status_note)<div><dt class="inline text-navy-500">Note:</dt> <dd class="inline">{{ $tenant->status_note }}</dd></div>@endif
        </dl>
        <form method="POST" action="{{ route('admin.tutors.status', $tenant->id) }}" class="flex flex-col gap-2" x-data="{ note: '' }">
            @csrf
            <input name="note" x-model="note" placeholder="Note (why, if not approving)" class="rounded-xl px-3 py-2 text-sm ring-1 ring-navy-100">
            <div class="flex gap-2">
                @if ($tenant->status !== 'approved')
                    <button name="status" value="approved" class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Approve</button>
                @endif
                @if ($tenant->status === 'pending')
                    <button name="status" value="rejected" class="rounded-xl px-4 py-2 text-sm font-semibold text-red-600 ring-1 ring-red-200 hover:bg-red-50">Reject</button>
                @endif
                @if ($tenant->status === 'approved')
                    <button name="status" value="suspended" onclick="return confirm('Suspend this tutor? They cannot use the app until approved again.')"
                            class="rounded-xl px-4 py-2 text-sm font-semibold text-red-600 ring-1 ring-red-200 hover:bg-red-50">Suspend</button>
                @endif
            </div>
        </form>
    </section>

    @if ($tenant->sms_sender_name)
        <section class="mt-4 flex flex-wrap items-center gap-3 rounded-2xl bg-white px-5 py-4 ring-1 ring-navy-100">
            <span class="text-sm text-navy-500">SMS sender name:</span>
            <span class="font-mono font-semibold">{{ $tenant->sms_sender_name }}</span>
            <span class="rounded-full bg-navy-50 px-2.5 py-1 text-xs font-semibold">{{ [
                'payment' => 'Accepted, receipt not sent',
                'requested' => 'Receipt to check',
                'approved' => 'Approved',
                'rejected' => 'Name not approved',
            ][$tenant->sms_sender_status] ?? ucfirst($tenant->sms_sender_status) }}</span>
            @if ($tenant->sms_sender_status === 'requested')
                <a href="{{ route('admin.payments.index') }}" class="ml-auto rounded-xl bg-amber-400 px-4 py-2 text-sm font-semibold text-navy-900 hover:bg-amber-300">Check the receipt &rarr;</a>
            @elseif ($tenant->sms_sender_status === 'payment')
                {{-- The name cannot be used (before paying) --}}
                <form method="POST" action="{{ route('admin.tutors.sender', $tenant->id) }}" class="ml-auto flex gap-2">
                    @csrf
                    <input name="note" placeholder="Why (the tutor sees this)" class="rounded-xl px-3 py-2 text-sm ring-1 ring-navy-100">
                    <button name="status" value="rejected" class="rounded-xl px-4 py-2 text-sm font-semibold text-red-600 ring-1 ring-red-200 hover:bg-red-50">Name not allowed</button>
                </form>
            @endif
        </section>
    @endif

    {{-- Delete the tutor and all their data --}}
    <section @class(['mt-4 rounded-2xl p-5 ring-1', 'bg-red-50 ring-red-200' => $tenant->deletion_requested_at, 'bg-white ring-navy-100' => ! $tenant->deletion_requested_at])>
        <h2 class="font-semibold text-red-700">Delete account</h2>
        @if ($tenant->deletion_requested_at)
            <p class="mt-1 text-sm">The tutor asked to delete the account on <b>{{ $tenant->deletion_requested_at->format('j M Y') }}</b>
                (delete within {{ \App\Services\Account\AccountDeletion::DAYS }} days).@if ($tenant->deletion_reason) Reason: {{ $tenant->deletion_reason }}@endif</p>
        @else
            <p class="mt-1 text-sm text-navy-500">Only when the tutor asks. Everything is deleted for good.</p>
        @endif
        <form method="POST" action="{{ route('admin.tutors.purge', $tenant->id) }}" class="mt-3 flex flex-wrap gap-2"
              onsubmit="return confirm('Delete this tutor and ALL their data for good?')">
            @csrf
            <input name="confirm" required placeholder="Type the tutor's mobile" class="rounded-xl px-3 py-2 text-sm ring-1 ring-red-200">
            <button class="rounded-xl bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Delete tutor and all data</button>
        </form>
        @error('confirm') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
    </section>

    {{-- Warning / message to the tutor --}}
    <section class="mt-4 rounded-2xl bg-white p-5 ring-1 ring-navy-100">
        <h2 class="font-semibold">Send a warning or message</h2>
        <p class="text-sm text-navy-500">The tutor sees it at the top of the app and the web until they press OK.</p>
        <form method="POST" action="{{ route('admin.tutors.notices', $tenant->id) }}" class="mt-3 space-y-3">
            @csrf
            <textarea name="message" rows="2" maxlength="500" required placeholder="e.g. Please pay this month's fee before the 20th."
                      class="w-full rounded-xl px-3 py-2 text-sm ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500"></textarea>
            <div class="flex flex-wrap items-center gap-4 text-sm">
                <label class="flex items-center gap-1.5"><input type="radio" name="level" value="warning" checked> Warning</label>
                <label class="flex items-center gap-1.5"><input type="radio" name="level" value="info"> Message</label>
                <label class="flex items-center gap-1.5"><input type="checkbox" name="send_sms" value="1"> Also send by SMS</label>
                <button class="ml-auto rounded-xl bg-navy-900 px-4 py-2 font-semibold text-white hover:bg-navy-700">Send</button>
            </div>
        </form>

        @if ($notices->isNotEmpty())
            <ul class="mt-4 divide-y divide-navy-50 text-sm">
                @foreach ($notices as $n)
                    <li class="flex gap-3 py-2">
                        <span class="w-16 shrink-0 font-semibold {{ $n->level === 'warning' ? 'text-amber-700' : 'text-sky-700' }}">{{ ucfirst($n->level) }}</span>
                        <span class="flex-1">{{ $n->message }}</span>
                        <span class="shrink-0 text-xs text-navy-500">
                            {{ $n->created_at?->format('d M, h:i A') }}
                            @if ($n->sms_sent) · SMS @endif
                            · {{ $n->read_at ? 'seen' : 'not seen' }}
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($errors->any())
        <div class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">{{ $errors->first() }}</div>
    @endif

    {{-- ID cards: 1 prefix, 2 design, 3 download --}}
    <h2 class="mt-10 text-xl font-semibold">ID cards</h2>

    <div class="mt-4 grid gap-3 sm:grid-cols-4">
        @foreach ([
            'Issued (downloaded)' => [$stats['total'], 'ring-navy-100'],
            'Given to students' => [$stats['given'], 'ring-navy-100'],
            'In stock (free)' => [$stats['free'], $stats['total'] > 0 && $stats['low'] ? 'ring-red-300' : 'ring-navy-100'],
            'Replaced (lost)' => [$stats['disabled'], 'ring-navy-100'],
        ] as $label => [$value, $ring])
            <div class="rounded-2xl bg-white px-4 py-3 ring-1 {{ $ring }}">
                <div class="text-2xl font-semibold">{{ $value }}</div>
                <div class="text-xs text-navy-500">{{ $label }}</div>
            </div>
        @endforeach
    </div>
    @if ($stats['total'] > 0 && $stats['low'])
        <p class="mt-2 text-sm font-medium text-red-600">This tutor has fewer than {{ \App\Services\Cards\CardService::LOW_STOCK }} free cards.</p>
    @endif

    {{-- 1. Prefix --}}
    <section class="mt-6 rounded-2xl bg-white p-5 ring-1 ring-navy-100">
        <h2 class="font-semibold">1. Card prefix</h2>
        @php $p = $tenant->card_prefix ?? 'ST'; @endphp
        <p class="mt-1 text-sm text-navy-500">
            Cards are numbered <span class="font-mono">{{ $p }}001, {{ $p }}010, {{ $p }}100 ... {{ $p }}999, {{ $p }}1000</span>
        </p>
        <form method="POST" action="{{ route('admin.tutors.prefix', $tenant->id) }}" class="mt-4 flex max-w-sm gap-2">
            @csrf
            @method('PUT')
            <input name="prefix" value="{{ old('prefix', $tenant->card_prefix) }}" placeholder="ST" maxlength="6"
                   @disabled($stats['total'] > 0)
                   class="{{ $input }} font-mono uppercase disabled:bg-navy-50">
            @if ($stats['total'] === 0)
                <button class="rounded-xl bg-navy-900 px-4 font-semibold text-white hover:bg-navy-700">Save</button>
            @endif
        </form>
        @if ($stats['total'] > 0)
            <p class="mt-2 text-xs text-navy-500">The prefix cannot change after cards are downloaded.</p>
        @endif
    </section>

    {{-- 3. Design --}}
    <section class="mt-6 rounded-2xl bg-white p-5 ring-1 ring-navy-100 sm:p-6"
             x-data="cardDesigner({
                 design: @js($design),
                 saveUrl: @js(route('admin.tutors.design', $tenant->id)),
                 sample: @js($sample),
             })"
             @pointermove.window="move($event)" @pointerup.window="end()">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold">2. Card design</h2>
                <p class="mt-1 text-sm text-navy-500">Upload the card background (85.6 × 54 mm, e.g. 1011 × 638 px). Drag the QR code and the number to their place.</p>
            </div>
            <div class="flex gap-2">
                <label class="cursor-pointer rounded-xl px-4 py-2 text-sm font-medium ring-1 ring-navy-100 hover:bg-navy-50">
                    Upload background
                    <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="upload($event)">
                </label>
                <button type="button" x-show="design.background" @click="removeBackground()"
                        class="rounded-xl px-4 py-2 text-sm font-medium text-red-600 ring-1 ring-red-200 hover:bg-red-50">Remove</button>
            </div>
        </div>

        <div class="mt-5 grid gap-6 lg:grid-cols-[1fr_280px]">
            {{-- Preview with drag boxes --}}
            <div>
                <div x-ref="stage" class="relative w-full select-none overflow-hidden rounded-xl shadow-lg ring-1 ring-navy-100"
                     :style="`aspect-ratio: ${design.width} / ${design.height}`">
                    <canvas x-ref="preview" class="absolute inset-0 h-full w-full"></canvas>

                    <div class="absolute cursor-move rounded border-2 border-dashed border-brand-500 bg-brand-500/10"
                         title="QR code: drag"
                         @pointerdown.prevent="start($event, 'qr')"
                         :style="`left:${pctX(design.layout.qr.x)}; top:${pctY(design.layout.qr.y)}; width:${pctX(design.layout.qr.size)}; height:${pctY(design.layout.qr.size)}`"></div>

                    <div class="absolute cursor-move rounded border-2 border-dashed border-amber-500 bg-amber-500/10"
                         title="Number: drag"
                         @pointerdown.prevent="start($event, 'number')"
                         :style="`left:${pctX(design.layout.number.x)}; top:${pctY(design.layout.number.y)}; width:${pctX(design.layout.number.width)}; height:${pctY(Number(design.layout.number.font) * 1.2)}`"></div>
                </div>
                <p class="mt-2 text-xs text-navy-500">Blue box = QR code, orange box = card number. Sample: <span class="font-mono">{{ $sample }}</span></p>
            </div>

            {{-- Exact values --}}
            <div class="space-y-4 text-sm">
                <fieldset>
                    <legend class="font-medium">QR code (mm)</legend>
                    <div class="mt-1 grid grid-cols-3 gap-2">
                        <label>X <input type="number" step="0.1" x-model.number="design.layout.qr.x" class="{{ $input }}"></label>
                        <label>Y <input type="number" step="0.1" x-model.number="design.layout.qr.y" class="{{ $input }}"></label>
                        <label>Size <input type="number" step="0.5" min="5" x-model.number="design.layout.qr.size" class="{{ $input }}"></label>
                    </div>
                </fieldset>

                <fieldset>
                    <legend class="font-medium">Number (mm)</legend>
                    <div class="mt-1 grid grid-cols-3 gap-2">
                        <label>X <input type="number" step="0.1" x-model.number="design.layout.number.x" class="{{ $input }}"></label>
                        <label>Y <input type="number" step="0.1" x-model.number="design.layout.number.y" class="{{ $input }}"></label>
                        <label>Width <input type="number" step="0.5" x-model.number="design.layout.number.width" class="{{ $input }}"></label>
                        <label>Size <input type="number" step="0.1" min="1" x-model.number="design.layout.number.font" class="{{ $input }}"></label>
                        <label>Colour <input type="color" x-model="design.layout.number.color" class="h-10 w-full rounded-xl ring-1 ring-navy-100"></label>
                        <label>Align
                            <select x-model="design.layout.number.align" class="{{ $input }}">
                                <option value="left">Left</option>
                                <option value="center">Centre</option>
                                <option value="right">Right</option>
                            </select>
                        </label>
                    </div>
                    <label class="mt-2 flex items-center gap-2">
                        <input type="checkbox" x-model="design.layout.number.bold" class="rounded"> Bold
                    </label>
                </fieldset>

                <button type="button" @click="save()" :disabled="saving"
                        class="w-full rounded-xl bg-navy-900 px-4 py-2.5 font-semibold text-white hover:bg-navy-700 disabled:opacity-50">
                    <span x-show="!saving">Save design</span><span x-show="saving">Saving...</span>
                </button>
                <p class="text-sm" :class="message === 'Saved.' ? 'text-emerald-600' : 'text-red-600'" x-text="message"></p>
            </div>
        </div>
    </section>

    {{-- 3. Download --}}
    <section class="mt-6 rounded-2xl bg-white p-5 ring-1 ring-navy-100 sm:p-6"
             x-data="cardDownloader({
                 issueUrl: @js(route('admin.tutors.cards.download', $tenant->id)),
                 prefix: @js($tenant->card_prefix ?? 'cards'),
                 next: @js($tenant->last_card_number + 1),
                 digits: {{ \App\Services\Cards\CardService::DIGITS }},
             })">
        <h2 class="font-semibold">3. Download cards (PNG in a ZIP)</h2>
        @if ($tenant->card_prefix)
            <p class="mt-1 text-sm text-navy-500">
                Next card: <span class="font-mono font-semibold text-navy-900">{{ $nextNumber }}</span>.
                Type how many cards to make and download now.
            </p>
            <div class="mt-4 flex max-w-md gap-2">
                <input type="number" min="1" max="{{ \App\Services\Cards\CardService::MAX_PER_GENERATE }}" x-model.number="count"
                       class="{{ $input }}" aria-label="How many cards">
                <button type="button" @click="download()" :disabled="busy || !(count >= 1)"
                        class="whitespace-nowrap rounded-xl bg-brand-500 px-5 font-semibold text-white hover:bg-brand-600 disabled:opacity-40">
                    <span x-show="!busy">Download</span><span x-show="busy">Working...</span>
                </button>
            </div>
            <p class="mt-2 text-sm text-navy-700" x-show="count >= 1">
                Cards <span class="font-mono font-semibold" x-text="range()"></span>
            </p>
            <p class="mt-2 rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-800 ring-1 ring-amber-200">
                A downloaded card cannot be downloaded again or changed. The next download starts after it.
                Upload the design first.
            </p>
            <p class="mt-3 text-sm text-brand-700" x-text="progress"></p>
            <p class="mt-1 text-sm text-red-600" x-text="error"></p>
        @else
            <p class="mt-2 text-sm text-amber-600">Set the card prefix first.</p>
        @endif
    </section>

    {{-- Latest cards --}}
    <section class="mt-6">
        <h2 class="font-semibold">Latest cards</h2>
        @if ($recent->isEmpty())
            <p class="mt-2 text-sm text-navy-500">No cards yet.</p>
        @else
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($recent as $card)
                    <span @class([
                        'rounded-lg px-2.5 py-1 font-mono text-xs font-semibold ring-1',
                        'bg-red-50 text-red-700 ring-red-200 line-through' => $card->disabled_at,
                        'bg-emerald-50 text-emerald-700 ring-emerald-200' => ! $card->disabled_at && $card->student_id,
                        'bg-white text-navy-700 ring-navy-100' => ! $card->disabled_at && ! $card->student_id,
                    ]) title="{{ $card->disabled_at ? $card->disabled_reason : ($card->student?->initial_name ?? ($card->printed_at ? 'Printed, free' : 'Not printed')) }}">
                        {{ $card->number }}
                    </span>
                @endforeach
            </div>
        @endif
    </section>
</x-layouts.app>
