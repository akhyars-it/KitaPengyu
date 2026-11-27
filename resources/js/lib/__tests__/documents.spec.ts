import { describe, expect, it } from 'vitest';
import {
    DOCUMENT_ACCEPT,
    describeSelectedFile,
    documentLinkLabel,
    formatFileSize,
} from '@/lib/documents';

describe('documentLinkLabel', () => {
    it('labels each stored format', () => {
        expect(documentLinkLabel('pdf')).toBe('View PDF');
        expect(documentLinkLabel('image')).toBe('View image');
        expect(documentLinkLabel('heic')).toBe('Download HEIC');
        expect(documentLinkLabel('file')).toBe('View file');
        expect(documentLinkLabel(null)).toBe('View file');
    });
});

describe('formatFileSize', () => {
    it('uses B, KB and MB', () => {
        expect(formatFileSize(512)).toBe('512 B');
        expect(formatFileSize(245 * 1024)).toBe('245 KB');
        expect(formatFileSize(Math.round(1.24 * 1024 * 1024))).toBe('1.2 MB');
    });
});

describe('describeSelectedFile', () => {
    it('shows the picked file name and size', () => {
        const file = new File([new Uint8Array(2048)], 'transfer.heic', { type: 'image/heic' });

        expect(describeSelectedFile(file)).toBe('transfer.heic · 2 KB');
    });
});

describe('DOCUMENT_ACCEPT', () => {
    it('offers every server-accepted format and nothing else', () => {
        const accepted = DOCUMENT_ACCEPT.split(',');

        for (const extension of ['.jpg', '.jpeg', '.png', '.webp', '.heic', '.heif', '.pdf']) {
            expect(accepted).toContain(extension);
        }
        expect(accepted).not.toContain('.svg');
    });
});
