<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\BusinessRuleException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->isActive()) {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            throw new BusinessRuleException(
                'Your account is not active.',
                403,
                ErrorCode::Unauthorized,
            );
        }

        return $next($request);
    }
}
