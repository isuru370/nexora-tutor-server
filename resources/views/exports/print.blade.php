{{-- Print page: the browser saves it as a PDF (Print -> Save as PDF) --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $file }}</title>
    <style>
        @page { size: A4 {{ $wide ? 'landscape' : 'portrait' }}; margin: 12mm 10mm; }
        * { box-sizing: border-box; }
        body { font-size: {{ $wide ? '10px' : '12px' }}; font-family: 'Inter', 'Segoe UI', 'Iskoola Pota', 'Noto Sans Sinhala', system-ui, sans-serif; color: #13334c; margin: 0; }
        .bar { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 12px 16px; background: #f4f7fa; border-bottom: 1px solid #e1e9f0; }
        .bar button { background: #13334c; color: #fff; border: 0; border-radius: 10px; padding: 10px 16px; font-weight: 600; cursor: pointer; }
        .page { padding: 20px 24px; }
        .head { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 3px solid #36c3d7; padding-bottom: 10px; }
        h1 { margin: 0; font-size: 20px; }
        .muted { color: #5b7489; }
        table { width: 100%; border-collapse: collapse; margin-top: 14px; }
        th { text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .06em; color: #5b7489; background: #eef3f7; padding: 7px 8px; }
        td { padding: 7px 8px; border-bottom: 1px solid #eef3f7; vertical-align: top; }
        td.num, th.num { text-align: right; white-space: nowrap; }
        tfoot td { font-weight: 700; font-size: 13px; border-top: 2px solid #13334c; border-bottom: 0; }
        tr { page-break-inside: avoid; }
        @media print { .bar { display: none; } .page { padding: 0; } }
    </style>
</head>
<body>
    @unless (request()->boolean('app_file'))
    <div class="bar">
        <span class="muted">Choose <b>Save as PDF</b> as the printer to download the PDF.</span>
        <button type="button" onclick="window.print()">Print / Save PDF</button>
    </div>
    @endunless

    <div class="page">
        <div class="head">
            <div>
                <h1>{{ $tenant->name ?? 'Nexora Tutor' }}</h1>
                <div class="muted" style="margin-top:4px">{{ $title }}</div>
            </div>
            <div class="muted" style="text-align:right">
                {{ $count }} {{ Str::plural('row', $count) }}<br>
                Made {{ now(\App\Services\Reports\AdmissionReport::tz())->format('j M Y, g:i A') }}
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    @foreach ($header as $i => $h)
                        <th @class(['num' => $total !== null && $i === count($header) - 1])>{{ $h }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        @foreach (array_values($row) as $i => $cell)
                            <td @class(['num' => $total !== null && $i === count($header) - 1])>{{ is_float($cell) ? number_format($cell, 2) : $cell }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($header) }}" class="muted" style="text-align:center;padding:24px">Nothing in this list.</td></tr>
                @endforelse
            </tbody>
            @if ($total !== null)
            <tfoot>
                <tr>
                    <td colspan="{{ count($header) - 1 }}">Total</td>
                    <td class="num">Rs. {{ number_format($total, 2) }}</td>
                </tr>
            </tfoot>
            @endif
        </table>
        <p class="muted" style="margin-top:18px;font-size:10px">Nexora Tutor</p>
    </div>

    @unless (request()->boolean('app_file'))

    <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>

    @endunless
</body>
</html>
