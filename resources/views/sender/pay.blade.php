<x-layouts.app title="Pay for the Sender ID · Nexora Tutor">
    <a href="{{ route('sender.show') }}" class="text-sm font-medium text-brand-700 hover:underline">&larr; SMS Sender ID</a>

    <h1 class="mt-3 text-2xl font-semibold">ගෙවලා රිසිට්පත යවන්න</h1>
    <p class="mt-1 text-navy-500">
        Sender ID: <span class="font-mono font-semibold text-navy-900">{{ $tenant->sms_sender_name }}</span>
    </p>

    @if ($tenant->sms_sender_note)
        <div class="mt-4 rounded-xl bg-red-50 p-4 text-sm text-red-800 ring-1 ring-red-200">
            <b>කලින් යැවූ රිසිට්පත පිළිගත නොහැක:</b> {{ $tenant->sms_sender_note }}
        </div>
    @endif

    {{-- 1. Bank --}}
    <section class="mt-6 rounded-2xl bg-white p-5 ring-1 ring-navy-100 sm:p-6">
        <h2 class="text-lg font-semibold">1. මෙම ගිණුමට ගෙවන්න</h2>

        <div class="mt-4 rounded-xl bg-navy-900 p-5 text-white">
            <div class="text-xs uppercase tracking-wider text-white/60">ගෙවිය යුතු මුදල</div>
            <div class="mt-1 text-3xl font-semibold">රු. {{ number_format((float) $fee, 2) }}</div>
        </div>

        @if ($bank['account_number'])
            <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                @foreach ([
                    'බැංකුව' => $bank['bank_name'],
                    'ශාඛාව' => $bank['branch'],
                    'ගිණුම් හිමියා' => $bank['account_name'],
                    'ගිණුම් අංකය' => $bank['account_number'],
                ] as $label => $value)
                    <div class="rounded-xl bg-navy-50 px-4 py-3">
                        <dt class="text-xs text-navy-500">{{ $label }}</dt>
                        <dd class="mt-0.5 font-semibold {{ $label === 'ගිණුම් අංකය' ? 'font-mono text-lg' : '' }}">{{ $value ?: '—' }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="mt-3 text-sm text-navy-500">
                ගෙවීමේ සටහනට (reference) ඔබේ Sender ID නම <span class="font-mono">{{ $tenant->sms_sender_name }}</span> ලියන්න.
            </p>
        @else
            <p class="mt-4 rounded-xl bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-200">
                බැංකු විස්තර තවම දාලා නැහැ. කරුණාකර Nexora අමතන්න.
            </p>
        @endif
    </section>

    {{-- 2. Receipt --}}
    <form method="POST" action="{{ route('sender.receipt') }}" enctype="multipart/form-data"
          class="mt-6 rounded-2xl bg-white p-5 ring-1 ring-navy-100 sm:p-6"
          x-data="{ preview: null, name: '' }">
        @csrf
        <h2 class="text-lg font-semibold">2. රිසිට්පත යවන්න</h2>

        <ul class="mt-3 space-y-1 text-sm leading-relaxed text-navy-700">
            <li>• රිසිට්පතේ <b>ගෙවූ මුදල, දිනය සහ ගිණුම් අංකය</b> පැහැදිලිව පෙනෙන්න ඕනේ.</li>
            <li>• බොඳ වූ, අඳුරු හෝ කපා දැමූ ඡායාරූප පිළිගන්නේ නැහැ.</li>
            <li>• ඡායාරූපයක් (JPG, PNG) හෝ online banking PDF එකක්, 5 MB ට අඩුවෙන්.</li>
        </ul>

        <label class="mt-4 flex cursor-pointer flex-col items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-navy-100 p-6 text-center hover:border-brand-500">
            <template x-if="preview">
                <img :src="preview" alt="" class="max-h-72 rounded-xl object-contain">
            </template>
            <span x-show="!preview" class="text-navy-500">රිසිට්පත තෝරන්න</span>
            <span x-show="name" x-text="name" class="text-sm font-medium"></span>
            <input type="file" name="receipt" accept="image/jpeg,image/png,image/webp,application/pdf" class="hidden" required
                   @change="const f = $event.target.files[0]; name = f ? f.name : ''; preview = f && f.type.startsWith('image/') ? URL.createObjectURL(f) : null">
        </label>
        @error('receipt') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror

        <button class="mt-4 w-full rounded-xl bg-navy-900 px-4 py-3 font-semibold text-white hover:bg-navy-700">Nexora ට යවන්න</button>
    </form>
</x-layouts.app>
