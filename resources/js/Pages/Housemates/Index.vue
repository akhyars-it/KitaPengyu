<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { avatarTone, initials } from '@/lib/avatar';
import { formatMyr } from '@/lib/money';
import { useAction } from '@/lib/useAction';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Member = {
    id: number;
    user_id: number;
    name: string;
    email: string;
    role: string;
    status: string;
    outstanding_sen: number;
    room_type: string | null;
    residence_start_date: string | null;
    contract_end_date: string | null;
    parking_lot_number: string | null;
};

const props = defineProps<{
    members: Member[];
    has_outstanding: boolean;
    can_leave_without_transfer: boolean;
}>();

const house = usePage().props.house;
const currentUserId = usePage().props.auth.user?.id;
const transferForm = useForm({
    member_id: '',
});

const memberForms = Object.fromEntries(
    props.members.map((member) => [
        member.id,
        useForm({
            room_type: member.room_type ?? '',
            residence_start_date: member.residence_start_date ?? '',
            contract_end_date: member.contract_end_date ?? '',
            parking_lot_number: member.parking_lot_number ?? '',
        }),
    ]),
);

const isEditing = ref<Record<number, boolean>>({});

const activeHousemates = props.members.filter(
    (member) => member.status === 'active' && member.role !== 'admin',
);

const activeMemberCount = computed(
    () => props.members.filter((member) => member.status === 'active').length,
);

const action = useAction();

const leaveHouse = () => {
    if (house?.is_admin && !props.can_leave_without_transfer) {
        alert('Transfer the House Admin role to another housemate before leaving.');
        return;
    }

    if (props.has_outstanding) {
        if (!window.confirm('You have outstanding balances. Are you sure you want to leave?')) {
            return;
        }
    } else if (!window.confirm('Are you sure you want to leave this house?')) {
        return;
    }

    action.run('post', route('house.leave'));
};

const removeMember = (member: Member) => {
    const outstandingNote =
        member.outstanding_sen > 0
            ? ' They currently have outstanding balances.'
            : '';

    if (
        !window.confirm(
            `Are you sure you want to remove ${member.name}? His historical payment records will remain in the system.${outstandingNote}`,
        )
    ) {
        return;
    }

    action.run('delete', route('housemates.destroy', member.id));
};

const cancelEdit = (member: Member) => {
    isEditing.value[member.id] = false;
    memberForms[member.id].defaults({
        room_type: member.room_type ?? '',
        residence_start_date: member.residence_start_date ?? '',
        contract_end_date: member.contract_end_date ?? '',
        parking_lot_number: member.parking_lot_number ?? '',
    });
    memberForms[member.id].reset();
};
</script>

