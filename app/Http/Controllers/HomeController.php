<?php

namespace App\Http\Controllers;

use App\Support\Navigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /**
     * Send the authenticated user to the home screen of their profile.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $routeName = Navigation::homeRouteFor($request->user());

        abort_if($routeName === null, 404);

        return redirect()->route($routeName);
    }
}
