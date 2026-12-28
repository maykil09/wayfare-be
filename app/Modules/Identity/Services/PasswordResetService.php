<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordResetService
{
    public function sendResetLink(string $email): string
    {
        // Same answer for every outcome, so the endpoint never reveals who has an account.
        Password::sendResetLink(['email' => strtolower($email)]);

        return 'If an account exists for that email, a password reset link has been sent.';
    }

    /**
     * @param  array{token: string, email: string, password: string, password_confirmation: string}  $payload
     */
    public function reset(array $payload): string
    {
        $status = Password::reset(
            $payload,
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [__($status)],
            ]);
        }

        return __($status);
    }
}
