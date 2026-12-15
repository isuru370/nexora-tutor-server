<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\AppLinkController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\CardReplaceController;
use App\Http\Controllers\Web\ReceiptController;
use App\Http\Controllers\Web\ReportController;
use App\Services\Reports\AdmissionReport;
use App\Support\HtmlPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /api/v1/reports/file?to=/reports/summary?month=2026-12&format=xlsx|pdf
 *
 * The web report the app has open, as a file to share or save:
 *   xlsx -> the Excel file
 *   pdf  -> a real PDF of the print page (made on the server with Chrome)
 */
class ReportFileController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'to' => ['required', 'string', 'max:500'],
            'format' => ['required', 'in:xlsx,pdf'],
        ]);
        $to = '/'.ltrim($data['to'], '/');
        $path = (string) parse_url($to, PHP_URL_PATH);
        abort_unless(AppLinkController::allowed($to), 422, 'This page cannot be saved from the app.');

        parse_str((string) parse_url($to, PHP_URL_QUERY), $query);
        $query = ['format' => $data['format'], 'app_file' => 1] + array_diff_key($query, ['page' => 1, 'format' => 1]);

        // The same request the website gets, as this user
        $sub = Request::create($path, 'GET', $query);
        $sub->setUserResolver(fn () => $request->user());
        app()->instance('request', $sub);

        $response = match (true) {
            str_starts_with($path, '/unpaid-admissions') => app(ReceiptController::class)->export($sub, app(AdmissionReport::class)),
            str_starts_with($path, '/cards/report') => app(CardReplaceController::class)->exportReport($sub),
            default => app(ReportController::class)->show($sub, $this->tab($path)),
        };
        if ($response instanceof Response && ! $response instanceof \Illuminate\Http\Response) {
            app()->instance('request', $request);

            return $response;                       // the Excel file
        }

        // Rendered while the website request is still the current one
        $html = $response instanceof View ? $response->render() : (string) $response->getContent();
        app()->instance('request', $request);
        $title = preg_match('~<title>(.*?)</title>~s', $html, $m) ? trim(html_entity_decode($m[1])) : 'report';

        // A real PDF, made on the server
        $name = (Str::slug($title) ?: 'report').'.pdf';
        try {
            $pdf = HtmlPdf::make($this->inlineStyles($html));
        } catch (\RuntimeException $e) {
            report($e);
            abort(503, $e->getMessage());
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'X-File-Name' => $name,
        ]);
    }

    private function tab(string $path): string
    {
        $tab = trim(Str::after($path, '/reports'), '/') ?: 'class';
        abort_unless(array_key_exists($tab, ReportController::TABS), 404);

        return $tab;
    }

    /** <link href=".../build/assets/app.css"> -> <style>…</style>, so the phone needs nothing else */
    private function inlineStyles(string $html): string
    {
        $html = preg_replace('~<link[^>]+rel="preload"[^>]*>~', '', $html);

        return preg_replace_callback('~<link[^>]+href="[^"]*?/build/(assets/[^"]+\.css)"[^>]*>~', function ($m) {
            $file = public_path('build/'.$m[1]);

            return is_file($file) ? '<style>'.file_get_contents($file).'</style>' : $m[0];
        }, $html);
    }
}
