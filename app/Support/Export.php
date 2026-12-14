<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * One list -> Excel (.xlsx) or PDF (a print page: Print -> Save as PDF,
 * so Sinhala shows right). ?format=xlsx | pdf
 */
class Export
{
    /**
     * @param  array<int, string>  $header
     * @param  array<int, array<int, string|int|float|null>>  $rows
     * @param  float|null  $total  shown in the last column of a Total row
     */
    public static function respond(Request $request, string $title, array $header, array $rows, array $widths = [], ?float $total = null, bool $wide = false)
    {
        $tenant = $request->user()->tenant;
        $file = Str::slug(($tenant->name ?? 'nexora').' '.$title) ?: 'export';

        $all = $rows;
        if ($total !== null) {
            $all[] = array_replace(array_fill(0, count($header), null), [0 => 'Total ('.count($rows).')', count($header) - 1 => $total]);
        }

        if ($request->input('format') === 'xlsx') {
            $path = SimpleXlsx::make(Str::limit($title, 28, ''), $header, $all, $widths);

            return response()->download($path, $file.'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend();
        }

        return view('exports.print', [
            'tenant' => $tenant, 'title' => $title, 'file' => $file, 'header' => $header,
            'rows' => $rows, 'total' => $total, 'count' => count($rows), 'wide' => $wide,
        ]);
    }
}
