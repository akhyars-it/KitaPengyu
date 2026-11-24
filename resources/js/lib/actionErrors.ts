/**
 * Validation keys the server uses for whole-action failures (not tied to a
 * form field). These would otherwise be silent, so the layout shows them.
 */
export const ACTION_ERROR_KEYS = [
    'payment',
    'deposit',
    'expense',
    'member',
    'member_id',
    'house',
    'house_code',
    'expense_participant_ids',
] as const;

export function actionErrors(errors: Record<string, string> | undefined | null): string[] {
    if (!errors) {
        return [];
    }

    return ACTION_ERROR_KEYS.flatMap((key) => (errors[key] ? [errors[key]] : []));
}
