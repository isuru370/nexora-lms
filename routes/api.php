<?php

use App\Http\Controllers\Api\NexoraMonthController;
use Illuminate\Support\Facades\Route;

/*
| Machine-to-machine calls, on a site's own subdomain (the site is found
| from the host by ResolveTenant). No sessions or cookies here.
*/

// The institute's Nexora reads one month of online money (X-Lms-Key).
Route::get('nexora/month', NexoraMonthController::class)
    ->middleware('throttle:30,1')
    ->name('api.nexora.month');
