<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveHouse
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $membership = $request->user()?->activeMembership;

        if ($membership === null || $membership->house->isArchived()) {
            return redirect()->route('onboarding');
        }

        $request->attributes->set('membership', $membership);
        $request->attributes->set('house', $membership->house);

        return $next($request);
    }
}
