<?php

declare(strict_types=1);

namespace Workbench\App\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Workbench\App\Models\User;

/** Signs the seeded person in, since the lookup endpoint and export downloads need a signed-in user. */
final class SignInTestPerson
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guest()) {
            Auth::login(User::query()->firstOrFail());
        }

        return $next($request);
    }
}
