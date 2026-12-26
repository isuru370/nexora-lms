<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Tenancy\CurrentTeacher;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The staff panel of a site:
 *  - the owner agrees to the terms in force before anything else
 *  - a locked site shows staff only the lock page; the owner also gets
 *    Billing (to see the bill and how to pay) and the terms
 */
class EnsureSiteOpen
{
    /** Pages that stay open when locked, or before agreeing. */
    private const ALWAYS = ['manage.logout', 'manage.terms', 'manage.terms.accept', 'manage.billing', 'manage.billing.cycle'];

    public function __construct(private CurrentTeacher $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();
        $site = $this->current->get();

        if ($user === null || $site === null || $user->teacher_id !== $site->id || $request->routeIs(...self::ALWAYS)) {
            return $next($request);
        }

        if ($user->isOwner() && ! $site->agreedToTerms()) {
            return redirect()->route('manage.terms');
        }

        if ($site->isLocked()) {
            return response()->view('manage.locked', ['site' => $site, 'user' => $user], 403);
        }

        return $next($request);
    }
}
