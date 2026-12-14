{{--
    New student page, right after Save (the page stays open):
      1. tick the admissions paid now -> Submit
      2. the receipt here: Print / Add to class / Cancel
    Cancel closes it: the form is already empty for the next student.
--}}
@php $rs = fn ($v) => 'Rs. '.number_format((float) $v, 2); @endphp

<div x-data="{
        open: true,
        step: @js($savedAdmissions->isEmpty() ? 'done' : 'tick'),
        picked: [],
        amounts: @js($savedAdmissions->pluck('amount', 'id')),
        busy: false,
        error: '',
        html: null,
        get total() { return this.picked.reduce((t, id) => t + Number(this.amounts[id] ?? 0), 0) },
        async submit() {
            this.busy = true; this.error = '';
            try {
                const response = await fetch(@js(route('students.admissions.pay', $saved->id)), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify({ client_uuid: @js((string) \Illuminate\Support\Str::uuid()), admission_ids: this.picked }),
                });
                const json = await response.json();
                if (!response.ok) throw new Error(json.message ?? 'Could not save the payment.');
                this.html = json.html;
                this.step = 'done';
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },
    }"
     x-show="open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-navy-900/50 p-4">
    <div class="max-h-full w-full max-w-md overflow-y-auto rounded-2xl bg-white p-6 shadow-xl">

        {{-- 1. Admissions --}}
        <div x-show="step === 'tick'">
            <h3 class="text-lg font-semibold">Admissions for {{ $saved->initial_name }}</h3>
            <p class="mt-1 text-sm text-navy-500">Tick what is paid now. Nothing paid: just press Submit.</p>

            <div class="mt-4 space-y-2">
                @foreach ($savedAdmissions as $a)
                    <label class="flex cursor-pointer items-center gap-3 rounded-xl p-3 ring-1 ring-navy-100 has-[:checked]:bg-brand-50 has-[:checked]:ring-brand-500">
                        <input type="checkbox" value="{{ $a['id'] }}" x-model.number="picked" class="h-5 w-5">
                        <span class="flex-1 font-medium">{{ $a['name'] }}</span>
                        <span class="font-semibold">{{ $rs($a['amount']) }}</span>
                    </label>
                @endforeach
            </div>

            <div class="mt-4 flex items-center justify-between text-sm">
                <span class="text-navy-500">Total now</span>
                <span class="text-lg font-semibold" x-text="'Rs. ' + total.toFixed(2)"></span>
            </div>
            <p class="mt-2 text-sm text-red-600" x-text="error"></p>

            <button type="button" @click="submit()" :disabled="busy"
                    class="mt-4 w-full rounded-xl bg-navy-900 px-4 py-3 font-semibold text-white hover:bg-navy-700 disabled:opacity-50">
                <span x-show="!busy">Submit</span><span x-show="busy">Saving...</span>
            </button>
        </div>

        {{-- 2. Receipt + next --}}
        <div x-show="step === 'done'">
            <h3 class="text-lg font-semibold print:hidden">{{ $saved->initial_name }} saved</h3>
            <p x-show="!html" class="mt-1 text-sm text-navy-500 print:hidden">No admission paid now.</p>
            <div x-html="html"></div>

            <div class="mt-5 flex flex-wrap gap-2 print:hidden">
                <button type="button" @click="open = false" class="flex-1 rounded-xl px-4 py-3 font-medium ring-1 ring-navy-100 hover:bg-navy-50">Cancel</button>
                <button type="button" x-show="html" @click="window.print()" class="flex-1 rounded-xl px-4 py-3 font-semibold ring-1 ring-navy-100 hover:bg-navy-50">Print</button>
                {{-- Add to class page comes in the next step: the student's page for now --}}
                <a href="{{ route('students.show', $saved->id) }}" class="flex-1 rounded-xl bg-navy-900 px-4 py-3 text-center font-semibold text-white hover:bg-navy-700">Add to class</a>
            </div>
        </div>
    </div>
</div>
