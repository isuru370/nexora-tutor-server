@php
    $status = $info['status'];
    $receipt = $info['receipt'];
@endphp

<x-layouts.app title="SMS Sender ID · Nexora Tutor">
    <h1 class="text-2xl font-bold tracking-tight text-navy-900">SMS Sender ID</h1>
    <p class="mt-1 text-navy-500">දෙමාපියන්ට ඔබේ පන්තියේ නමින්ම SMS යවන්න.</p>

    {{-- Where the tutor is now --}}
    <div class="mt-6">
        @if ($status === 'approved')
            <div class="rounded-2xl bg-emerald-50 p-5 text-emerald-900 ring-1 ring-emerald-200">
                <div class="font-semibold">ඔබේ Sender ID එක අනුමතයි ✓</div>
                <p class="mt-1">දැන් SMS යන්නේ <span class="rounded bg-white px-1.5 font-mono font-semibold">{{ $info['name'] }}</span> නමින්.</p>
                <a href="{{ route('sms.index') }}" class="mt-3 inline-flex rounded-xl bg-navy-900 px-4 py-2 text-sm font-semibold text-white hover:bg-navy-700">
                    SMS {{ number_format($tenant->sms_balance) }} ක් ඉතුරුයි · Top up &rarr;
                </a>
            </div>
        @elseif ($status === 'requested')
            <div class="rounded-2xl bg-sky-50 p-5 text-sky-900 ring-1 ring-sky-200">
                <div class="font-semibold">Nexora ඔබේ රිසිට්පත පරීක්ෂා කරනවා</div>
                <p class="mt-1">
                    Sender ID: <span class="rounded bg-white px-1.5 font-mono font-semibold">{{ $info['name'] }}</span>
                    @if ($receipt) · රිසිට්පත යැව්වේ {{ \Illuminate\Support\Carbon::parse($receipt['uploaded_at'])->format('d M Y, h:i A') }} @endif
                </p>
                <p class="mt-1 text-sm">පරීක්ෂා කළාම මෙතන පෙන්නනවා.</p>
            </div>
        @elseif ($status === 'payment')
            <div class="rounded-2xl bg-white p-5 ring-1 ring-brand-500">
                @if ($info['note'])
                    <div class="mb-3 rounded-xl bg-red-50 p-3 text-sm text-red-800 ring-1 ring-red-200">
                        <b>ඔබ යැවූ රිසිට්පත පිළිගත නොහැක:</b> {{ $info['note'] }}<br>
                        කරුණාකර පැහැදිලි රිසිට්පතක් නැවත යවන්න.
                    </div>
                @endif
                <div class="font-semibold">ඊළඟට: ගෙවලා රිසිට්පත යවන්න</div>
                <p class="mt-1 text-navy-500">Sender ID: <span class="font-mono font-semibold text-navy-900">{{ $info['name'] }}</span></p>
                <a href="{{ route('sender.pay') }}" class="mt-3 inline-flex rounded-xl bg-navy-900 px-4 py-2.5 font-semibold text-white hover:bg-navy-700">
                    බැංකු විස්තර සහ රිසිට්පත යවන්න &rarr;
                </a>
            </div>
        @elseif ($status === 'rejected')
            <div class="rounded-2xl bg-red-50 p-5 text-red-900 ring-1 ring-red-200">
                <div class="font-semibold">“{{ $info['name'] }}” නම අනුමත වුණේ නැහැ</div>
                @if ($info['note']) <p class="mt-1">{{ $info['note'] }}</p> @endif
                <p class="mt-1 text-sm">වෙනත් නමක් පහළින් ඉල්ලන්න.</p>
            </div>
        @endif
    </div>

    <div class="mt-6">
        @include('sender._prices')
    </div>

    {{-- Choose a name and accept --}}
    @if (in_array($status, ['none', 'rejected', 'payment'], true) && auth()->user()->isOwner())
        <form method="POST" action="{{ route('sender.start') }}" class="mt-6 space-y-4 panel p-5 sm:p-6">
            @csrf
            <h2 class="text-lg font-semibold">{{ $status === 'payment' ? 'නම වෙනස් කරන්න' : 'ඔබට අවශ්‍ය නම' }}</h2>

            <div x-data="{ name: @js(old('sender_name', $status === 'rejected' ? '' : ($info['name'] ?? ''))) }">
                <div class="flex max-w-xs items-center gap-2">
                    <input name="sender_name" x-model="name" maxlength="11" placeholder="SamanMaths" autocomplete="off"
                           @input="name = name.replace(/[^A-Za-z0-9 ]/g, '')"
                           :class="name.trim().length > 11 ? 'ring-red-400' : 'ring-navy-100'"
                           class="w-full rounded-xl px-3.5 py-2.5 font-mono ring-1 focus:outline-none focus:ring-2 focus:ring-brand-500">
                    <span class="shrink-0 text-sm font-semibold tabular-nums"
                          :class="name.trim().length === 11 ? 'text-amber-600' : 'text-navy-500'"
                          x-text="name.trim().length + '/11'"></span>
                </div>
                <p class="mt-1 text-xs text-navy-500">
                    <b>උපරිම අකුරු 11 යි</b> (අවම 2). ඉංග්‍රීසි අකුරු සහ ඉලක්කම් පමණයි (උදා: SamanMaths).
                    SMS ජාලයන් අකුරු 11 කට වඩා දිග නම් පිළිගන්නේ නැහැ.
                </p>
                <p x-show="name.trim().length === 11" class="mt-1 text-xs font-medium text-amber-600">අකුරු 11 ම පිරිලා. තවත් අකුරු දාන්න බැහැ.</p>
                @error('sender_name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            <label class="flex items-start gap-3 rounded-xl bg-navy-50 p-4 text-sm leading-relaxed">
                <input type="checkbox" name="accept" value="1" class="mt-1 h-4 w-4" @checked(old('accept'))>
                <span>
                    මම ඉහත ගාස්තු කියෙව්වා. Sender ID එකට එක් වරක් <b>රු. {{ number_format((float) $pricing['sender_id_fee'], 2) }}</b> ක්
                    (SMS සේවා ආයතනයේ ගාස්තුව) සහ යවන හැම SMS එකකටම ඉහත ගාස්තුව ගෙවන්න එකඟයි.
                </span>
            </label>
            @error('accept') <p class="text-sm text-red-600">{{ $message }}</p> @enderror

            <button class="rounded-xl bg-navy-900 px-5 py-3 font-semibold text-white hover:bg-navy-700">
                එකඟයි, ඊළඟට ගෙවන්න &rarr;
            </button>
        </form>
    @endif
</x-layouts.app>
