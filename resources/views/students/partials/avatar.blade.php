@if ($student->hasPhoto())
    <img src="{{ route('students.photo', $student->id) }}?v={{ $student->photo_updated_at->timestamp }}" alt=""
         class="{{ $size }} shrink-0 rounded-full object-cover ring-2 ring-white">
@else
    <span class="{{ $size }} flex shrink-0 items-center justify-center rounded-full bg-brand-100 font-semibold text-brand-700">
        {{ strtoupper(mb_substr(preg_replace('/^([A-Za-z]\.\s*)+/', '', $student->initial_name) ?: $student->initial_name, 0, 1)) }}
    </span>
@endif
