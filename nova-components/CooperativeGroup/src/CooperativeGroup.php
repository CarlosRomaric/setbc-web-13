<?php

namespace Setbc\CooperativeGroup;

use Laravel\Nova\Nova;
use Laravel\Nova\Tool;

class CooperativeGroup extends Tool
{
    /**
     * Perform any tasks that need to happen when the tool is booted.
     *
     * @return void
     */
    public function boot()
    {
        Nova::script('cooperative-group', __DIR__.'/../dist/js/tool.js');
        Nova::style('cooperative-group', __DIR__.'/../dist/css/tool.css');
    }

    /**
     * Build the view that renders the navigation links for the tool.
     *
     * @return \Illuminate\View\View
     */
    public function renderNavigation()
    {
        return view('cooperative-group::navigation');
    }

    /**
     * Determine if the given request can access this tool.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return bool
     */
    public function authorize($request)
    {
        // Allow access to authenticated Nova users
        return true;
    }
}