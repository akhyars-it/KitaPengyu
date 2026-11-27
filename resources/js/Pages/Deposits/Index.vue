<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { avatarTone, initials } from '@/lib/avatar';
import { formatMyr } from '@/lib/money';
import { useAction } from '@/lib/useAction';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

type Deduction = {
    id: number;
    amount_sen: number;
    description: string;
};

type DepositRow = {
    id: number;
    name: string;
    user_id: number;
    user_name: string;
    amount_sen: number;
    deducted_sen: number;
    net_refundable_sen: number;
    status: string;
    frozen: boolean;
    deductions: Deduction[];
};

const props = defineProps<{
    deposits: DepositRow[];
    deposit_members: Array<{
        id: number;
        name: string;
    }>;
}>();

const house = usePage().props.house;

const depositForm = useForm({
    user_id: '' as number | '',
    name: '',
    amount: '',
});

const deductionForms = Object.fromEntries(
    props.deposits.map((deposit) => [
        deposit.id,
        useForm({
            amount: '',
            description: '',
        }),
    ]),
);

const deductingIds = reactive<Record<number, boolean>>({});

const editingId = ref<number | null>(null);

const editForm = useForm({
    name: '',
    amount: '',
});

// Raised when the deposit was closed by someone else before this save.
const editDepositError = computed(
    () => (editForm.errors as Record<string, string | undefined>).deposit,
);

const openEdit = (deposit: DepositRow) => {
    deductingIds[deposit.id] = false;
    editForm.clearErrors();
    editForm.name = deposit.name;
    editForm.amount = (deposit.amount_sen / 100).toFixed(2);
    editingId.value = deposit.id;
};

const cancelEdit = () => {
    editingId.value = null;
    editForm.reset();
    editForm.clearErrors();
};

const submitEdit = (id: number) => {
    // Ignore repeat clicks while a save is in flight.
    if (editForm.processing) {
        return;
    }

    editForm.patch(route('deposits.update', id), {
        preserveScroll: true,
        onSuccess: () => cancelEdit(),
    });
};

const groupedDeposits = computed(() => {
    const groups = new Map<
        number,
        {
            user_id: number;
            user_name: string;
            deposits: DepositRow[];
        }
    >();

    for (const deposit of props.deposits) {
        const existing = groups.get(deposit.user_id);

        if (existing) {
            existing.deposits.push(deposit);
            continue;
        }

        groups.set(deposit.user_id, {
            user_id: deposit.user_id,
            user_name: deposit.user_name,
            deposits: [deposit],
        });
    }

    return Array.from(groups.values());
});

const summary = computed(() => {
    const held = props.deposits.filter((deposit) => deposit.status === 'held');

    return {
        totalHeld: held.reduce((sum, deposit) => sum + deposit.amount_sen, 0),
        totalDeductions: props.deposits.reduce(
            (sum, deposit) => sum + deposit.deducted_sen,
            0,
        ),
        netRefundable: held.reduce(
            (sum, deposit) => sum + deposit.net_refundable_sen,
            0,
        ),
    };
});

const submitDeposit = () => {
    depositForm.post(route('deposits.store'), {
        preserveScroll: true,
        onSuccess: () => depositForm.reset(),
    });
};

const openDeduct = (id: number) => {
    if (editingId.value === id) {
        cancelEdit();
    }

    deductingIds[id] = true;
};

const cancelDeduct = (id: number) => {
    deductingIds[id] = false;
    deductionForms[id].reset();
};

const submitDeduction = (id: number) => {
    deductionForms[id].post(route('deposits.deductions.store', id), {
        preserveScroll: true,
        onSuccess: () => {
            deductionForms[id].reset();
            deductingIds[id] = false;
        },
    });
};

const action = useAction();

const refundDeposit = (deposit: DepositRow) => {
    action.run('post', route('deposits.refund', deposit.id), {
        key: `refund-${deposit.id}`,
        confirm: `Refund ${formatMyr(deposit.net_refundable_sen)} of ${deposit.user_name}'s ${deposit.name}? This closes the deposit and cannot be undone.`,
    });
};

const forfeitDeposit = (deposit: DepositRow) => {
    action.run('post', route('deposits.forfeit', deposit.id), {
        key: `forfeit-${deposit.id}`,
        confirm: `Forfeit ${deposit.user_name}'s ${deposit.name} (${formatMyr(deposit.net_refundable_sen)} kept)? This closes the deposit and cannot be undone.`,
    });
};
</script>

