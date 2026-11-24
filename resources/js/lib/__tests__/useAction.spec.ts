import { beforeEach, describe, expect, it, vi } from 'vitest';

const visit = vi.fn();
vi.mock('@inertiajs/vue3', () => ({ router: { visit: (...args: unknown[]) => visit(...args) } }));

import { useAction } from '@/lib/useAction';

describe('useAction', () => {
    beforeEach(() => {
        visit.mockReset();
    });

    it('ignores a second click while the first request is in flight', () => {
        const action = useAction();

        expect(action.run('post', '/participants/1/confirm')).toBe(true);
        expect(action.run('post', '/participants/1/confirm')).toBe(false);
        expect(action.run('post', '/participants/2/reject')).toBe(false);

        expect(visit).toHaveBeenCalledTimes(1);
        expect(action.processing.value).toBe(true);
        expect(action.isPending('/participants/1/confirm')).toBe(true);
    });

    it('allows the next action once the request finishes, even after an error', () => {
        const action = useAction();
        action.run('post', '/deposits/1/refund', { key: 'refund-1' });

        const options = visit.mock.calls[0][1];
        expect(options.method).toBe('post');
        expect(options.preserveScroll).toBe(true);

        options.onFinish();

        expect(action.processing.value).toBe(false);
        expect(action.isPending('refund-1')).toBe(false);
        expect(action.run('post', '/deposits/1/refund')).toBe(true);
        expect(visit).toHaveBeenCalledTimes(2);
    });

    it('does nothing when the confirmation is declined', () => {
        const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false);
        const action = useAction();

        expect(action.run('post', '/deposits/1/forfeit', { confirm: 'Forfeit this deposit?' })).toBe(false);

        expect(confirm).toHaveBeenCalledWith('Forfeit this deposit?');
        expect(visit).not.toHaveBeenCalled();
        expect(action.processing.value).toBe(false);
    });

    it('proceeds when the confirmation is accepted', () => {
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        const action = useAction();

        expect(action.run('post', '/deposits/1/refund', { confirm: 'Refund?' })).toBe(true);
        expect(visit).toHaveBeenCalledTimes(1);
    });
});
