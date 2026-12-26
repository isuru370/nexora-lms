<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Services\Billing\Terms;
use App\Tenancy\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Owner only: agree to the terms in force (first time, or a new version).
 */
class TermsController extends Controller
{
    public function show(CurrentTeacher $current): View
    {
        return view('manage.terms', [
            'site' => $current->require(),
            'terms' => PlatformSetting::terms(),
            'pricing' => PlatformSetting::pricing(),
        ]);
    }

    public function accept(Request $request, CurrentTeacher $current, Terms $terms): RedirectResponse
    {
        $request->validate(['agree' => ['accepted']], ['agree.accepted' => __('Tick the box to agree.')]);
        $terms->accept($current->require(), $request->user(), $request->ip());

        return redirect()->route('manage.dashboard')->with('status', __('Thank you. You agreed to the terms.'));
    }
}
