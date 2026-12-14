<x-layouts.app title="Admin · Nexora Tutor">
    <h1 class="text-2xl font-semibold">Tutors</h1>
    <p class="mt-1 text-navy-500">Pick a tutor to set their card prefix, upload their card design, make and download ID cards.</p>

    <div class="mt-6 overflow-x-auto rounded-2xl bg-white ring-1 ring-navy-100">
        <table class="w-full text-sm">
            <thead class="bg-navy-50 text-left text-xs uppercase tracking-wide text-navy-500">
                <tr>
                    <th class="px-5 py-3">Tutor</th>
                    <th class="px-5 py-3">Status</th>
                    <th class="px-5 py-3">Mobile</th>
                    <th class="px-5 py-3">Prefix</th>
                    <th class="px-5 py-3 text-right">Students</th>
                    <th class="px-5 py-3 text-right">Cards</th>
                    <th class="px-5 py-3 text-right">Not printed</th>
                    <th class="px-5 py-3 text-right">Free</th>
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
                            <div class="text-xs text-navy-500">{{ $t->owner?->name }}</div>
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
                            @if ($t->sms_sender_status === 'requested')
                                <span class="ml-1 whitespace-nowrap rounded-full bg-brand-50 px-2.5 py-1 text-xs font-semibold text-brand-700" title="SMS sender name requested">SMS name</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-navy-500">{{ $t->owner ? \App\Support\Phone::display($t->owner->mobile) : '' }}</td>
                        <td class="px-5 py-3 font-mono font-semibold">{{ $t->card_prefix ?? '—' }}</td>
                        <td class="px-5 py-3 text-right">{{ $row['students'] }}</td>
                        <td class="px-5 py-3 text-right">{{ $row['cards']['total'] }}</td>
                        <td @class(['px-5 py-3 text-right', 'font-semibold text-amber-600' => $row['cards']['not_printed'] > 0])>{{ $row['cards']['not_printed'] }}</td>
                        <td class="px-5 py-3 text-right">{{ $row['cards']['free'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-5 py-8 text-center text-navy-500">No tutors yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.app>
