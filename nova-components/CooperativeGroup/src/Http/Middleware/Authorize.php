<?php

namespace Setbc\CooperativeGroup\Http\Middleware;

use Laravel\Nova\Nova;

class Authorize
{
    /**
     * Handle the incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return \Illuminate\Http\Response
     */
    public function handle($request, $next)
    {
        $tool = collect(Nova::registeredTools())->first(function ($tool) {
            return $tool instanceof \Setbc\CooperativeGroup\CooperativeGroup;
        });

        return optional($tool)->authorize($request) ? $next($request) : abort(403);
    }
}