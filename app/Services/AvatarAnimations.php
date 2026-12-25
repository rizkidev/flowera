<?php

namespace App\Services;

use App\Events\AvatarStateChanged;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Shared animated-avatar upload used by the co-admin API (any user)
 * and the worker API (own user only). Multipart fields named by
 * state (idle/working/building/waking/milestone), animated WebP/GIF,
 * max 2 MB each, at least one file. Syncs avatar_path when the
 * uploaded state is the active one or idle, deletes replaced files,
 * and broadcasts so open pages swap the avatar live.
 */
class AvatarAnimations
{
    /**
     * @return array<int, string>|null uploaded state names, or null
     *         when no file was sent (caller returns 422)
     */
    public static function storeFromRequest(Request $request, User $target): ?array
    {
        $rules = [];
        foreach (User::AVATAR_STATES as $state) {
            $rules[$state] = ['nullable', 'file', 'image', 'mimes:webp,gif', 'max:2048'];
        }
        $request->validate($rules);

        $uploaded = [];
        foreach (User::AVATAR_STATES as $state) {
            if ($request->hasFile($state)) {
                $file = $request->file($state);
                if (UploadGuard::fileError($file->getRealPath() ?: '', $file->getClientOriginalName())) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        $state => 'File ditolak: format executable/script tidak diizinkan di Flowera.',
                    ]);
                }
                $uploaded[$state] = $file;
            }
        }
        if ($uploaded === []) {
            return null;
        }

        $animations = is_array($target->avatar_animations) ? $target->avatar_animations : [];
        $oldPaths = [];
        foreach ($uploaded as $state => $file) {
            if (! empty($animations[$state]) && is_string($animations[$state])) {
                $oldPaths[] = $animations[$state];
            }
            // Extension comes from server detection only, never the
            // client name (a WebP named shell.php must not be stored
            // with a .php suffix).
            $ext = strtolower($file->guessExtension() ?: 'webp');
            if (! in_array($ext, ['webp', 'gif'], true)) {
                $ext = 'webp';
            }
            $name = $state . '-' . Str::random(16) . '.' . $ext;
            $animations[$state] = $file->storeAs("avatars/animations/{$target->id}", $name, 'public');
        }

        $updates = ['avatar_animations' => $animations];
        $activeState = $target->avatar_state;
        if (isset($animations[$activeState]) && isset($uploaded[$activeState])) {
            $updates['avatar_path'] = $animations[$activeState];
        } elseif (isset($uploaded['idle'])) {
            $updates['avatar_path'] = $animations['idle'];
        }
        $target->update($updates);
        $target->refresh();

        foreach ($oldPaths as $oldPath) {
            if ($oldPath !== $target->avatar_path
                && ! in_array($oldPath, $animations, true)
                && str_starts_with($oldPath, 'avatars/')) {
                Storage::disk('public')->delete($oldPath);
            }
        }

        try {
            broadcast(new AvatarStateChanged($target));
        } catch (\Throwable $e) {
            report($e);
        }

        return array_keys($uploaded);
    }
}
