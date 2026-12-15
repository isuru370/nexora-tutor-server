<x-layouts.guest title="Waiting for approval · Nexora Tutor">
    @if ($stage === \App\Support\TutorStage::PENDING)
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-brand-100 text-2xl">⏳</div>
        <h1 class="mt-4 text-center text-2xl font-bold tracking-tight text-navy-900">Thank you!</h1>
        <p class="mt-2 text-center text-navy-500">
            Your profile is with Nexora. We will check it and approve your account soon.
            You can use the app as soon as it is approved.
        </p>
    @else
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-red-50 text-2xl">!</div>
        <h1 class="mt-4 text-center text-2xl font-bold tracking-tight text-navy-900">{{ $stage === \App\Support\TutorStage::SUSPENDED ? 'Account suspended' : 'Not approved' }}</h1>
        <p class="mt-2 text-center text-navy-500">{{ \App\Support\TutorStage::message($stage) }}</p>
        @if ($tenant->status_note)
            <p class="mt-3 rounded-xl bg-navy-50 px-4 py-3 text-sm">{{ $tenant->status_note }}</p>
        @endif
    @endif

    <div class="mt-8 flex flex-col gap-2">
        <a href="{{ route('waiting') }}" class="rounded-xl bg-navy-900 px-4 py-3 text-center font-semibold text-white hover:bg-navy-700">Check again</a>
        <a href="{{ route('profile.edit') }}" class="rounded-xl px-4 py-3 text-center font-medium text-navy-700 ring-1 ring-navy-100 hover:bg-navy-50">View my profile</a>
    </div>
</x-layouts.guest>
