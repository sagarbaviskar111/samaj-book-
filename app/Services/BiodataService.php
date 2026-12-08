<?php

namespace App\Services;

use App\Models\Biodata;
use App\Models\BiodataPhoto;
use App\Models\User;
use App\Support\BiodataImages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Owner write rules for biodata, shared by the website and the API. */
class BiodataService
{
    /** @param array<string, mixed> $data */
    public function create(User $user, array $data, bool $draft): Biodata
    {
        $biodata = new Biodata($data);
        $biodata->user_id = $user->id;
        $biodata->status = $draft ? 'draft' : 'pending';
        $biodata->save();

        return $biodata;
    }

    /**
     * Status rules: draft/rejected + submit => pending. Approved stays approved unless
     * name, dob or gender changed (photo uploads also re-queue, see addPhotos).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Biodata $biodata, array $data, bool $draft): void
    {
        $biodata->fill($data);
        $sensitive = $biodata->isDirty(['name', 'dob', 'gender']);

        if (! $draft) {
            if (in_array($biodata->status, ['draft', 'rejected'], true)) {
                $biodata->status = 'pending';
            } elseif ($biodata->status === 'approved' && $sensitive) {
                $biodata->status = 'pending';
                $biodata->verified = false;
            }
        }
        $biodata->save();
    }

    /** Owner actions: pause | resume | married. False when the current status does not allow it. */
    public function changeStatus(Biodata $biodata, string $action): bool
    {
        if ($action === 'pause' && $biodata->status === 'approved') {
            $biodata->status = 'paused';
        } elseif ($action === 'resume' && $biodata->status === 'paused') {
            $biodata->status = 'approved';
        } elseif ($action === 'married' && in_array($biodata->status, ['approved', 'paused', 'pending'], true)) {
            $biodata->status = 'married';
        } else {
            return false;
        }

        return $biodata->save();
    }

    public function delete(Biodata $biodata): void
    {
        Storage::disk('public')->deleteDirectory("biodata/{$biodata->id}");
        $biodata->delete();
    }

    /**
     * Callers check the BiodataImages::MAX_PHOTOS limit first. Unreadable files are skipped.
     *
     * @param  array<int, UploadedFile>  $files
     */
    public function addPhotos(Biodata $biodata, array $files): int
    {
        $added = 0;
        foreach ($files as $file) {
            $path = BiodataImages::store($file, $biodata->id);
            if (! $path) {
                continue;
            }
            $count = $biodata->photos()->count();
            $biodata->photos()->create(['path' => $path, 'is_primary' => $count === 0, 'sort' => $count]);
            $added++;
        }

        if ($added && $biodata->status === 'approved') {
            $biodata->status = 'pending'; // new photos need moderation
            $biodata->verified = false;
            $biodata->save();
        }

        return $added;
    }

    public function deletePhoto(BiodataPhoto $photo): void
    {
        $biodata = $photo->biodata;
        $wasPrimary = $photo->is_primary;
        Storage::disk('public')->delete($photo->path);
        $photo->delete();
        if ($wasPrimary && ($next = $biodata->photos()->first())) {
            $next->update(['is_primary' => true]);
        }
    }

    public function setPrimaryPhoto(BiodataPhoto $photo): void
    {
        $biodata = $photo->biodata;
        $biodata->photos()->update(['is_primary' => false]);
        $photo->update(['is_primary' => true, 'sort' => 0]);
        $sort = 1;
        foreach ($biodata->photos()->where('id', '!=', $photo->id)->get() as $other) {
            $other->update(['sort' => $sort++]);
        }
    }
}
