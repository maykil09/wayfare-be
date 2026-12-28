<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Shared\Enums\AccountStatus;
use App\Shared\Enums\ErrorCode;
use App\Shared\Enums\PlatformRole;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthService
{
    /**
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function register(array $data, Request $request): User
    {
        $user = User::create([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'password' => $data['password'],
            'status' => AccountStatus::Active,
            'platform_role' => PlatformRole::User,
            'preferences' => [],
        ]);

        event(new Registered($user));

        if (! config('auth.require_email_verification', false)) {
            Auth::guard('web')->login($user);

            if ($request->hasSession()) {
                $request->session()->regenerate();
            }
        }

        return $user;
    }

    /**
     * @param  array{email: string, password: string, remember?: bool}  $credentials
     */
    public function login(array $credentials, Request $request): User
    {
        $user = User::query()
            ->where('email', strtolower($credentials['email']))
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        if (! $user->isActive()) {
            throw new BusinessRuleException(
                'Your account is not active.',
                403,
                ErrorCode::Unauthorized,
            );
        }

        if (config('auth.require_email_verification', false) && ! $user->hasVerifiedEmail()) {
            throw new BusinessRuleException(
                'Please verify your email address before signing in.',
                403,
                ErrorCode::Unauthorized,
            );
        }

        Auth::guard('web')->login($user, (bool) ($credentials['remember'] ?? false));

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return $user;
    }

    public function logout(Request $request): void
    {
        $user = $request->user();

        if ($user !== null && method_exists($user, 'currentAccessToken')) {
            $token = $user->currentAccessToken();

            if ($token !== null && method_exists($token, 'delete')) {
                $token->delete();
            }
        }

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }
}
