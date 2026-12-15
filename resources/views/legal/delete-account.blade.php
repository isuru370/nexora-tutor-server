@php
    $phone = config('services.nexora.contact_phone');
    $email = config('services.nexora.admin_email') ?: 'info@nexorait.lk';
@endphp
<x-legal.layout title="Delete your Nexora Tutor account">
    <p>You can ask us to delete your Nexora Tutor account at any time. When it is deleted, <b>everything</b> in it is
        deleted for good: your profile, classes, students and their photos, attendance, class fees, receipts, expenses
        and ID card records. This cannot be undone.</p>

    <h2>How to ask</h2>
    <ol>
        <li><b>In the app:</b> open the menu → <i>My profile</i> → <i>Delete my account</i>.</li>
        <li><b>On the website:</b> log in → <i>My profile</i> → <i>Delete my account</i>.</li>
        <li><b>Without logging in:</b> call {{ $phone }} or email
            <a href="mailto:{{ $email }}?subject=Delete my Nexora Tutor account" class="text-brand-700 underline">{{ $email }}</a>
            from your registered mobile number / email and say "Delete my Nexora Tutor account".</li>
    </ol>

    <h2>What happens next</h2>
    <ul>
        <li>Your account and all its information are deleted within <b>{{ $days }} days</b>.</li>
        <li>Until then you can cancel the request from the same place.</li>
        <li>Backups that still hold the information are removed within 14 more days.</li>
        <li>Payment records may be kept only if the law requires it.</li>
    </ul>
</x-legal.layout>
