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
            <h1 class="text-2xl font-semibold">{{ $student->initial_name }}</h1>
            <p class="mt-1 font-mono text-sm font-semibold text-navy-500">{{ $student->card_number }}</p>
        </div>
        <a href="{{ route('students.edit', $student->id) }}" class="rounded-xl px-4 py-2 font-medium text-navy-700 ring-1 ring-navy-100 hover:bg-white">Edit</a>
    </div>

    <dl class="mt-6 divide-y divide-navy-50 rounded-2xl bg-white ring-1 ring-navy-100">
        @foreach ($rows as $label => $value)
            @if (filled($value))
                <div class="flex justify-between gap-4 px-5 py-3 text-sm">
                    <dt class="text-navy-500">{{ $label }}</dt>
                    <dd class="text-right font-medium">{{ $value }}</dd>
                </div>
            @endif
        @endforeach
    </dl>
</x-layouts.app>
