@php
    $bank = $info['bank'];
    $whatLabel = ['receipt' => 'Receipt SMS', 'attendance' => 'Attendance SMS', 'schedule' => 'Class day SMS'];
@endphp

<x-layouts.app title="SMS balance · Nexora Tutor">
    <x-page-header title="SMS balance" subtitle="දෙමාපියන්ට යවන හැම SMS එකක්ම මේ ශේෂයෙන් අඩු වෙනවා." />

    {{-- SMS left --}}
    <section @class(['mt-6 rounded-3xl p-6 text-white', 'bg-red-700' => $info['low'], 'bg-navy-900' => ! $info['low']])>
        <div class="text-xs uppercase tracking-wider text-white/60">SMS ඉතුරුයි</div>
        <div class="mt-1 text-5xl font-bold tabular-nums">{{ number_format($info['balance']) }}</div>
        <p class="mt-2 text-sm text-white/75">
            එක SMS එකක් රු. {{ number_format($info['rate'], 2) }}.
            @if ($info['balance'] === 0)
                <b>ශේෂය 0 යි: දැන් SMS යන්නේ නැහැ.</b> Top up කරන්න.
            @elseif ($info['low'])
                SMS අඩුයි. ඉක්මනින් top up කරන්න.
            @endif
        </p>
    </section>

    {{-- Top-up --}}
    @if (auth()->user()->isOwner())
        <section class="mt-6 panel p-5 sm:p-6">
            <h2 class="text-lg font-semibold">Top up</h2>

            @if ($info['pending'])
                <div class="mt-3 rounded-xl bg-sky-50 p-4 text-sm text-sky-900 ring-1 ring-sky-200">
                    Nexora ඔබේ රිසිට්පත පරීක්ෂා කරනවා. අනුමත කළාම SMS ශේෂයට එකතු වෙනවා.
                </div>
            @else
                <p class="mt-1 text-sm text-navy-500">1. පහත ගිණුමට ගෙවන්න. 2. ගෙවූ මුදල සහ රිසිට්පත යවන්න. Nexora පරීක්ෂා කළාම SMS එකතු වෙනවා.</p>

                @if ($bank['account_number'])
                    <dl class="mt-4 grid gap-3 rounded-xl bg-navy-50 p-4 text-sm sm:grid-cols-2">
                        @foreach (['බැංකුව' => $bank['bank_name'], 'ශාඛාව' => $bank['branch'], 'ගිණුම් හිමියා' => $bank['account_name'], 'ගිණුම් අංකය' => $bank['account_number']] as $label => $value)
                            <div><dt class="text-navy-500">{{ $label }}</dt><dd class="font-semibold">{{ $value ?: '-' }}</dd></div>
                        @endforeach
                    </dl>
                @endif

                <form method="POST" action="{{ route('sms.topup') }}" enctype="multipart/form-data" class="mt-5 space-y-4"
                      x-data="{ amount: @js(old('amount', '')), rate: {{ $info['rate'] }} }">
                    @csrf
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="block">
                            <span class="text-sm font-medium">ගෙවූ මුදල (රු.)</span>
                            <input name="amount" x-model="amount" type="number" min="{{ $info['min'] }}" step="0.01" placeholder="{{ (int) $info['min'] }}"
                                   class="field mt-1">
                            <span class="mt-1 block text-xs text-navy-500">අවම රු. {{ number_format($info['min'], 2) }}</span>
                        </label>
                        <div class="rounded-xl bg-emerald-50 p-4 text-emerald-900 ring-1 ring-emerald-200">
                            <div class="text-xs uppercase tracking-wider text-emerald-700">ලැබෙන SMS</div>
                            <div class="mt-1 text-3xl font-bold tabular-nums" x-text="Math.floor((Number(amount) || 0) / rate + 0.000001).toLocaleString()">0</div>
                            <div class="text-xs">රු. {{ number_format($info['rate'], 2) }} බැගින්</div>
                        </div>
                    </div>
                    @error('amount') <p class="text-sm text-red-600">{{ $message }}</p> @enderror

                    <label class="block">
                        <span class="text-sm font-medium">රිසිට්පත (ඡායාරූපය හෝ PDF)</span>
                        <input name="receipt" type="file" accept="image/*,application/pdf" class="mt-1 block w-full text-sm">
                    </label>
                    @error('receipt') <p class="text-sm text-red-600">{{ $message }}</p> @enderror

                    <button class="rounded-xl bg-navy-900 px-5 py-3 font-semibold text-white hover:bg-navy-700">රිසිට්පත යවන්න</button>
                </form>
            @endif

            @if ($info['topups']->isNotEmpty())
                <h3 class="mt-6 text-sm font-semibold text-navy-700">ඔබේ top-ups</h3>
                <ul class="mt-2 divide-y divide-navy-100 text-sm">
                    @foreach ($info['topups'] as $t)
                        <li class="flex flex-wrap items-center gap-3 py-2">
                            <span class="w-32 text-navy-500">{{ \Illuminate\Support\Carbon::parse($t['uploaded_at'])->format('d M Y') }}</span>
                            <span class="flex-1">රු. {{ number_format($t['amount'], 2) }} → <b>{{ number_format($t['sms']) }} SMS</b></span>
                            @php [$label, $class] = match ($t['status']) {
                                'approved' => ['Added', 'bg-emerald-50 text-emerald-700'],
                                'rejected' => ['Not clear', 'bg-red-50 text-red-700'],
                                default => ['Checking', 'bg-amber-50 text-amber-700'],
                            }; @endphp
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $class }}">{{ $label }}</span>
                            @if ($t['note']) <span class="w-full text-xs text-red-700">{{ $t['note'] }}</span> @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    {{-- History --}}
    <section class="mt-6 panel p-5 sm:p-6">
        <h2 class="text-lg font-semibold">History</h2>
        @if ($info['history']->isEmpty())
            <x-empty title="No SMS yet." icon="✉️" class="mt-3" />
        @else
            <div class="mt-3 overflow-x-auto">
            <table class="tbl">
                <thead><tr><th>When</th><th>What</th><th class="text-right">SMS</th><th class="text-right">Left</th></tr></thead>
                <tbody>
                    @foreach ($info['history'] as $h)
                        <tr>
                            <td class="whitespace-nowrap text-navy-500">{{ \Illuminate\Support\Carbon::parse($h['at'])->setTimezone(config('services.nexora.timezone'))->format('d M, h:i A') }}</td>
                            <td>
                                {{ match ($h['type']) { 'topup' => 'Top-up', 'refund' => 'Not sent (back)', 'adjust' => 'Changed by Nexora', default => $whatLabel[$h['what']] ?? 'SMS' } }}
                                @if ($h['reference'] && $h['type'] === 'send') <span class="text-navy-400">· {{ $h['reference'] }}</span> @endif
                            </td>
                            <td @class(['text-right font-semibold tabular-nums', 'text-emerald-700' => $h['sms'] > 0, 'text-navy-700' => $h['sms'] <= 0])>{{ $h['sms'] > 0 ? '+' : '' }}{{ number_format($h['sms']) }}</td>
                            <td class="text-right tabular-nums text-navy-500">{{ number_format($h['balance']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </section>
</x-layouts.app>
