{{-- Cancel popup (needs x-data with "cancel": {id, no, name, total}) --}}
<template x-if="cancel">
    <div class="fixed inset-0 z-50 flex items-end justify-center bg-navy-950/50 p-4 backdrop-blur-sm sm:items-center" @click.self="cancel = null">
        <form method="POST" :action="'{{ url('receipts') }}/' + cancel.id + '/cancel'" class="panel w-full max-w-md p-6">
            @csrf
            <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-red-50 text-red-600">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg>
            </div>
            <h2 class="mt-4 text-lg font-semibold">Cancel <span class="font-mono" x-text="cancel.no"></span>?</h2>
            <p class="text-sm text-navy-500"><span x-text="cancel.name"></span> · <span x-text="cancel.total"></span></p>
            <label class="mt-5 block text-sm font-medium text-navy-700">Why?</label>
            <input name="reason" required maxlength="255" placeholder="Paid twice / wrong student"
                   class="mt-1 block w-full rounded-xl border-0 bg-surface px-3.5 py-2.5 ring-1 ring-navy-100 focus:bg-white focus:ring-2 focus:ring-brand-500">
            <p class="mt-3 text-xs text-navy-500">The receipt is kept (marked cancelled) but not counted as income. This cannot be undone.</p>
            <div class="mt-6 flex justify-end gap-2">
                <button type="button" @click="cancel = null" class="btn-light">Keep it</button>
                <button class="inline-flex items-center justify-center rounded-xl bg-red-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-red-700">Cancel receipt</button>
            </div>
        </form>
    </div>
</template>
