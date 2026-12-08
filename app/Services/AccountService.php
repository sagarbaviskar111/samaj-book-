<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Member self-service account changes, shared by the website and the API. */
class AccountService
{
    public const FIELDS = ['name', 'email', 'gotra', 'state', 'district', 'city', 'area'];

    /** @param array<string, mixed> $data */
    public function update(User $user, array $data, ?UploadedFile $avatar, ?string $password): void
    {
        if ($avatar) {
            $path = $avatar->store('avatars', 'public');
            if ($user->avatar) {
                Storage::disk('public')->delete($user->avatar);
            }
            $data['avatar'] = $path;
        }

        if (filled($password)) {
            $data['password'] = $password;
        }

        $user->fill($data)->save();
    }

    /** DPDP Act: members can delete their own account and all their data. */
    public function delete(User $user): void
    {
        foreach ($user->biodatas()->with('photos')->get() as $biodata) {
            foreach ($biodata->photos as $photo) {
                Storage::disk('public')->delete($photo->path);
            }
        }
        if ($user->avatar) {
            Storage::disk('public')->delete($user->avatar);
        }

        $user->tokens()->delete(); // polymorphic, so no database cascade
        $user->delete(); // cascades to biodata, interests, posts, likes, comments...
    }
}
