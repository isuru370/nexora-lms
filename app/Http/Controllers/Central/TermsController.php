<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use Illuminate\View\View;

/**
 * The terms of service and the price list, for anyone to read.
 */
class TermsController extends Controller
{
    public function __invoke(): View
    {
        return view('central.terms', ['terms' => PlatformSetting::terms(), 'pricing' => PlatformSetting::pricing()]);
    }
}
