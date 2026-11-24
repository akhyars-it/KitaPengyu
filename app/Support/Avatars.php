<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Profile pictures live on object storage (they used to sit on the local
 * public disk, which Railway wipes on every deploy). They are served
 * through an authenticated app route with a stable, versioned URL so
 * browsers can cache them.
 */
final class Avatars
{
    /**
     * Disk used before avatars moved to object storage. Read-only fallback.
     */
    public const LEGACY_DISK = 'public';

    public static function disk(): string
    {
        return config('filesystems.avatar_disk', DocumentStorage::DISK);
    }

    public function store(UploadedFile $file): string
    {
        $path = $file->store('avatars', self::disk());

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('The profile picture could not be uploaded.');
        }

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        Storage::disk(self::disk())->delete($path);
        Storage::disk(self::LEGACY_DISK)->delete($path);
    }

    public function url(User $user): ?string
    {
        if ($user->profile_picture === null || $user->profile_picture === '') {
            return null;
        }

        return route('avatars.show', [
            'user' => $user->getKey(),
            'v' => substr(sha1($user->profile_picture), 0, 12),
        ]);
    }

    public function response(string $path): ?StreamedResponse
    {
        foreach ([self::disk(), self::LEGACY_DISK] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return Storage::disk($disk)->response($path, null, [
                    'Cache-Control' => 'private, max-age=86400',
                ]);
            }
        }

        return null;
    }
}
