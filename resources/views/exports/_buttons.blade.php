@unless (session('in_app'))
{{-- Excel + PDF buttons: @include('exports._buttons', ['route' => 'students.export', 'query' => [...]]) --}}
<a href="{{ route($route, ($query ?? []) + ['format' => 'xlsx']) }}" class="btn-light" title="Download Excel">
    <svg class="h-5 w-5 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9zM14 3v6h6M8 13l4 4M12 13l-4 4"/></svg>
    Excel
</a>
<a href="{{ route($route, ($query ?? []) + ['format' => 'pdf']) }}" target="_blank" class="btn-light" title="PDF (Print → Save as PDF)">
    <svg class="h-5 w-5 text-red-600" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9zM14 3v6h6M9 15h6M9 18h4"/></svg>
    PDF
</a>
@endunless
