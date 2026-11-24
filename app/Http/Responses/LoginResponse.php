<?php

namespace App\Http\Responses;

use App\Support\Navigation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends the user to the home screen of their role after login: Admin/Financeiro to
 * `dashboard`, Operacional to `orders.index`.
 */
class LoginResponse implements LoginResponseContract
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        if ($request->wantsJson()) {
            return new JsonResponse(['two_factor' => false]);
        }

        $routeName = Navigation::homeRouteForRole($request->user());

        $target = $routeName !== null && Route::has($routeName)
            ? route($routeName)
            : route('home');

        return redirect()->to($target);
    }
}
