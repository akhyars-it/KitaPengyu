/**
 * Mirrors DocumentStorage::ACCEPT on the server: JPG, PNG, WebP, HEIC/HEIF
 * and PDF receipts and payment proofs.
 */
export const DOCUMENT_ACCEPT =
    '.jpg,.jpeg,.png,.webp,.heic,.heif,.pdf,image/jpeg,image/png,image/webp,image/heic,image/heif,application/pdf';

export const DOCUMENT_FORMATS_HINT = 'JPG, PNG, WebP, HEIC or PDF · max 5 MB';

/** Matches DocumentStorage::format() on the server. */
export type DocumentFormat = 'pdf' | 'image' | 'heic' | 'file';

/**
 * Link text for a stored receipt or proof. HEIC opens in few browsers, so it
 * is offered as a download.
 */
export function documentLinkLabel(format: DocumentFormat | null | undefined): string {
    switch (format) {
        case 'pdf':
            return 'View PDF';
        case 'image':
            return 'View image';
        case 'heic':
            return 'Download HEIC';
        default:
            return 'View file';
    }
}

export function formatFileSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

/** "transfer.pdf · 245 KB" for the file a user just picked. */
export function describeSelectedFile(file: File): string {
    return `${file.name} · ${formatFileSize(file.size)}`;
}
