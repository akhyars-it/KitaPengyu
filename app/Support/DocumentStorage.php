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
     * The one upload rule for receipts and payment proofs: JPG, PNG, WebP,
     * HEIC/HEIF (phone photos) or PDF, up to 5 MB. `mimes` checks the file's
     * content (PHP fileinfo), not its name, so a renamed file is judged by
     * what it really is. Use RULES for optional uploads, REQUIRED_RULES
     * otherwise.
     */
    public const RULES = ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,heic,heif,pdf'];

    public const REQUIRED_RULES = ['required', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,heic,heif,pdf'];

    /**
     * For <input accept>, kept beside the rule so the two never drift
     * (mirrored in resources/js/lib/documents.ts).
     */
    public const ACCEPT = '.jpg,.jpeg,.png,.webp,.heic,.heif,.pdf,image/jpeg,image/png,image/webp,image/heic,image/heif,application/pdf';

    /**
     * Safe display format of a stored document, from its extension only, so
     * links can say "View PDF" without the page ever seeing the raw path.
     *
     * @return 'pdf'|'image'|'heic'|'file'|null
     */
    public static function format(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'pdf' => 'pdf',
            'jpg', 'jpeg', 'png', 'webp' => 'image',
            'heic', 'heif' => 'heic',
            default => 'file',
        };
    }

    /**
     * House Admin DuitNow / bank QR image shown to housemates when paying.
     *
     * @var list<string>
     */
    public const PAYMENT_QR_RULES = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'];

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

    public function storePaymentQr(UploadedFile $file): string
    {
        return $this->store($file, 'payment-qrs');
    }

    /**
     * Stable authenticated URL for the house payment QR (versioned for cache busting).
     */
    public function paymentQrUrl(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        return route('house.payment-qr', [
            'v' => substr(sha1($path), 0, 12),
        ]);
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
