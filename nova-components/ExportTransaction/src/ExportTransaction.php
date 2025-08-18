<?php

namespace Setbc\ExportTransaction;

use Laravel\Nova\Nova;
use Laravel\Nova\Tool;

class ExportTransaction extends Tool
{
    /**
     * Perform any tasks that need to happen when the tool is booted.
     *
     * @return void
     */
    public function boot()
    {
        Nova::script('export-transaction', __DIR__.'/../dist/js/tool.js');
        Nova::style('export-transaction', __DIR__.'/../dist/css/tool.css');
    }

    /**
     * Build the view that renders the navigation links for the tool.
     *
     * @return \Illuminate\View\View
     */
    public function renderNavigation()
    {
        return view('export-transaction::navigation');
    }
}