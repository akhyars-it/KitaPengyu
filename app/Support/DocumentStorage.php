<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class DocumentStorage
{
    public const DISK = 'supabase';

    public const RULES = ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,pdf'];

    public function storeReceipt(UploadedFile $file, ?string $replacing = null): string
    {
        return $this->store($file, 'receipts', $replacing);
    }

    public function storeProof(UploadedFile $file, ?string $replacing = null): string
    {
        return $this->store($file, 'proofs', $replacing);
    }

    public function delete(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    public function temporaryUrl(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        try {
            return Storage::disk(self::DISK)->temporaryUrl($path, now()->addMinutes(15));
        } catch (Throwable) {
            return Storage::disk(self::DISK)->url($path);
        }
    }

    private function store(UploadedFile $file, string $directory, ?string $replacing): string
    {
        if ($replacing) {
            Storage::disk(self::DISK)->delete($replacing);
        }

        return $file->store($directory, self::DISK);
    }
}
