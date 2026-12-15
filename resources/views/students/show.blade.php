@php
    $phone = fn ($m) => $m ? \App\Support\Phone::display($m) : null;
    $rows = [
        'Card number' => $student->card_number,
        'Full name' => $student->full_name,
        'Gender' => ucfirst($student->gender),
        'Grade' => $student->grade?->name,
        'Birthday' => $student->birthday?->format('j M Y'),
        'School' => $student->school,
        'NIC' => $student->nic,
        'Student mobile' => $phone($student->student_mobile),
        'WhatsApp' => $phone($student->whatsapp_mobile),
        'Email' => $student->email,
        'Address' => $student->address,
        'Parent mobile' => $phone($student->guardian_mobile),
        'Parent name' => $student->guardian_name,
        'Parent NIC' => $student->guardian_nic,
        'Note' => $student->note,
    ];
@endphp

<x-layouts.app :title="$student->initial_name.' · Nexora Tutor'">
    <a href="{{ route('students.index') }}" class="text-sm font-medium text-brand-700 hover:underline">&larr; All students</a>

    <div class="mt-4 flex flex-wrap items-center gap-5">
        @include('students.partials.avatar', ['student' => $student, 'size' => 'h-20 w-20 text-2xl'])
        <div class="flex-1">
            <h1 class="text-2xl font-bold tracking-tight text-navy-900">{{ $student->initial_name }}</h1>
            <p class="mt-1 font-mono text-sm font-semibold text-navy-500">{{ $student->card_number }}</p>
        </div>
        <a href="{{ route('students.edit', $student->id) }}" class="rounded-xl px-4 py-2 font-medium text-navy-700 ring-1 ring-navy-100 hover:bg-white">Edit</a>
        <a href="{{ route('cards.replace', ['card' => $student->card_number]) }}" class="btn-light">Replace card</a>
        <a href="{{ route('enrollments.create', $student->id) }}" class="btn-light">Add to class</a>
        <a href="{{ route('payments.index', ['student' => $student->id]) }}" class="btn-primary">Pay class fees</a>
    </div>

    {{-- Active / inactive (never deleted) --}}
    @if (! $student->is_active)
        <div class="mt-6 flex flex-wrap items-center gap-3 rounded-2xl bg-amber-50 px-4 py-3 ring-1 ring-amber-200">
            <div class="flex-1 text-sm text-amber-900">
                <b>Inactive</b> since {{ $student->inactive_at?->timezone(config('services.nexora.timezone', 'Asia/Colombo'))->format('j M Y') }}
                · {{ $student->inactive_reason === 'no_attendance' ? 'no attendance for '.\App\Services\Students\InactiveStudents::DAYS.' days' : 'switched off' }}.
                Scanning the card makes the student active again.
            </div>
            <form method="POST" action="{{ route('students.active', $student->id) }}">
                @csrf
                <input type="hidden" name="active" value="1">
                <button class="btn-dark !py-2">Make active</button>
            </form>
        </div>
    @endif

    <dl class="mt-6 divide-y divide-navy-50 panel">
        @foreach ($rows as $label => $value)
            @if (filled($value))
                <div class="flex justify-between gap-4 px-5 py-3 text-sm">
                    <dt class="text-navy-500">{{ $label }}</dt>
                    <dd class="text-right font-medium">{{ $value }}</dd>
                </div>
            @endif
        @endforeach
    </dl>

    {{-- Admissions: paid / not paid, pay now or later --}}
    @php
        // Admission is paid once: normal fee OR an offer. After that, nothing more to pay.
        $paidAdmission = collect($admissions)->firstWhere('paid', true);
        $unpaid = $paidAdmission ? collect() : collect($admissions)->where('paid', false)->where('is_active', true)->values();
        $admissions = $paidAdmission ? collect($admissions)->where('paid', true)->values()->all() : $admissions;
        $rs = fn ($v) => 'Rs. '.number_format((float) $v, 2);
    @endphp
    <section class="mt-6 panel p-5"
             x-data="{ open: @js(request()->boolean('admission') && $unpaid->isNotEmpty()) }">
        <div class="flex items-center justify-between gap-3">
            <h2 class="font-semibold">Admission</h2>
            @if ($unpaid->isNotEmpty())
                <button type="button" @click="open = true" class="rounded-xl bg-navy-900 px-4 py-2 text-sm font-semibold text-white hover:bg-navy-700">Pay admission</button>
            @endif
        </div>

        @if (empty($admissions))
            <p class="mt-2 text-sm text-navy-500">No admissions set. <a href="{{ route('admissions.index') }}" class="font-medium text-brand-700 hover:underline">Add admissions</a></p>
        @else
            <ul class="mt-3 divide-y divide-navy-50 text-sm">
                @foreach ($admissions as $a)
                    <li class="flex items-center justify-between gap-3 py-2">
                        <span>{{ $a['name'] }} <span class="text-navy-500">· {{ $rs($a['amount']) }}</span></span>
                        @if ($a['paid'])
                            <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">Paid · {{ $a['receipt_no'] }}</span>
                        @else
                            <span class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700">Not paid</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($paidAdmission)
            <p class="mt-1 text-xs text-navy-500">Admission is paid only once. A new card fee is paid in Replace card.</p>
        @endif
        @error('items') <p class="mt-2 text-sm font-medium text-red-600">{{ $message }}</p> @enderror

        @if ($receipts->isNotEmpty())
            <h3 class="mt-5 text-sm font-semibold text-navy-500">Receipts</h3>
            <ul class="mt-2 flex flex-wrap gap-2">
                @foreach ($receipts as $r)
                    <li>
                        <a href="{{ route('receipts.show', $r->id) }}"
                           @class(['rounded-lg px-2.5 py-1 font-mono text-xs font-semibold ring-1', 'bg-white ring-navy-100 hover:ring-brand-500' => ! $r->cancelled_at, 'bg-red-50 text-red-700 ring-red-200 line-through' => $r->cancelled_at])>
                            @php
                                $kinds = $r->items->pluck('kind')->unique();
                                $for = match (true) {
                                    $kinds->contains(\App\Models\ReceiptItem::CARD_REPLACE) => 'Card replace',
                                    $kinds->contains(\App\Models\ReceiptItem::CLASS_FEE) => 'Class fee',
                                    default => 'Admission',
                                };
                            @endphp
                            {{ $r->receipt_no }} · <span class="font-sans font-medium text-navy-500">{{ $for }}</span> · {{ $rs($r->total) }}
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif

        {{-- Popup: tick what is paid now --}}
        @if ($unpaid->isNotEmpty())
            <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-navy-900/50 p-4" @keydown.escape.window="open = false">
                <form method="POST" action="{{ route('students.admissions.pay', $student->id) }}" @click.outside="open = false"
                      class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl"
                      x-data="{ picked: [], amounts: @js($unpaid->pluck('amount', 'id')) }">
                    @csrf
                    <input type="hidden" name="client_uuid" value="{{ \App\Http\Controllers\Web\ReceiptController::newClientUuid() }}">
                    <h3 class="text-lg font-semibold">Admissions for {{ $student->initial_name }}</h3>
                    <p class="mt-1 text-sm text-navy-500">Tick what is paid now. Nothing ticked: just press Submit (no receipt).</p>

                    <div class="mt-4 space-y-2">
                        @foreach ($unpaid as $a)
                            <label class="flex cursor-pointer items-center gap-3 rounded-xl p-3 ring-1 ring-navy-100 has-[:checked]:bg-brand-50 has-[:checked]:ring-brand-500">
                                <input type="checkbox" name="admission_ids[]" value="{{ $a['id'] }}" x-model="picked" class="h-5 w-5">
                                <span class="flex-1 font-medium">{{ $a['name'] }}</span>
                                <span class="font-semibold">{{ $rs($a['amount']) }}</span>
                            </label>
                        @endforeach
                    </div>

                    <div class="mt-4 flex items-center justify-between text-sm">
                        <span class="text-navy-500">Total now</span>
                        <span class="text-lg font-semibold" x-text="'Rs. ' + picked.reduce((t, id) => t + Number(amounts[id] ?? 0), 0).toFixed(2)"></span>
                    </div>

                    <div class="mt-5 flex gap-2">
                        <button type="button" @click="open = false" class="flex-1 rounded-xl px-4 py-3 font-medium ring-1 ring-navy-100 hover:bg-navy-50">Later</button>
                        <button class="flex-1 rounded-xl bg-navy-900 px-4 py-3 font-semibold text-white hover:bg-navy-700">Submit</button>
                    </div>
                </form>
            </div>
        @endif
    </section>

    @if ($student->is_active)
        <form method="POST" action="{{ route('students.active', $student->id) }}" class="mt-8 text-right"
              onsubmit="return confirm('Make {{ $student->initial_name }} inactive? Nothing is deleted. Scanning the card makes the student active again.')">
            @csrf
            <input type="hidden" name="active" value="0">
            <button class="text-sm font-semibold text-navy-500 hover:text-red-600">Make inactive</button>
        </form>
    @endif
</x-layouts.app>
