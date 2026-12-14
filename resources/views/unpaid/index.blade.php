@php
    $rs = fn ($v) => 'Rs. '.number_format((float) $v, 2);
@endphp

<x-layouts.app title="Unpaid admissions · Nexora Tutor">
    <div x-data="{ pay: null }" @keydown.escape.window="pay = null">

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Unpaid admissions</h1>
                <p class="mt-1 text-navy-500">Students who have not paid the admission yet.</p>
            </div>
            <form method="GET" class="relative w-full sm:w-72">
                <input name="search" value="{{ $search }}" placeholder="Name, card or mobile"
                       class="block w-full rounded-xl border-0 bg-white py-2.5 pr-3.5 pl-10 shadow-soft ring-1 ring-navy-100 focus:ring-2 focus:ring-brand-500">
                <svg class="absolute top-3 left-3 h-5 w-5 text-navy-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M21 21l-4.3-4.3M10.5 18a7.5 7.5 0 1 0 0-15 7.5 7.5 0 0 0 0 15z"/></svg>
            </form>
        </div>

        {{-- Summary --}}
        <div class="mt-6 grid grid-cols-2 gap-3 sm:max-w-md">
            <div class="panel p-4">
                <div class="text-2xl font-bold tracking-tight text-amber-700">{{ count($rows) }}</div>
                <div class="text-xs font-medium text-navy-500">{{ Str::plural('student', count($rows)) }} not paid</div>
            </div>
            <div class="panel p-4">
                <div class="text-2xl font-bold tracking-tight">{{ $rs($total) }}</div>
                <div class="text-xs font-medium text-navy-500">At least to collect</div>
            </div>
        </div>

        @error('items')
            <div class="mt-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-700 ring-1 ring-red-200">{{ $message }}</div>
        @enderror

        @if (empty($rows))
            <div class="panel mt-6 p-10 text-center">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-50 text-2xl">🎉</div>
                <p class="mt-4 font-semibold">{{ $search !== '' ? 'No unpaid student found' : 'Everyone has paid' }}</p>
                <p class="mt-1 text-sm text-navy-500">{{ $search !== '' ? 'Try another name or card.' : 'No admission is waiting.' }}</p>
            </div>
        @else
            <ul class="panel mt-6 divide-y divide-navy-50">
                @foreach ($rows as ['student' => $s, 'admissions' => $admissions, 'total' => $min])
                    @php
                        $popup = [
                            'id' => $s->id,
                            'name' => $s->initial_name,
                            'card' => $s->card_number,
                            'admissions' => $admissions->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'amount' => (float) $a->amount])->values(),
                        ];
                    @endphp
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3 sm:px-5">
                        <a href="{{ route('students.show', $s->id) }}" class="flex min-w-0 flex-1 items-center gap-3">
                            @include('students.partials.avatar', ['student' => $s, 'size' => 'h-10 w-10 text-sm'])
                            <span class="min-w-0">
                                <span class="block truncate font-semibold">{{ $s->initial_name }}</span>
                                <span class="text-xs text-navy-500">
                                    <span class="font-mono">{{ $s->card_number }}</span>
                                    @if ($s->grade) · Grade {{ $s->grade->name }} @endif
                                    · joined {{ $s->created_at?->diffForHumans() }}
                                </span>
                            </span>
                        </a>
                        <span class="chip bg-amber-50 text-amber-700">{{ $admissions->count() > 1 ? 'From '.$rs($min) : $rs($min) }}</span>
                        <button type="button" @click="pay = @js($popup)" class="btn-dark !py-2">Pay</button>
                    </li>
                @endforeach
            </ul>
        @endif

        {{-- Pay: choose ONE admission (normal fee or an offer) --}}
        <template x-if="pay">
            <div class="fixed inset-0 z-50 flex items-end justify-center bg-navy-950/50 p-4 backdrop-blur-sm sm:items-center" @click.self="pay = null">
                <form method="POST" :action="'{{ url('students') }}/' + pay.id + '/admissions'" class="panel w-full max-w-md p-6"
                      x-data="{ chosen: pay.admissions.length === 1 ? String(pay.admissions[0].id) : '' }">
                    @csrf
                    <input type="hidden" name="client_uuid" value="{{ \App\Http\Controllers\Web\ReceiptController::newClientUuid() }}">
                    <input type="hidden" name="back" value="unpaid">
                    <input type="hidden" name="admission_ids[]" :value="chosen">

                    <h2 class="text-lg font-semibold">Admission</h2>
                    <p class="text-sm text-navy-500"><span x-text="pay.name"></span> · <span class="font-mono" x-text="pay.card"></span></p>

                    <div class="mt-5 space-y-2">
                        <template x-for="a in pay.admissions" :key="a.id">
                            <button type="button" @click="chosen = String(a.id)"
                                    class="flex w-full items-center justify-between rounded-2xl px-4 py-3 text-left ring-1 transition"
                                    :class="chosen === String(a.id) ? 'bg-brand-50 ring-2 ring-brand-500' : 'bg-white ring-navy-100 hover:ring-brand-300'">
                                <span class="flex items-center gap-3">
                                    <span class="flex h-5 w-5 items-center justify-center rounded-full ring-2" :class="chosen === String(a.id) ? 'ring-brand-600' : 'ring-navy-100'">
                                        <span x-show="chosen === String(a.id)" class="h-2.5 w-2.5 rounded-full bg-brand-600"></span>
                                    </span>
                                    <span class="font-medium" x-text="a.name"></span>
                                </span>
                                <span class="font-semibold" x-text="'Rs. ' + a.amount.toLocaleString('en-LK', { minimumFractionDigits: 2 })"></span>
                            </button>
                        </template>
                    </div>
                    <p class="mt-3 text-xs text-navy-500">Choose one. Admission is paid only once.</p>

                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" @click="pay = null" class="btn-light">Later</button>
                        <button class="btn-primary" :disabled="!chosen" :class="!chosen && 'opacity-50'">Pay &amp; receipt</button>
                    </div>
                </form>
            </div>
        </template>
    </div>
</x-layouts.app>
