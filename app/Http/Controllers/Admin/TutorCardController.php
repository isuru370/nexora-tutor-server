<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CardDesign;
use App\Models\IdCard;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TutorNotice;
use App\Models\TutorClass;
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
 *   POST /admin/tutors/{tenant}/cards/download   {count}  makes + locks the next cards,
 *                                                numbers + design (JSON) for the ZIP
 */
class TutorCardController extends Controller
{
    public const MAX_BACKGROUND_KB = 3072;

    public function __construct(protected CardService $cards)
    {
    }

    public function index(): View
    {
        $tenants = Tenant::query()
            // Nexora's own accounts are not tutors
            ->whereDoesntHave('users', fn ($q) => $q->where('is_super_admin', true))
            ->with('owner')
            // Waiting for approval first
            ->orderByRaw("CASE WHEN status = 'pending' AND profile_completed_at IS NOT NULL THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->get();

        $ids = $tenants->pluck('id');
        $classes = $this->countsBy(TutorClass::class, $ids);
        $students = $this->countsBy(Student::class, $ids);
        $cards = IdCard::query()->withoutGlobalScope('tenant')
            ->whereIn('tenant_id', $ids)
            ->groupBy('tenant_id')
            ->selectRaw('tenant_id, COUNT(*) as total, SUM(CASE WHEN student_id IS NULL AND disabled_at IS NULL THEN 1 ELSE 0 END) as free')
            ->get()
            ->keyBy('tenant_id');

        $tutors = $tenants->map(fn (Tenant $t) => [
            'tenant' => $t,
            'classes' => $classes[$t->id] ?? 0,
            'students' => $students[$t->id] ?? 0,
            'cards' => (int) ($cards[$t->id]->total ?? 0),
            'free' => (int) ($cards[$t->id]->free ?? 0),
            'updated_at' => self::lastUpdate($t),
        ]);

        return view('admin.index', [
            'tutors' => $tutors,
            'totals' => [
                'tutors' => $tenants->count(),
                'approved' => $tenants->where('status', 'approved')->count(),
                'to_approve' => $tenants->filter(fn ($t) => $t->status === 'pending' && $t->profile_completed_at)->count(),
                'classes' => array_sum($classes),
                'students' => array_sum($students),
                'cards' => (int) $cards->sum('total'),
            ],
        ]);
    }

    /** @return array<int, int> tenant_id => count */
    private function countsBy(string $model, $ids): array
    {
        return $model::query()->withoutGlobalScope('tenant')
            ->whereIn('tenant_id', $ids)
            ->groupBy('tenant_id')
            ->selectRaw('tenant_id, COUNT(*) as c')
            ->pluck('c', 'tenant_id')
            ->map(fn ($c) => (int) $c)
            ->all();
    }

    /** Last time the tutor changed their own profile */
    public static function lastUpdate(Tenant $tenant): ?\Illuminate\Support\Carbon
    {
        return $tenant->profile_updated_at ?? $tenant->profile_completed_at;
    }

    public function show(Tenant $tenant): View
    {
        $design = $tenant->cardDesign ?? new CardDesign(['width_mm' => 85.6, 'height_mm' => 54.0]);

        return view('admin.tutor', [
            'tenant' => $tenant->load('owner'),
            'logo' => \App\Models\Image::for(\App\Models\Image::LOGO, $tenant->id),
            'notices' => \App\Models\TutorNotice::query()->where('tenant_id', $tenant->id)->latest('id')->limit(10)->get(),
            'stats' => $this->cards->stats($tenant),
            'nextNumber' => $this->cards->nextNumber($tenant),
            'counts' => [
                'classes' => TutorClass::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->count(),
                'students' => Student::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->count(),
            ],
            'updatedAt' => self::lastUpdate($tenant),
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

    /**
     * Make the next {count} cards, lock them, and give the numbers + design
     * to the browser, which draws the PNGs and the ZIP. A card is downloaded
     * only once: the next download starts after it.
     */
    public function download(Request $request, Tenant $tenant): JsonResponse
    {
        $request->validate(['count' => ['required', 'integer', 'min:1', 'max:'.CardService::MAX_PER_GENERATE]]);

        $numbers = $this->cards->issue($tenant, (int) $request->input('count'));

        // Tell the tutor (app + web, no SMS)
        TutorNotice::create([
            'tenant_id' => $tenant->id,
            'level' => TutorNotice::INFO,
            'message' => 'Nexora ඔබට කාඩ්පත් '.$numbers->count().' ක් නිකුත් කළා ('.$numbers->first().' – '.$numbers->last().').',
            'sent_by' => $request->user()->id,
        ]);

        return response()->json([
            'numbers' => $numbers,
            'design' => $this->designJson($tenant->cardDesign ?? new CardDesign(['width_mm' => 85.6, 'height_mm' => 54.0])),
            'stats' => $this->cards->stats($tenant),
        ]);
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