<template>
    <Head title="Housemates" />

    <AuthenticatedLayout>
        <div class="mx-auto max-w-5xl px-4 pt-8 pb-14 sm:px-6">
            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-stone-500">
                        House roster
                    </p>
                    <h1 class="mt-1.5 font-display text-2xl font-extrabold tracking-tight text-[#1C1917] sm:text-3xl">
                        Housemates
                    </h1>
                </div>
                <span
                    class="mb-1 inline-flex items-center rounded-full bg-stone-100 px-2.5 py-1 text-[11px] font-semibold tabular-nums text-stone-600"
                >
                    {{ activeMemberCount }}
                    {{ activeMemberCount === 1 ? 'member' : 'members' }}
                </span>
            </div>

            <section
                class="mt-6 divide-y divide-stone-100 overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
            >
                <article
                    v-for="member in members"
                    :key="member.id"
                    class="p-6"
                >
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div class="flex min-w-0 items-start gap-3">
                            <span
                                class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-semibold"
                                :class="avatarTone(member.name)"
                            >
                                {{ initials(member.name) }}
                            </span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                                        {{ member.name }}
                                    </h2>
                                    <span
                                        class="inline-flex items-center rounded-md px-2 py-0.5 text-[10px] font-semibold"
                                        :class="
                                            member.role === 'admin'
                                                ? 'bg-emerald-50 text-[#14532D]'
                                                : 'bg-stone-100 text-stone-600'
                                        "
                                    >
                                        {{ member.role === 'admin' ? 'Admin' : 'Housemate' }}
                                    </span>
                                    <span
                                        v-if="member.status === 'left'"
                                        class="inline-flex items-center rounded-full bg-stone-100 px-2 py-0.5 text-[11px] font-medium text-stone-500"
                                    >
                                        Inactive
                                    </span>
                                    <span
                                        v-if="member.outstanding_sen > 0"
                                        class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold tabular-nums text-amber-700 ring-1 ring-inset ring-amber-600/20"
                                    >
                                        Outstanding {{ formatMyr(member.outstanding_sen) }}
                                    </span>
                                    <span
                                        v-else-if="member.status === 'active'"
                                        class="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/20"
                                    >
                                        Settled
                                    </span>
                                </div>
                                <p class="mt-1 text-xs text-stone-500">{{ member.email }}</p>
                            </div>
                        </div>

                        <div
                            v-if="house?.is_admin && !isEditing[member.id]"
                            class="flex flex-wrap items-center gap-2"
                        >
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3 py-1.5 text-xs font-medium text-stone-700 transition hover:bg-stone-50"
                                @click="isEditing[member.id] = true"
                            >
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125" />
                                </svg>
                                Edit details
                            </button>
                            <button
                                v-if="
                                    member.status === 'active' &&
                                    member.user_id !== currentUserId
                                "
                                type="button"
                                class="inline-flex items-center rounded-xl border border-rose-200 bg-white px-3 py-1.5 text-xs font-medium text-rose-600 transition hover:bg-rose-50 disabled:opacity-50"
                                :disabled="action.processing.value"
                                @click="removeMember(member)"
                            >
                                Remove
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="!house?.is_admin || !isEditing[member.id]"
                        class="mt-4 grid grid-cols-2 gap-4 rounded-xl border border-stone-100 bg-stone-50/70 px-4 py-3 sm:grid-cols-4"
                    >
                        <div>
                            <p class="text-[11px] font-medium text-stone-400">Room type</p>
                            <p class="mt-0.5 text-xs font-semibold text-[#1C1917]">
                                {{ member.room_type || '—' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[11px] font-medium text-stone-400">Residence start</p>
                            <p class="mt-0.5 text-xs font-semibold tabular-nums text-[#1C1917]">
                                {{ member.residence_start_date || '—' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[11px] font-medium text-stone-400">Contract end</p>
                            <p class="mt-0.5 text-xs font-semibold tabular-nums text-[#1C1917]">
                                {{ member.contract_end_date || '—' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-[11px] font-medium text-stone-400">Parking lot</p>
                            <p class="mt-0.5 text-xs font-semibold tabular-nums text-[#1C1917]">
                                {{ member.parking_lot_number || '—' }}
                            </p>
                        </div>
                    </div>

                    <form
                        v-else-if="house?.is_admin"
                        class="mt-4 border-t border-stone-100 pt-4"
                        @submit.prevent="
                            memberForms[member.id].patch(route('housemates.update', member.id), {
                                onSuccess: () => {
                                    isEditing[member.id] = false;
                                },
                            })
                        "
                    >
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <InputLabel
                                    :for="`room_type-${member.id}`"
                                    value="Room type"
                                />
                                <input
                                    :id="`room_type-${member.id}`"
                                    v-model="memberForms[member.id].room_type"
                                    class="h-10 w-full rounded-xl border-stone-300 bg-white text-sm text-[#1C1917] shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15"
                                />
                            </div>
                            <div>
                                <InputLabel
                                    :for="`residence_start-${member.id}`"
                                    value="Residence start date"
                                />
                                <input
                                    :id="`residence_start-${member.id}`"
                                    v-model="memberForms[member.id].residence_start_date"
                                    type="date"
                                    class="h-10 w-full rounded-xl border-stone-300 bg-white text-sm tabular-nums text-[#1C1917] shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15"
                                />
                            </div>
                            <div>
                                <InputLabel
                                    :for="`contract_end-${member.id}`"
                                    value="Contract end date"
                                />
                                <input
                                    :id="`contract_end-${member.id}`"
                                    v-model="memberForms[member.id].contract_end_date"
                                    type="date"
                                    class="h-10 w-full rounded-xl border-stone-300 bg-white text-sm tabular-nums text-[#1C1917] shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15"
                                />
                            </div>
                            <div>
                                <InputLabel
                                    :for="`parking-${member.id}`"
                                    value="Parking lot number"
                                />
                                <input
                                    :id="`parking-${member.id}`"
                                    v-model="memberForms[member.id].parking_lot_number"
                                    class="h-10 w-full rounded-xl border-stone-300 bg-white text-sm tabular-nums text-[#1C1917] shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15"
                                />
                            </div>
                        </div>
                        <div class="mt-4 flex items-center justify-end gap-2.5">
                            <SecondaryButton type="button" @click="cancelEdit(member)">
                                Cancel
                            </SecondaryButton>
                            <PrimaryButton :disabled="memberForms[member.id].processing">
                                Save changes
                            </PrimaryButton>
                        </div>
                    </form>
                </article>
            </section>

            <div class="mt-8 grid grid-cols-1 gap-6 md:grid-cols-2">
                <section
                    v-if="house?.is_admin && activeHousemates.length"
                    class="rounded-2xl border border-stone-200 bg-white p-6 shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
                >
                    <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                        Transfer admin role
                    </h2>
                    <p class="mt-1 text-sm text-[#57534E]">
                        Required before you can leave while other housemates remain.
                    </p>
                    <form
                        class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end"
                        @submit.prevent="transferForm.post(route('house.transfer-admin'))"
                    >
                        <div class="min-w-0 flex-1">
                            <InputLabel value="New admin" />
                            <select
                                v-model="transferForm.member_id"
                                class="h-11 w-full rounded-xl border-stone-300 bg-white text-sm text-[#1C1917] shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15"
                                required
                            >
                                <option disabled value="">Select a housemate</option>
                                <option
                                    v-for="member in activeHousemates"
                                    :key="member.id"
                                    :value="member.id"
                                >
                                    {{ member.name }}
                                </option>
                            </select>
                        </div>
                        <PrimaryButton :disabled="transferForm.processing">
                            Transfer
                        </PrimaryButton>
                    </form>
                </section>

                <section
                    class="flex flex-col justify-between rounded-2xl border border-rose-200/80 bg-rose-50/25 p-6"
                    :class="{ 'md:col-span-2': !(house?.is_admin && activeHousemates.length) }"
                >
                    <div>
                        <h2 class="font-display text-base font-bold tracking-tight text-rose-950">
                            Leave house
                        </h2>
                        <p class="mt-1 text-sm text-rose-900/70">
                            Your historical payment records will remain with this house.
                        </p>
                    </div>
                    <button
                        type="button"
                        class="mt-4 self-start rounded-xl border border-rose-300 bg-white px-4 py-2 text-xs font-semibold text-rose-700 transition hover:bg-rose-50 disabled:opacity-50"
                        :disabled="action.processing.value"
                        @click="leaveHouse"
                    >
                        Leave house
                    </button>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
