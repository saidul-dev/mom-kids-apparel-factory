<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Whether the signed-in user may open a URL, judged from the `permission:`
 * middleware on its route (route and controller middleware alike). Used by
 * the sidebar so a menu item never leads to "Access Denied".
 */
class RouteAccess
{
    public static function allows(?string $url): bool
    {
        $user = auth()->user();

        if (! $url || ! $user || ! str_starts_with($url, url('/'))) {
            return true;
        }

        return static::check(strtok($url, '?'), $user);
    }

    protected static function check(string $path, $user): bool
    {
        try {
            $route = Route::getRoutes()->match(Request::create($path));
        } catch (HttpException) {
            return true;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware) || ! str_starts_with($middleware, 'permission:')) {
                continue;
            }

            $permissions = explode('|', explode(',', substr($middleware, strlen('permission:')))[0]);

            if (! collect($permissions)->contains(fn ($p) => $user->can($p))) {
                return false;
            }
        }

        return true;
    }
}
