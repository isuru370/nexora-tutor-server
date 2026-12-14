<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CardDesign;
use App\Models\IdCard;
use App\Models\Student;
use App\Models\Tenant;
use App\Services\Cards\CardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Super admin (web only): every tutor's ID cards.
 *
 *   GET  /admin                                  tutors
 *   GET  /admin/tutors/{tenant}                  prefix, design, generate, download
 *   PUT  /admin/tutors/{tenant}/prefix
 *   POST /admin/tutors/{tenant}/design           background upload and/or layout
 *   POST /admin/tutors/{tenant}/cards            generate {count}
 *   GET  /admin/tutors/{tenant}/cards/download   ?count=25[&from=1]  numbers + design (JSON)
 *   POST /admin/tutors/{tenant}/cards/printed    {numbers[]}  after the ZIP was made
 */
class TutorCardController extends Controller
{
    public const MAX_BACKGROUND_KB = 3072;

    public function __construct(protected CardService $cards)
    {
    }

    public function index(): View
    {
        $tutors = Tenant::query()
            // Nexora's own accounts are not tutors
            ->whereDoesntHave('users', fn ($q) => $q->where('is_super_admin', true))
            ->with('owner')
            ->withCount([
                'users',
            ])
            // Waiting for approval first
            ->orderByRaw("CASE WHEN status = 'pending' AND profile_completed_at IS NOT NULL THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->get()
            ->map(fn (Tenant $t) => [
                'tenant' => $t,
                'students' => Student::query()->withoutGlobalScope('tenant')->where('tenant_id', $t->id)->count(),
                'cards' => $this->cards->stats($t),
            ]);

        return view('admin.index', ['tutors' => $tutors]);
    }

    public function show(Tenant $tenant): View
    {
        $design = $tenant->cardDesign ?? new CardDesign(['width_mm' => 85.6, 'height_mm' => 54.0]);

        return view('admin.tutor', [
            'tenant' => $tenant->load('owner'),
            'logo' => \App\Models\Image::for(\App\Models\Image::LOGO, $tenant->id),
            'notices' => \App\Models\TutorNotice::query()->where('tenant_id', $tenant->id)->latest('id')->limit(10)->get(),
            'stats' => $this->cards->stats($tenant),
            'design' => $this->designJson($design),
            'recent' => IdCard::query()->withoutGlobalScope('tenant')
                ->where('tenant_id', $tenant->id)
                ->with(['student' => fn ($q) => $q->withoutGlobalScope('tenant')])
                ->orderByDesc('sequence')
                ->limit(12)
                ->get(),
        ]);
    }

    public function prefix(Request $request, Tenant $tenant): RedirectResponse
    {
        $request->validate(['prefix' => ['required', 'string', 'max:10']]);
        $this->cards->setPrefix($tenant, $request->input('prefix'));

        return back()->with('status', 'Prefix saved.');
    }

    public function design(Request $request, Tenant $tenant): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'background' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:'.self::MAX_BACKGROUND_KB],
            'remove_background' => ['nullable', 'boolean'],
            'layout' => ['nullable', 'array'],
            'layout.qr.x' => ['nullable', 'numeric', 'between:0,200'],
            'layout.qr.y' => ['nullable', 'numeric', 'between:0,200'],
            'layout.qr.size' => ['nullable', 'numeric', 'between:5,80'],
            'layout.number.x' => ['nullable', 'numeric', 'between:0,200'],
            'layout.number.y' => ['nullable', 'numeric', 'between:0,200'],
            'layout.number.width' => ['nullable', 'numeric', 'between:5,200'],
            'layout.number.font' => ['nullable', 'numeric', 'between:1,20'],
            'layout.number.color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'layout.number.bold' => ['nullable', 'boolean'],
            'layout.number.align' => ['nullable', 'in:left,center,right'],
        ]);

        $design = CardDesign::query()->firstOrNew(['tenant_id' => $tenant->id]);

        if ($file = $request->file('background')) {
            $design->background = base64_encode((string) file_get_contents($file->getRealPath()));
            $design->background_mime = $file->getMimeType();
        } elseif (! empty($data['remove_background'])) {
            $design->background = null;
            $design->background_mime = null;
        }

        if (isset($data['layout'])) {
            $layout = $data['layout'];
            if (isset($layout['number']['bold'])) {
                $layout['number']['bold'] = (bool) $layout['number']['bold'];
            }
            $design->layout = array_replace_recursive($design->fullLayout(), $layout);
        }

        $design->updated_by = $request->user()->id;
        $design->save();

        return $request->expectsJson()
            ? response()->json(['message' => 'Design saved.', 'design' => $this->designJson($design)])
            : back()->with('status', 'Design saved.');
    }

    public function generate(Request $request, Tenant $tenant): RedirectResponse
    {
        $request->validate(['count' => ['required', 'integer', 'min:1', 'max:'.CardService::MAX_PER_GENERATE]]);
        $numbers = $this->cards->generate($tenant, (int) $request->input('count'));

        return back()->with('status', $numbers->count().' cards made: '.$numbers->first().' to '.$numbers->last().'.');
    }

    public function download(Request $request, Tenant $tenant): JsonResponse
    {
        $request->validate([
            'count' => ['required', 'integer', 'min:1', 'max:'.CardService::MAX_PER_GENERATE],
            'from' => ['nullable', 'integer', 'min:1'],
        ]);

        $from = $request->filled('from') ? (int) $request->input('from') : null;

        return response()->json([
            'numbers' => $this->cards->forDownload($tenant, (int) $request->input('count'), $from),
            'design' => $this->designJson($tenant->cardDesign ?? new CardDesign(['width_mm' => 85.6, 'height_mm' => 54.0])),
        ]);
    }

    public function printed(Request $request, Tenant $tenant): JsonResponse
    {
        $data = $request->validate([
            'numbers' => ['required', 'array', 'max:'.CardService::MAX_PER_GENERATE],
            'numbers.*' => ['string', 'max:50'],
        ]);

        $this->cards->markPrinted($tenant, $data['numbers']);

        return response()->json(['stats' => $this->cards->stats($tenant)]);
    }

    private function designJson(CardDesign $design): array
    {
        return [
            'width' => (float) ($design->width_mm ?: 85.6),
            'height' => (float) ($design->height_mm ?: 54.0),
            'background' => $design->backgroundDataUrl(),
            'layout' => $design->fullLayout(),
        ];
    }
}
