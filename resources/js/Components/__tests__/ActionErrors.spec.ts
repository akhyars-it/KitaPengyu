import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';

const page = reactive<{ props: { errors: Record<string, string> } }>({ props: { errors: {} } });
vi.mock('@inertiajs/vue3', () => ({ usePage: () => page }));

import ActionErrors from '@/Components/ActionErrors.vue';
import { actionErrors } from '@/lib/actionErrors';

describe('actionErrors', () => {
    it('keeps whole-action errors and skips field errors shown by forms', () => {
        expect(
            actionErrors({
                payment: 'Only pending payments can be confirmed.',
                deposit: 'Only held deposits can be refunded or forfeited.',
                name: 'The name field is required.',
            }),
        ).toEqual(['Only pending payments can be confirmed.', 'Only held deposits can be refunded or forfeited.']);
        expect(actionErrors(undefined)).toEqual([]);
    });
});

describe('ActionErrors banner', () => {
    it('renders server action errors and can be dismissed until the next response', async () => {
        page.props.errors = { expense: 'This expense cannot be deleted because a payment has already been made.' };
        const wrapper = mount(ActionErrors);

        expect(wrapper.get('[role="alert"]').text()).toContain('cannot be deleted');

        await wrapper.get('button').trigger('click');
        expect(wrapper.find('[role="alert"]').exists()).toBe(false);

        page.props.errors = { member: 'Transfer the House Admin role before removing this member.' };
        await wrapper.vm.$nextTick();
        expect(wrapper.get('[role="alert"]').text()).toContain('Transfer the House Admin role');
    });

    it('stays hidden when there are only field errors', () => {
        page.props.errors = { amount: 'Enter a valid amount.' };

        expect(mount(ActionErrors).find('[role="alert"]').exists()).toBe(false);
    });
});
