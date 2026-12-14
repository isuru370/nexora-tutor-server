<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Profile\TutorSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Web settings: same rules as the app. Voice settings are kept in this browser. */
class SettingsController extends Controller
{
    public function edit(Request $request): View
    {
        return view('settings.edit', ['tenant' => $this->tenant($request)]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        TutorSettings::save($this->tenant($request), $request->validate(TutorSettings::RULES));

        return redirect()->route('settings.edit')->with('status', 'Settings saved.');
    }

    /** Always the latest row (sender ID may have just been approved) */
    private function tenant(Request $request): Tenant
    {
        return Tenant::query()->findOrFail($request->user()->tenant_id);
    }
}
