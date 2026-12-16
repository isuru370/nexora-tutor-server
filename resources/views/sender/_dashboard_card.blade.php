{{-- Dashboard: SMS sender ID, until it is approved --}}
@php $t = auth()->user()->tenant; @endphp
@if (auth()->user()->isOwner() && $t && $t->sms_sender_status !== 'approved')
    @php
        [$title, $text, $ring] = match ($t->sms_sender_status) {
            'payment' => ['ඊළඟට: Sender ID ගාස්තුව ගෙවලා රිසිට්පත යවන්න', $t->sms_sender_note ? 'ඔබ යැවූ රිසිට්පත පිළිගත නොහැක: '.$t->sms_sender_note : 'Sender ID: '.$t->sms_sender_name, 'ring-amber-300'],
            'requested' => ['Nexora ඔබේ රිසිට්පත පරීක්ෂා කරනවා', 'Sender ID: '.$t->sms_sender_name, 'ring-sky-200'],
            'rejected' => ['Sender ID නම අනුමත වුණේ නැහැ', 'වෙනත් නමක් ඉල්ලන්න.', 'ring-red-200'],
            default => ['දෙමාපියන්ට SMS යවනවද?', 'ඔබේ පන්තියේ නමින්ම SMS යවන්න Sender ID එකක් හදාගන්න. මිල ගණන් බලන්න.', 'ring-navy-100'],
        };
    @endphp
    <a href="{{ route('sender.show') }}" class="mb-6 flex items-center gap-4 rounded-3xl bg-white p-5 shadow-soft ring-1 {{ $ring }} transition hover:ring-brand-500">
        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700">
            <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M4 5h16v11H8l-4 4z"/></svg>
        </span>
        <span class="flex-1">
            <span class="block font-semibold">{{ $title }}</span>
            <span class="text-sm text-navy-500">{{ $text }}</span>
        </span>
        <span class="text-brand-700">&rarr;</span>
    </a>
@endif

{{-- Dashboard: SMS running out (sender ID approved) --}}
@if (auth()->user()->isOwner() && $t && $t->sms_sender_status === 'approved' && $t->sms_balance < 50)
    <a href="{{ route('sms.index') }}" class="mb-6 flex items-center gap-4 rounded-3xl bg-white p-5 shadow-soft ring-1 ring-red-200 transition hover:ring-brand-500">
        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-red-50 text-red-600">
            <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M4 5h16v11H8l-4 4z"/></svg>
        </span>
        <span class="flex-1">
            <span class="block font-semibold">{{ $t->sms_balance === 0 ? 'SMS ශේෂය 0 යි: SMS යන්නේ නැහැ' : 'SMS ' . number_format($t->sms_balance) . ' ක් විතරයි ඉතුරු' }}</span>
            <span class="text-sm text-navy-500">Top up කරන්න.</span>
        </span>
        <span class="text-brand-700">&rarr;</span>
    </a>
@endif
