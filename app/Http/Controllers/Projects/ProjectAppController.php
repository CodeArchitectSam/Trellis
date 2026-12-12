<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

/**
 * Serves the single-page application shell for project deep links.
 *
 * The shell contains no project data. The Vue router redirects guests to the
 * login page and every data request is authorised by the JSON API, which keeps
 * the SPA able to refresh deep links while remaining token based.
 */
class ProjectAppController extends Controller
{
    /**
     * Render the SPA shell for a project section.
     */
    public function __invoke(): View
    {
        return view('spa');
    }
}
