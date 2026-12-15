@php
    $rs = fn ($v) => $v === null ? '—' : 'රු. '.number_format((float) $v, 2);
    $fee = $pricing['sender_id_fee'];
    $en = $pricing['sms_rate_english'];
    $si = $pricing['sms_rate_sinhala'] ?? $en;
@endphp

{{-- What a sender ID is, and what it costs (Sinhala) --}}
<section class="panel p-5 sm:p-6">
    <h2 class="text-lg font-semibold">Sender ID එක කියන්නේ මොකක්ද?</h2>
    <p class="mt-2 leading-relaxed text-navy-700">
        ඔබ දෙමාපියන්ට SMS එකක් යවනකොට, ඒ SMS එක එවපු කෙනා විදිහට ඔවුන්ගේ ෆෝන් එකේ පෙනෙන නම තමයි <b>Sender ID</b> එක.
        උදාහරණයක් විදිහට <span class="rounded bg-navy-50 px-1.5 font-mono">SamanMaths</span>.
        Sender ID එකක් නැත්නම් SMS එන්නේ <span class="rounded bg-navy-50 px-1.5 font-mono">{{ $defaultSender }}</span> නමින්.
    </p>

    <div class="mt-5 grid gap-3 sm:grid-cols-3">
        <div class="rounded-xl bg-navy-50 p-4">
            <div class="text-xs font-medium text-navy-500">Sender ID (එක් වරක් පමණයි)</div>
            <div class="mt-1 text-2xl font-bold tracking-tight text-navy-900">{{ $rs($fee) }}</div>
        </div>
        <div class="rounded-xl bg-navy-50 p-4">
            <div class="text-xs font-medium text-navy-500">ඉංග්‍රීසි SMS 1 (අකුරු 160 දක්වා)</div>
            <div class="mt-1 text-2xl font-bold tracking-tight text-navy-900">{{ $rs($en) }}</div>
        </div>
        <div class="rounded-xl bg-navy-50 p-4">
            <div class="text-xs font-medium text-navy-500">සිංහල / දෙමළ SMS 1 (අකුරු 70 දක්වා)</div>
            <div class="mt-1 text-2xl font-bold tracking-tight text-navy-900">{{ $rs($si) }}</div>
        </div>
    </div>

    <div class="mt-4 rounded-xl bg-amber-50 p-4 text-sm leading-relaxed text-amber-900 ring-1 ring-amber-200">
        <b>වැදගත්:</b> {{ $rs($fee) }} කියන්නේ <b>Nexora පද්ධතියේ ගාස්තුවක් නොවේ.</b>
        ඒක SMS සේවාව දෙන ආයතනය (දුරකථන ජාලය) ඔබේ Sender ID නම ලියාපදිංචි කරන්න අය කරන ගාස්තුවයි. ඒක ගෙවන්න තියෙන්නේ එක් වරක් පමණයි.
    </div>

    <ul class="mt-4 space-y-1.5 text-sm leading-relaxed text-navy-700">
        <li>• ඉංග්‍රීසි අකුරු 160 දක්වා = SMS 1 = {{ $rs($en) }}</li>
        <li>• සිංහල හෝ දෙමළ අකුරු 70 දක්වා = SMS 1 = {{ $rs($si) }}</li>
        <li>• පණිවිඩය ඊට වඩා දිග නම් කොටස් කිහිපයකට බෙදී යනවා. එක කොටසකට ගාස්තුව එක SMS එකකට වගේමයි.</li>
    </ul>

    {{-- Try a message --}}
    <div class="mt-5" x-data="{
            text: 'Dear parent, Kasun attended today\'s Maths class at 4.00 PM.',
            get unicode() { return /[^\x00-\x7F]/.test(this.text) },
            get length() { return [...this.text].length },
            get parts() {
                if (this.length === 0) return 0;
                const one = this.unicode ? 70 : 160, many = this.unicode ? 67 : 153;
                return this.length <= one ? 1 : Math.ceil(this.length / many);
            },
            get cost() { return (this.parts * (this.unicode ? {{ (float) $si }} : {{ (float) $en }})).toFixed(2) },
        }">
        <label class="block text-sm font-medium">පණිවිඩයක් ලියලා ගාස්තුව බලන්න</label>
        <textarea x-model="text" rows="3" class="mt-1.5 w-full rounded-xl px-3.5 py-2.5 ring-1 ring-navy-100 focus:outline-none focus:ring-2 focus:ring-brand-500"></textarea>
        <p class="mt-1 text-sm text-navy-500">
            <span x-text="unicode ? 'සිංහල / දෙමළ' : 'ඉංග්‍රීසි'"></span> ·
            අකුරු <span x-text="length"></span> ·
            SMS <span x-text="parts"></span> ·
            <b class="text-navy-900">රු. <span x-text="cost"></span></b> (එක් දෙමාපියෙකුට)
        </p>
    </div>
</section>
