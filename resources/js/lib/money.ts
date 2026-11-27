export function formatMyr(sen: number): string {
    return new Intl.NumberFormat('en-MY', {
        style: 'currency',
        currency: 'MYR',
    }).format(sen / 100);
}

export function formatMonth(yearMonth: string): string {
    const [year, month] = yearMonth.split('-').map(Number);

    return new Date(year, month - 1, 1).toLocaleDateString('en-MY', {
        month: 'long',
        year: 'numeric',
    });
}

export function adjacentMonth(yearMonth: string, offset: number): string {
    const [year, month] = yearMonth.split('-').map(Number);
    const date = new Date(year, month - 1 + offset, 1);

    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
}

/**
 * A short "1 Dec" style date for a `YYYY-MM-DD` value, built from its parts
 * so the browser's time zone can never shift it to the previous day.
 */
export function formatShortDate(isoDate: string): string {
    const [year, month, day] = isoDate.split('-').map(Number);

    return new Date(year, month - 1, day).toLocaleDateString('en-MY', {
        day: 'numeric',
        month: 'short',
    });
}
