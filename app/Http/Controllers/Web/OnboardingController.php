<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Auth\LoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** First web login: teacher name + the class name students know. */
class OnboardingController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (! LoginService::needsOnboarding($user)) {
            return redirect()->route('classes.index');
        }

        return view('onboarding', ['user' => $user, 'tenant' => $user->tenant]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'business_name' => ['required', 'string', 'max:150'],
            'subject' => ['nullable', 'string', 'max:100'],
        ]);

        DB::transaction(function () use ($user, $data) {
            $user->update(['name' => $data['name']]);
            $user->tenant->update([
                'name' => $data['business_name'],
                'subject' => $data['subject'] ?? null,
            ]);
        });

        return redirect()->route('classes.index');
    }
}
