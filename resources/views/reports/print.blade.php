{{-- Print page: the browser saves it as a PDF (Print -> Save as PDF) --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ \Illuminate\Support\Str::slug(($tenant->name ?? 'nexora').' '.$title) }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        @media print { .no-print { display: none !important; } body { background: #fff; } * { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    </style>
</head>
<body class="bg-surface font-sans text-navy-900">
    @unless (request()->boolean('app_file'))
    <div class="no-print flex items-center justify-between gap-3 border-b border-navy-100 bg-white px-4 py-3 text-sm">
        <span class="text-navy-500">Choose <b>Save as PDF</b> as the printer to download the PDF.</span>
        <button type="button" onclick="window.print()" class="btn-dark">Print / Save PDF</button>
    </div>
    @endunless
    <div class="mx-auto max-w-[1100px] p-6 print:p-0">
        <div class="mb-4 flex items-end justify-between border-b-4 border-brand-500 pb-3">
            <div>
                <div class="text-sm font-bold text-brand-700">{{ $tenant->name ?? 'Nexora Tutor' }}</div>
                <h1 class="text-xl font-bold">{{ $title }}</h1>
            </div>
            <div class="text-right text-xs text-navy-500">Made {{ now(\App\Services\Reports\Reports::tz())->format('j M Y, g:i A') }}</div>
        </div>
        @include('reports._body')
        <p class="mt-4 text-[10px] text-navy-500">Nexora Tutor</p>
    </div>
    @unless (request()->boolean('app_file'))
    <script>window.addEventListener('load', () => setTimeout(() => window.print(), 400));</script>
    @endunless
</body>
</html>
