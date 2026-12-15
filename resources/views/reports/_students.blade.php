{{-- Students by class. $data = Reports::studentsByClass() --}}
@forelse ($page ?? $data as $group)
    <section class="mb-4 break-inside-avoid overflow-hidden panel">
        <div class="flex items-center justify-between bg-navy-50 px-4 py-2.5">
            <h3 class="font-semibold">{{ $group['name'] }}</h3>
            <span class="text-sm text-navy-500">{{ $group['students']->count() }} {{ Str::plural('student', $group['students']->count()) }}</span>
        </div>
        <table class="w-full text-sm">
            <tbody class="divide-y divide-navy-50">
                @foreach ($group['students'] as $i => $e)
                    <tr class="hover:bg-surface">
                        <td class="w-10 px-4 py-2 text-navy-500">{{ $i + 1 }}</td>
                        <td class="px-2 py-2 font-mono text-xs">{{ $e->student->card_number }}</td>
                        <td class="px-2 py-2"><a href="{{ route('students.show', $e->student->id) }}" class="font-medium hover:text-brand-700">{{ $e->student->initial_name }}</a></td>
                        <td class="px-2 py-2 text-navy-500">{{ $e->student->grade ? 'Grade '.$e->student->grade->name : '' }}</td>
                        <td class="px-2 py-2 whitespace-nowrap">{{ \App\Support\Phone::display($e->student->guardian_mobile) }}</td>
                        <td class="px-4 py-2 text-right">
                            @if ($e->free_card) <span class="chip bg-sky-50 text-sky-700">Free card</span>
                            @else <span class="text-xs text-navy-500">{{ $e->feeOption?->name }} · Rs. {{ number_format((float) $e->feeOption?->amount, 2) }}</span> @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
@empty
    <x-empty :title="request('q') ? 'No students found' : 'No students in classes yet'" icon="🎓" class="!mt-0" />
@endforelse
@if ($page)<div class="mt-4 print:hidden">{{ $page->links() }}</div>@endif
