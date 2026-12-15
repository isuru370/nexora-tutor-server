@php
    $phone = config('services.nexora.contact_phone');
    $email = config('services.nexora.admin_email') ?: 'info@nexorait.lk';
@endphp
<x-legal.layout title="Privacy policy">
    <p class="text-sm text-navy-500">Last updated: 15 December 2026</p>

    <p>Nexora Tutor is an app and website made by <b>NexoraIT</b> (Sri Lanka) for private tutors. Tutors use it to keep
        their classes, students, QR attendance, class fees and receipts. This policy says what information is kept, why,
        and how it is protected.</p>

    <h2>1. Who is responsible</h2>
    <p>The tutor decides which students are added and what is written about them. NexoraIT keeps and processes this
        information for the tutor, only to run Nexora Tutor. For questions, contact us (section 10).</p>

    <h2>2. Information we keep</h2>
    <ul>
        <li><b>About the tutor:</b> name, mobile number, email, business name, address, town, subjects and grades, profile photo and logo.</li>
        <li><b>About students (added by the tutor):</b> name, ID card number, grade, gender, birthday, school, address, the parent's mobile and WhatsApp numbers, and a photo if the tutor adds one.</li>
        <li><b>Class records:</b> classes, time tables, which classes each student is in, attendance, class fees, admissions, receipts and expenses.</li>
        <li><b>Technical:</b> login codes (deleted after a short time), and error logs needed to fix problems.</li>
    </ul>

    <h2>3. Why we use it</h2>
    <ul>
        <li>To let the tutor log in, run classes, mark attendance, take fees and print or share receipts and reports.</li>
        <li>To send SMS messages the tutor turns on (login codes, receipts, attendance, class changes) to the tutor and to parents.</li>
        <li>To send email codes and service messages to the tutor.</li>
        <li>To keep the service safe and working.</li>
    </ul>
    <p>We do not sell any information, we do not show advertisements, and we do not use student information for any other purpose.</p>

    <h2>4. Camera</h2>
    <p>The app uses the camera only to scan the QR code on a student's ID card and, if the tutor chooses, to take a
        student or profile photo. Camera pictures are not kept, except a photo the tutor saves on purpose.</p>

    <h2>5. Information on the phone</h2>
    <p>So the app works without internet, a copy of the tutor's classes, students, fees and attendance is kept on the
        phone in encrypted storage. It is sent to our server when the phone is online, and removed from the phone when the
        tutor logs out.</p>

    <h2>6. Who we share it with</h2>
    <ul>
        <li><b>SMS providers</b> in Sri Lanka, only the mobile number and the message text, to deliver SMS.</li>
        <li><b>Email provider</b>, only the tutor's email and the message, to deliver codes.</li>
        <li><b>Server hosting</b>, where the database is kept.</li>
        <li>When the law requires it.</li>
    </ul>

    <h2>7. Security</h2>
    <p>All connections use HTTPS. Each tutor can see only their own information. Logins need a one-time code, and
        Nexora staff logins also need an email code.</p>

    <h2>8. How long we keep it</h2>
    <p>Information is kept while the tutor's account is open. When the account is deleted, all of it is deleted
        (section 9). Database backups are kept for up to 14 days and then removed.</p>

    <h2>9. Deleting your account</h2>
    <p>Tutors can ask to delete their account and <b>all</b> its information from the app (<i>My profile → Delete my
        account</i>), from the website (<i>My profile</i>) or by contacting us. See
        <a href="{{ route('delete-account') }}" class="font-semibold text-brand-700 underline">Delete your account</a>.
        A parent who wants a student's information removed can ask the tutor, or contact us.</p>

    <h2>10. Contact</h2>
    <p>NexoraIT · Phone: {{ $phone }} · Email: <a href="mailto:{{ $email }}" class="text-brand-700 underline">{{ $email }}</a></p>
</x-legal.layout>
