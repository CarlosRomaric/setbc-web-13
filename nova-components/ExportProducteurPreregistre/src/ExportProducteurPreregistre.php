<?php

namespace Setbc\ExportProducteurPreregistre;

use Laravel\Nova\Nova;
use Laravel\Nova\Tool;

class ExportProducteurPreregistre extends Tool
{
    /**
     * Perform any tasks that need to happen when the tool is booted.
     *
     * @return void
     */
    public function boot()
    {
        Nova::script('export-producteur-preregistre', __DIR__.'/../dist/js/tool.js');
        Nova::style('export-producteur-preregistre', __DIR__.'/../dist/css/tool.css');
    }

    /**
     * Build the view that renders the navigation links for the tool.
     *
     * @return \Illuminate\View\View
     */
    public function renderNavigation()
    {
        return view('export-producteur-preregistre::navigation');
    }
}
