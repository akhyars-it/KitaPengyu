<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Receipts and payment proofs. Everything lives on one private bucket and
 * is only ever exposed through short-lived signed URLs.
 */
final class DocumentStorage
{
    public const DISK = 'documents';

    /**
     * The one upload rule for receipts and payment proofs: JPG, PNG or PDF,
     * up to 5 MB. Use RULES for optional uploads, REQUIRED_RULES otherwise.
     */
    public const RULES = ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,pdf'];

    public const REQUIRED_RULES = ['required', 'file', 'max:5120', 'mimes:jpg,jpeg,png,pdf'];

    /**
     * For <input accept>, kept beside the rule so the two never drift.
     */
    public const ACCEPT = '.jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf';

    public const URL_TTL_MINUTES = 15;

    public function storeReceipt(UploadedFile $file): string
    {
        return $this->store($file, 'receipts');
    }

    public function storeProof(UploadedFile $file): string
    {
        return $this->store($file, 'proofs');
    }

    public function storeBatchReceipt(UploadedFile $file): string
    {
        return $this->store($file, 'payment-receipts');
    }

    public function delete(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    /**
     * Delete a file only once the surrounding transaction has committed,
     * so a rollback never leaves a row pointing at a deleted file.
     */
    public function deleteAfterCommit(?string $path): void
    {
        if ($path !== null && $path !== '') {
            DB::afterCommit(fn () => $this->delete($path));
        }
    }

    /**
     * A short-lived signed URL. Never falls back to a permanent URL: if the
     * disk cannot sign, that is a configuration error and must surface.
     */
    public function temporaryUrl(?string $path, int $minutes = self::URL_TTL_MINUTES): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        try {
            return Storage::disk(self::DISK)->temporaryUrl($path, now()->addMinutes($minutes));
        } catch (Throwable $exception) {
            throw new RuntimeException('Could not create a signed URL for a private document.', previous: $exception);
        }
    }

    private function store(UploadedFile $file, string $directory): string
    {
        $path = $file->store($directory, self::DISK);

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('The document could not be uploaded.');
        }

        return $path;
    }
}
