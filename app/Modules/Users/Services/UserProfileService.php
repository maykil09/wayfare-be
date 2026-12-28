<?php

namespace App\Modules\Users\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class UserProfileService
{
    /**
     * @param  array{name?: string, email?: string}  $data
     */
    public function updateProfile(User $user, array $data): User
    {
        if (array_key_exists('email', $data)) {
            $data['email'] = strtolower($data['email']);

            if ($data['email'] !== $user->email) {
                $user->email_verified_at = null;
            }
        }

        $user->fill($data);
        $user->save();

        return $user->refresh();
    }

    public function updateProfilePhoto(User $user, UploadedFile $photo): User
    {
        $previousPhoto = $user->profile_photo;
        $path = $photo->store('profile-photos', 'public');

        $user->forceFill([
            'profile_photo' => $path,
        ])->save();

        if ($previousPhoto && Storage::disk('public')->exists($previousPhoto)) {
            Storage::disk('public')->delete($previousPhoto);
        }

        return $user->refresh();
    }

    public function deleteProfilePhoto(User $user): User
    {
        if ($user->profile_photo && Storage::disk('public')->exists($user->profile_photo)) {
            Storage::disk('public')->delete($user->profile_photo);
        }

        $user->forceFill([
            'profile_photo' => null,
        ])->save();

        return $user->refresh();
    }

    /**
     * @param  array<string, mixed>  $preferences
     */
    public function updatePreferences(User $user, array $preferences): User
    {
        $user->forceFill([
            'preferences' => array_merge($user->preferences ?? [], $preferences),
        ])->save();

        return $user->refresh();
    }

    public function updatePassword(User $user, string $password): User
    {
        $user->forceFill([
            'password' => Hash::make($password),
        ])->save();

        return $user->refresh();
    }
}
