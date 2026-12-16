{{-- Dashboard: SMS sender ID, until it is approved --}}
@php $t = auth()->user()->tenant; @endphp
@if (auth()->user()->isOwner() && $t && $t->sms_sender_status !== 'approved')
    @php
        [$title, $text, $ring] = match ($t->sms_sender_status) {
            'payment' => ['Next: pay the Sender ID fee and send the receipt', $t->sms_sender_note ? 'Your receipt was not clear: '.$t->sms_sender_note : 'Sender ID: '.$t->sms_sender_name, 'ring-amber-300'],
            'requested' => ['Nexora is checking your receipt', 'Sender ID: '.$t->sms_sender_name, 'ring-sky-200'],
            'rejected' => ['Sender ID name not approved', 'Ask for another name.', 'ring-red-200'],
            default => ['Send SMS to parents?', 'Get a Sender ID to send SMS in your class name. See the prices.', 'ring-navy-100'],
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

{{-- Dashboard: SMS left + Top up (sender ID approved) --}}
@if ($t && $t->sms_sender_status === 'approved')
    @php
        $left = (int) $t->sms_balance;
        $low = $left < 50;
    @endphp
    <div @class(['mb-6 flex flex-wrap items-center gap-4 rounded-3xl bg-white p-5 shadow-soft ring-1', 'ring-red-200' => $low, 'ring-navy-100' => ! $low])>
        <span @class(['flex h-11 w-11 shrink-0 items-center justify-center rounded-xl', 'bg-red-50 text-red-600' => $low, 'bg-brand-50 text-brand-700' => ! $low])>
            <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M4 5h16v11H8l-4 4z"/></svg>
        </span>
        <a href="{{ route('sms.index') }}" class="min-w-0 flex-1">
            <span class="block text-sm text-navy-500">SMS left</span>
            <span @class(['block text-2xl font-bold tabular-nums', 'text-red-600' => $low, 'text-navy-900' => ! $low])>{{ number_format($left) }}</span>
            @if ($left === 0)
                <span class="text-sm font-medium text-red-600">No SMS left: SMS are not sent</span>
            @elseif ($low)
                <span class="text-sm font-medium text-red-600">SMS running low</span>
            @endif
        </a>
        @if (auth()->user()->isOwner())
            <a href="{{ route('sms.index') }}" class="shrink-0 rounded-xl bg-navy-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-700">Top up &rarr;</a>
        @endif
    </div>
@endif
