<x-layouts.app title="Admin · Nexora Tutor">
    <h1 class="text-2xl font-semibold">Tutors</h1>
    <p class="mt-1 text-navy-500">Every tutor using Nexora Tutor. Open one to approve, send a warning or make ID cards.</p>

    {{-- Totals --}}
    <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        @foreach ([
            'Tutors' => $totals['tutors'],
            'Approved' => $totals['approved'],
            'To approve' => $totals['to_approve'],
            'Classes' => $totals['classes'],
            'Students' => $totals['students'],
            'ID cards made' => $totals['cards'],
        ] as $label => $value)
            <div @class(['rounded-2xl bg-white px-4 py-3 ring-1', 'ring-amber-300' => $label === 'To approve' && $value > 0, 'ring-navy-100' => ! ($label === 'To approve' && $value > 0)])>
                <div class="text-2xl font-semibold">{{ number_format($value) }}</div>
                <div class="text-xs text-navy-500">{{ $label }}</div>
            </div>
        @endforeach
    </div>

    <div class="mt-6 overflow-x-auto rounded-2xl bg-white ring-1 ring-navy-100">
        <table class="w-full text-sm">
            <thead class="bg-navy-50 text-left text-xs uppercase tracking-wide text-navy-500">
                <tr>
                    <th class="px-5 py-3">Tutor</th>
                    <th class="px-5 py-3">Status</th>
                    <th class="px-5 py-3 text-right">Classes</th>
                    <th class="px-5 py-3 text-right">Students</th>
                    <th class="px-5 py-3 text-right">ID cards</th>
                    <th class="px-5 py-3">Joined</th>
                    <th class="px-5 py-3">Profile updated</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-navy-50">
                @forelse ($tutors as $row)
                    @php $t = $row['tenant']; @endphp
                    <tr class="hover:bg-navy-50">
                        <td class="px-5 py-3">
                            <a href="{{ route('admin.tutors.show', $t->id) }}" class="font-medium text-navy-900 hover:text-brand-700">
                                {{ $t->name ?? 'Not set up yet' }}
                            </a>
                            <div class="text-xs text-navy-500">
                                {{ $t->owner?->name }}
                                @if ($t->owner) · {{ \App\Support\Phone::display($t->owner->mobile) }} @endif
                            </div>
                        </td>
                        <td class="px-5 py-3">
                            @php
                                [$label, $class] = match (true) {
                                    $t->status === 'approved' => ['Approved', 'bg-emerald-50 text-emerald-700'],
                                    $t->status === 'rejected' => ['Rejected', 'bg-red-50 text-red-700'],
                                    $t->status === 'suspended' => ['Suspended', 'bg-red-50 text-red-700'],
                                    $t->profile_completed_at !== null => ['To approve', 'bg-amber-50 text-amber-700'],
                                    default => ['Signing up', 'bg-navy-50 text-navy-500'],
                                };
                            @endphp
                            <span class="whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold {{ $class }}">{{ $label }}</span>
                            @if ($t->deletion_requested_at)
                                <span class="ml-1 rounded-full bg-red-600 px-2 py-0.5 text-xs font-semibold text-white">Delete requested</span>
                            @endif
                            @if ($t->sms_sender_status === 'requested')
                                <a href="{{ route('admin.payments.index') }}" class="ml-1 whitespace-nowrap rounded-full bg-amber-400 px-2.5 py-1 text-xs font-semibold text-navy-900" title="SMS sender ID receipt to check">Receipt to check</a>
                            @elseif ($t->sms_sender_status === 'approved')
                                <span class="ml-1 whitespace-nowrap rounded-full bg-brand-50 px-2.5 py-1 font-mono text-xs font-semibold text-brand-700" title="SMS sender ID">{{ $t->sms_sender_name }}</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-right">{{ $row['classes'] }}</td>
                        <td class="px-5 py-3 text-right">{{ $row['students'] }}</td>
                        <td class="px-5 py-3 text-right">
                            {{ $row['cards'] }}
                            @if ($row['cards'] > 0)
                                <div @class(['text-xs font-semibold', 'text-red-600' => $row['free'] < \App\Services\Cards\CardService::LOW_STOCK, 'text-navy-500' => $row['free'] >= \App\Services\Cards\CardService::LOW_STOCK])>{{ $row['free'] }} in stock</div>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-5 py-3 text-navy-500" title="{{ $t->created_at?->format('d M Y, h:i A') }}">
                            {{ $t->created_at?->format('d M Y') }}
                        </td>
                        <td class="whitespace-nowrap px-5 py-3 text-navy-500" title="{{ $row['updated_at']?->format('d M Y, h:i A') }}">
                            {{ $row['updated_at']?->diffForHumans() ?? '—' }}
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-5 py-8 text-center text-navy-500">No tutors yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.app>
