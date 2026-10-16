<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNoActiveHouse
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $membership = $request->user()?->activeMembership;

        if ($membership && ! $membership->house->isArchived()) {
            return redirect()->route('dashboard');
        }

        return $next($request);
    }
}