<template>
    <Head title="Deposits" />

    <AuthenticatedLayout>
        <div class="mx-auto max-w-5xl px-4 pt-8 pb-14 sm:px-6">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-stone-500">
                Security & utilities
            </p>
            <h1 class="mt-1.5 font-display text-2xl font-extrabold tracking-tight text-[#1C1917] sm:text-3xl">
                Deposits
            </h1>

            <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div
                    class="rounded-2xl border border-stone-200/90 bg-white p-5 shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
                >
                    <p class="text-xs font-medium text-stone-500">Total Held</p>
                    <p class="mt-1.5 font-display text-2xl font-bold tabular-nums text-[#1C1917]">
                        {{ formatMyr(summary.totalHeld) }}
                    </p>
                </div>
                <div
                    class="rounded-2xl border border-stone-200/90 bg-white p-5 shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
                >
                    <p class="text-xs font-medium text-stone-500">Total Deductions</p>
                    <p
                        class="mt-1.5 font-display text-2xl font-bold tabular-nums"
                        :class="summary.totalDeductions > 0 ? 'text-amber-700' : 'text-stone-500'"
                    >
                        {{ formatMyr(summary.totalDeductions) }}
                    </p>
                </div>
                <div
                    class="rounded-2xl border border-stone-200/90 bg-white p-5 shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
                >
                    <p class="text-xs font-medium text-stone-500">Net Refundable</p>
                    <p class="mt-1.5 font-display text-2xl font-bold tabular-nums text-[#14532D]">
                        {{ formatMyr(summary.netRefundable) }}
                    </p>
                </div>
            </div>

            <section
                v-if="house?.is_admin"
                class="mt-6 overflow-hidden rounded-2xl border border-stone-200/90 bg-white shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
            >
                <div class="border-b border-stone-100 p-6">
                    <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                        Log new deposit
                    </h2>
                    <p class="mt-1 text-sm text-[#57534E]">
                        Record a security or utility deposit paid by a housemate.
                    </p>
                </div>

                <form
                    class="grid grid-cols-1 items-end gap-3 p-6 sm:grid-cols-12"
                    @submit.prevent="submitDeposit"
                >
                    <div class="sm:col-span-4">
                        <InputLabel for="user_id" value="Housemate" />
                        <select
                            id="user_id"
                            v-model="depositForm.user_id"
                            class="h-11 w-full rounded-xl border-stone-300 bg-white text-sm text-[#1C1917] shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15"
                        >
                            <option disabled value="">Select housemate</option>
                            <option
                                v-for="member in deposit_members"
                                :key="member.id"
                                :value="member.id"
                            >
                                {{ member.name }}
                            </option>
                        </select>
                        <InputError :message="depositForm.errors.user_id" />
                    </div>

                    <div class="sm:col-span-4">
                        <InputLabel for="deposit_name" value="Deposit name" />
                        <input
                            id="deposit_name"
                            v-model="depositForm.name"
                            type="text"
                            placeholder="e.g. 2 Months Security Deposit"
                            class="h-11 w-full rounded-xl border-stone-300 bg-white text-sm text-[#1C1917] placeholder:text-stone-400 shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15"
                        />
                        <InputError :message="depositForm.errors.name" />
                    </div>

                    <div class="sm:col-span-2">
                        <InputLabel for="deposit_amount" value="Amount" />
                        <div class="relative">
                            <span
                                class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm font-medium text-stone-400"
                            >
                                RM
                            </span>
                            <input
                                id="deposit_amount"
                                v-model="depositForm.amount"
                                type="text"
                                inputmode="decimal"
                                placeholder="0.00"
                                class="h-11 w-full rounded-xl border-stone-300 bg-white pl-11 text-sm tabular-nums text-[#1C1917] placeholder:text-stone-400 shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15"
                            />
                        </div>
                        <InputError :message="depositForm.errors.amount" />
                    </div>

                    <div class="sm:col-span-2">
                        <PrimaryButton
                            class="h-11 w-full"
                            :disabled="depositForm.processing"
                        >
                            Log deposit
                        </PrimaryButton>
                    </div>
                </form>
            </section>

            <div v-if="groupedDeposits.length" class="mt-6 space-y-6">
                <section
                    v-for="group in groupedDeposits"
                    :key="group.user_id"
                    class="overflow-hidden rounded-2xl border border-stone-200/90 bg-white shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
                >
                    <div class="flex items-center gap-3 border-b border-stone-100 px-5 py-4 sm:px-6">
                        <span
                            class="inline-flex h-9 w-9 items-center justify-center rounded-full text-xs font-semibold"
                            :class="avatarTone(group.user_name)"
                        >
                            {{ initials(group.user_name) }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                                    {{ group.user_name }}
                                </h2>
                                <span
                                    class="inline-flex items-center rounded-full bg-stone-100 px-2 py-0.5 text-[11px] font-semibold tabular-nums text-stone-600"
                                >
                                    {{ group.deposits.length }}
                                    {{ group.deposits.length === 1 ? 'deposit' : 'deposits' }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <ul class="divide-y divide-stone-100">
                        <li
                            v-for="deposit in group.deposits"
                            :key="deposit.id"
                            class="px-5 py-5 sm:px-6"
                        >
                            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="text-sm font-semibold text-[#1C1917]">
                                            {{ deposit.name }}
                                        </p>
                                        <StatusBadge :status="deposit.status" />
                                    </div>
                                    <div
                                        class="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-xs text-stone-500"
                                    >
                                        <span>
                                            Amount
                                            <span class="ms-1 font-semibold tabular-nums text-[#1C1917]">
                                                {{ formatMyr(deposit.amount_sen) }}
                                            </span>
                                        </span>
                                        <span>
                                            Deductions
                                            <span class="ms-1 font-semibold tabular-nums text-[#1C1917]">
                                                {{ formatMyr(deposit.deducted_sen) }}
                                            </span>
                                        </span>
                                        <span>
                                            Net refundable
                                            <span class="ms-1 font-bold tabular-nums text-[#14532D]">
                                                {{ formatMyr(deposit.net_refundable_sen) }}
                                            </span>
                                        </span>
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    <a
                                        v-if="
                                            deposit.status === 'refunded' ||
                                            deposit.status === 'forfeited'
                                        "
                                        :href="route('deposits.receipt', deposit.id)"
                                        class="inline-flex h-9 items-center rounded-xl border border-stone-200 bg-white px-3 text-xs font-medium text-stone-700 transition hover:bg-stone-50"
                                    >
                                        Download receipt
                                    </a>
                                    <template v-if="house?.is_admin && !deposit.frozen">
                                        <button
                                            type="button"
                                            class="inline-flex h-9 items-center rounded-xl border border-stone-200 bg-white px-3 text-xs font-medium text-stone-700 transition hover:bg-stone-50"
                                            @click="openEdit(deposit)"
                                        >
                                            Edit
                                        </button>
                                        <button
                                            type="button"
                                            class="inline-flex h-9 items-center rounded-xl border border-stone-200 bg-white px-3 text-xs font-medium text-stone-700 transition hover:bg-stone-50"
                                            @click="openDeduct(deposit.id)"
                                        >
                                            + Deduct
                                        </button>
                                        <button
                                            type="button"
                                            class="inline-flex h-9 items-center rounded-xl border border-emerald-200 bg-white px-3 text-xs font-medium text-emerald-700 transition hover:bg-emerald-50 disabled:opacity-50"
                                            :disabled="action.processing.value"
                                            @click="refundDeposit(deposit)"
                                        >
                                            {{
                                                action.isPending(`refund-${deposit.id}`)
                                                    ? 'Refunding…'
                                                    : 'Refund'
                                            }}
                                        </button>
                                        <button
                                            type="button"
                                            class="inline-flex h-9 items-center rounded-xl border border-rose-200 bg-white px-3 text-xs font-medium text-rose-700 transition hover:bg-rose-50 disabled:opacity-50"
                                            :disabled="action.processing.value"
                                            @click="forfeitDeposit(deposit)"
                                        >
                                            {{
                                                action.isPending(`forfeit-${deposit.id}`)
                                                    ? 'Forfeiting…'
                                                    : 'Forfeit'
                                            }}
                                        </button>
                                    </template>
                                </div>
                            </div>

                            <form
                                v-if="house?.is_admin && !deposit.frozen && editingId === deposit.id"
                                class="mt-4 rounded-xl border border-stone-200 bg-stone-50/60 p-3"
                                @submit.prevent="submitEdit(deposit.id)"
                            >
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                                    <div class="min-w-0 flex-1">
                                        <InputLabel :for="`edit-name-${deposit.id}`" value="Deposit name" />
                                        <input
                                            :id="`edit-name-${deposit.id}`"
                                            v-model="editForm.name"
                                            type="text"
                                            maxlength="255"
                                            class="h-10 w-full rounded-xl border-stone-300 bg-white text-sm text-[#1C1917] shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15"
                                        />
                                        <InputError :message="editForm.errors.name" />
                                    </div>
                                    <div class="sm:w-36">
                                        <InputLabel :for="`edit-amount-${deposit.id}`" value="Amount" />
                                        <div class="relative">
                                            <span
                                                class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-xs font-medium text-stone-400"
                                            >
                                                RM
                                            </span>
                                            <input
                                                :id="`edit-amount-${deposit.id}`"
                                                v-model="editForm.amount"
                                                type="text"
                                                inputmode="decimal"
                                                class="h-10 w-full rounded-xl border-stone-300 bg-white pl-10 text-sm tabular-nums text-[#1C1917] shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15"
                                            />
                                        </div>
                                        <InputError :message="editForm.errors.amount" />
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <button
                                            type="button"
                                            class="inline-flex h-10 items-center rounded-xl border border-stone-200 bg-white px-3 text-xs font-medium text-stone-700 transition hover:bg-stone-50"
                                            @click="cancelEdit"
                                        >
                                            Cancel
                                        </button>
                                        <PrimaryButton
                                            class="h-10 px-3 text-xs"
                                            :disabled="editForm.processing"
                                        >
                                            {{ editForm.processing ? 'Saving…' : 'Save changes' }}
                                        </PrimaryButton>
                                    </div>
                                </div>
                                <p
                                    v-if="deposit.deducted_sen > 0"
                                    class="mt-2 text-xs text-stone-500"
                                >
                                    Must be at least {{ formatMyr(deposit.deducted_sen) }}, the amount already deducted.
                                </p>
                                <InputError class="mt-2" :message="editDepositError" />
                            </form>

                            <form
                                v-if="house?.is_admin && !deposit.frozen && deductingIds[deposit.id]"
                                class="mt-4 flex flex-col gap-3 rounded-xl border border-stone-200 bg-stone-50/60 p-3 sm:flex-row sm:items-end"
                                @submit.prevent="submitDeduction(deposit.id)"
                            >
                                <div class="sm:w-36">
                                    <InputLabel :for="`deduct-amount-${deposit.id}`" value="Amount" />
                                    <div class="relative">
                                        <span
                                            class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-xs font-medium text-stone-400"
                                        >
                                            RM
                                        </span>
                                        <input
                                            :id="`deduct-amount-${deposit.id}`"
                                            v-model="deductionForms[deposit.id].amount"
                                            type="text"
                                            inputmode="decimal"
                                            class="h-10 w-full rounded-xl border-stone-300 bg-white pl-10 text-sm tabular-nums text-[#1C1917] shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15"
                                        />
                                    </div>
                                    <InputError :message="deductionForms[deposit.id].errors.amount" />
                                </div>
                                <div class="min-w-0 flex-1">
                                    <InputLabel
                                        :for="`deduct-description-${deposit.id}`"
                                        value="Description"
                                    />
                                    <input
                                        :id="`deduct-description-${deposit.id}`"
                                        v-model="deductionForms[deposit.id].description"
                                        type="text"
                                        placeholder="e.g. Cleaning fee"
                                        class="h-10 w-full rounded-xl border-stone-300 bg-white text-sm text-[#1C1917] placeholder:text-stone-400 shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15"
                                    />
                                    <InputError
                                        :message="deductionForms[deposit.id].errors.description"
                                    />
                                </div>
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        class="inline-flex h-10 items-center rounded-xl border border-stone-200 bg-white px-3 text-xs font-medium text-stone-700 transition hover:bg-stone-50"
                                        @click="cancelDeduct(deposit.id)"
                                    >
                                        Cancel
                                    </button>
                                    <PrimaryButton
                                        class="h-10 px-3 text-xs"
                                        :disabled="deductionForms[deposit.id].processing"
                                    >
                                        Save deduction
                                    </PrimaryButton>
                                </div>
                            </form>

                            <ul
                                v-if="deposit.deductions.length"
                                class="mt-4 divide-y divide-stone-100 overflow-hidden rounded-xl border border-stone-100"
                            >
                                <li
                                    v-for="deduction in deposit.deductions"
                                    :key="deduction.id"
                                    class="flex items-center justify-between gap-3 bg-stone-50/50 px-3.5 py-2.5 text-sm"
                                >
                                    <span class="text-stone-600">{{ deduction.description }}</span>
                                    <span class="font-semibold tabular-nums text-[#1C1917]">
                                        {{ formatMyr(deduction.amount_sen) }}
                                    </span>
                                </li>
                            </ul>
                        </li>
                    </ul>
                </section>
            </div>

            <p
                v-else
                class="mt-6 rounded-2xl border border-stone-200/90 bg-white p-8 text-center text-sm text-stone-500 shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
            >
                No deposits recorded yet.
            </p>
        </div>
    </AuthenticatedLayout>
</template>
