import { describe, expect, it } from 'vitest';
import { adjacentMonth, formatShortDate } from '@/lib/money';

describe('formatShortDate', () => {
    it('formats a YYYY-MM-DD date as day and short month', () => {
        expect(formatShortDate('2026-12-01')).toBe('1 Dec');
        expect(formatShortDate('2027-02-28')).toBe('28 Feb');
    });
});

describe('adjacentMonth', () => {
    it('rolls December over to January of the next year', () => {
        expect(adjacentMonth('2026-12', 1)).toBe('2027-01');
        expect(adjacentMonth('2027-01', -1)).toBe('2026-12');
    });
});
