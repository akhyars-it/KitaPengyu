<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DangerButton from '@/Components/DangerButton.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { formatMyr } from '@/lib/money';
import { useAction } from '@/lib/useAction';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';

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
</script>

<template>
    <Head title="Housemates" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold tracking-tight text-slate-900">
                Housemates
            </h2>
        </template>

        <div class="py-6 sm:py-8">
            <div class="mx-auto max-w-4xl space-y-6 px-4 sm:px-6 lg:px-8">
                <section class="overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-sm">
                    <ul class="divide-y divide-slate-100">
                        <li
                            v-for="member in members"
                            :key="member.id"
                            class="px-5 py-4 sm:px-6"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-start gap-3">
                                    <span
                                        class="flex h-11 w-11 items-center justify-center rounded-2xl bg-slate-100 text-sm font-bold text-slate-700"
                                    >
                                        {{ member.name.charAt(0) }}
                                    </span>
                                    <div>
                                        <p class="font-semibold text-slate-900">
                                            {{ member.name }}
                                            <span
                                                v-if="member.status === 'left'"
                                                class="ms-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-500"
                                            >
                                                Inactive
                                            </span>
                                        </p>
                                        <p class="text-sm capitalize text-slate-500">
                                            {{ member.role }}
                                            · outstanding {{ formatMyr(member.outstanding_sen) }}
                                        </p>
                                    </div>
                                </div>
                                <DangerButton
                                    v-if="
                                        house?.is_admin &&
                                        member.status === 'active' &&
                                        member.user_id !== currentUserId
                                    "
                                    :disabled="action.processing.value"
                                    @click="removeMember(member)"
                                >
                                    Remove
                                </DangerButton>
                            </div>
                            <div
                                v-if="!house?.is_admin || !isEditing[member.id]"
                                class="mt-4 grid grid-cols-2 gap-4 text-sm text-slate-600"
                            >
                                <p>Room type: {{ member.room_type || '—' }}</p>
                                <p>
                                    Residence start date:
                                    {{ member.residence_start_date || '—' }}
                                </p>
                                <p>
                                    Contract end date:
                                    {{ member.contract_end_date || '—' }}
                                </p>
                                <p>
                                    Parking lot number:
                                    {{ member.parking_lot_number || '—' }}
                                </p>
                                <button
                                    v-if="house?.is_admin"
                                    type="button"
                                    class="col-span-2 h-11 rounded-lg bg-slate-900 px-4 text-white hover:bg-slate-800"
                                    @click="isEditing[member.id] = true"
                                >
                                    Edit tenant details
                                </button>
                            </div>
                            <form
                                v-else-if="house?.is_admin"
                                class="mt-4 grid grid-cols-2 gap-4"
                                @submit.prevent="
                                    memberForms[member.id].patch(
                                        route('housemates.update', member.id),
                                        {
                                            onSuccess: () => {
                                                isEditing[member.id] = false;
                                            },
                                        },
                                    )
                                "
                            >
                                <label class="block text-sm font-medium text-slate-700">
                                    Room type
                                    <input
                                        v-model="memberForms[member.id].room_type"
                                        class="mt-1 block h-11 w-full rounded-lg border-slate-200"
                                    />
                                </label>
                                <label class="block text-sm font-medium text-slate-700">
                                    Residence start date
                                    <input
                                        v-model="memberForms[member.id].residence_start_date"
                                        type="date"
                                        class="mt-1 block h-11 w-full rounded-lg border-slate-200"
                                    />
                                </label>
                                <label class="block text-sm font-medium text-slate-700">
                                    Contract end date
                                    <input
                                        v-model="memberForms[member.id].contract_end_date"
                                        type="date"
                                        class="mt-1 block h-11 w-full rounded-lg border-slate-200"
                                    />
                                </label>
                                <label class="block text-sm font-medium text-slate-700">
                                    Parking lot number
                                    <input
                                        v-model="memberForms[member.id].parking_lot_number"
                                        class="mt-1 block h-11 w-full rounded-lg border-slate-200"
                                    />
                                </label>
                                <button
                                    type="submit"
                                    class="col-span-2 h-11 rounded-lg bg-slate-900 px-4 text-white hover:bg-slate-800"
                                >
                                    Save
                                </button>
                            </form>
                        </li>
                    </ul>
                </section>

                <section
                    v-if="house?.is_admin && activeHousemates.length"
                    class="rounded-2xl border border-slate-100 bg-white p-6 shadow-sm"
                >
                    <h3 class="font-semibold text-slate-900">Transfer admin role</h3>
                    <p class="mt-1 text-sm text-slate-600">
                        Required before you can leave if other housemates remain.
                    </p>
                    <form
                        class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end"
                        @submit.prevent="transferForm.post(route('house.transfer-admin'))"
                    >
                        <div class="flex-1">
                            <InputLabel value="New admin" />
                            <select
                                v-model="transferForm.member_id"
                                class="mt-1 block h-11 w-full rounded-2xl border-slate-200 shadow-sm focus:border-slate-900 focus:ring-slate-900"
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

                <section class="rounded-2xl border border-slate-100 bg-white p-6 shadow-sm">
                    <h3 class="font-semibold text-slate-900">Leave house</h3>
                    <p class="mt-1 text-sm text-slate-600">
                        Historical payment records stay with the house.
                    </p>
                    <SecondaryButton class="mt-4" :disabled="action.processing.value" @click="leaveHouse">
                        Leave house
                    </SecondaryButton>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
