<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Image;
use App\Models\Tenant;
use App\Support\PlatformSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Super admin: approve tutors, SMS sender names, prices.
 *
 *   POST /admin/tutors/{tenant}/status   {status: approved|rejected|suspended, note?}
 *   POST /admin/tutors/{tenant}/sender   {status: approved|rejected}
 *   GET  /admin/tutors/{tenant}/logo     the tutor's logo
 *   GET  /admin/settings                 SMS prices     PUT saves
 */
class TutorController extends Controller
{
    public function status(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:approved,rejected,suspended'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $tenant->forceFill([
            'status' => $data['status'],
            'status_note' => $data['note'] ?? null,
            'approved_at' => $data['status'] === Tenant::APPROVED ? now() : $tenant->approved_at,
            'approved_by' => $data['status'] === Tenant::APPROVED ? $request->user()->id : $tenant->approved_by,
        ])->save();

        return back()->with('status', ($tenant->name ?? 'Tutor').': '.$data['status'].'.');
    }

    public function sender(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:approved,rejected']]);

        abort_unless($tenant->sms_sender_name, 422);
        $tenant->forceFill(['sms_sender_status' => $data['status']])->save();

        return back()->with('status', 'Sender name '.$tenant->sms_sender_name.': '.$data['status'].'.');
    }

    public function logo(Tenant $tenant): Response
    {
        $image = Image::query()->where('kind', Image::LOGO)->where('owner_id', $tenant->id)->firstOrFail()->makeVisible('data');

        return response($image->bytes(), 200, ['Content-Type' => $image->mime]);
    }

    public function settings(): View
    {
        return view('admin.settings', ['values' => PlatformSettings::all(), 'fields' => PlatformSettings::FIELDS]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (array_keys(PlatformSettings::FIELDS) as $key) {
            $rules[$key] = ['nullable', 'numeric', 'min:0', 'max:1000000'];
        }

        PlatformSettings::save($request->validate($rules));

        return back()->with('status', 'Prices saved.');
    }
}
