<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Offering;
use App\Tenancy\CurrentTeacher;
use Illuminate\View\View;

class LandingController extends Controller
{
    public function __invoke(CurrentTeacher $current): View
    {
        $site = $current->require();
        $offerings = Offering::query()->published()->with('instructor')->orderBy('subject')->orderBy('sort')->get();

        return view('tenant.landing', [
            'teacher' => $site,
            'offerings' => $offerings->groupBy('subject'),
            // Institute teachers who have a published class, as students see them.
            'instructors' => $site->isInstitute()
                ? $offerings->pluck('instructor')->filter(fn ($user) => $user?->isActive() && $user->show_on_site)->unique('id')->sortBy('name')->values()
                : collect(),
        ]);
    }
}
