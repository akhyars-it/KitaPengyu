<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useAction } from '@/lib/useAction';
import { Head, useForm, usePage } from '@inertiajs/vue3';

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

const submitDeposit = () => {
    depositForm.post(route('deposits.store'), {
        preserveScroll: true,
        onSuccess: () => depositForm.reset(),
    });
};

const submitDeduction = (id: number) => {
    deductionForms[id].post(route('deposits.deductions.store', id), {
        preserveScroll: true,
        onSuccess: () => deductionForms[id].reset(),
    });
};

const action = useAction();

const money = (sen: number) => `RM ${(sen / 100).toFixed(2)}`;

const refundDeposit = (deposit: DepositRow) => {
    action.run('post', route('deposits.refund', deposit.id), {
        key: `refund-${deposit.id}`,
        confirm: `Refund ${money(deposit.net_refundable_sen)} of ${deposit.user_name}'s ${deposit.name}? This closes the deposit and cannot be undone.`,
    });
};

const forfeitDeposit = (deposit: DepositRow) => {
    action.run('post', route('deposits.forfeit', deposit.id), {
        key: `forfeit-${deposit.id}`,
        confirm: `Forfeit ${deposit.user_name}'s ${deposit.name} (${money(deposit.net_refundable_sen)} kept)? This closes the deposit and cannot be undone.`,
    });
};
</script>

<template>
    <Head title="Deposits" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold tracking-tight text-slate-900">
                Deposits
            </h2>
        </template>

        <div class="py-6 sm:py-8">
            <div class="mx-auto max-w-4xl space-y-6 px-4 sm:px-6 lg:px-8">
                <section
                    v-if="house?.is_admin"
                    class="rounded-2xl bg-white p-6 shadow-sm"
                >
                    <h3 class="font-semibold text-slate-900">Log deposit</h3>
                    <form
                        class="mt-4 grid gap-4 sm:grid-cols-3 sm:items-end"
                        @submit.prevent="submitDeposit"
                    >
                        <label class="block text-sm font-medium text-slate-700">
                            Housemate
                            <select
                                v-model="depositForm.user_id"
                                class="mt-1 block h-11 w-full rounded-lg border-slate-200"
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
                            <div
                                v-if="depositForm.errors.user_id"
                                class="mt-1 text-sm text-rose-600"
                            >
                                {{ depositForm.errors.user_id }}
                            </div>
                        </label>
                        <label class="block text-sm font-medium text-slate-700">
                            Name
                            <input
                                v-model="depositForm.name"
                                type="text"
                                class="mt-1 block h-11 w-full rounded-lg border-slate-200"
                            />
                            <div
                                v-if="depositForm.errors.name"
                                class="mt-1 text-sm text-rose-600"
                            >
                                {{ depositForm.errors.name }}
                            </div>
                        </label>
                        <label class="block text-sm font-medium text-slate-700">
                            Amount
                            <input
                                v-model="depositForm.amount"
                                type="text"
                                class="mt-1 block h-11 w-full rounded-lg border-slate-200"
                            />
                            <div
                                v-if="depositForm.errors.amount"
                                class="mt-1 text-sm text-rose-600"
                            >
                                {{ depositForm.errors.amount }}
                            </div>
                        </label>
                        <button
                            type="submit"
                            class="h-11 rounded-lg bg-slate-900 px-4 text-white hover:bg-slate-800 sm:col-span-3"
                        >
                            Log deposit
                        </button>
                    </form>
                </section>

                <article
                    v-for="deposit in deposits"
                    :key="deposit.id"
                    class="rounded-2xl bg-white p-6 shadow-sm"
                >
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="font-semibold text-slate-900">
                                {{ deposit.name }} — {{ deposit.user_name }}
                            </p>
                            <p class="mt-1 text-sm capitalize text-slate-500">
                                Status: {{ deposit.status }}
                            </p>
                        </div>
                        <a
                            v-if="
                                deposit.status === 'refunded' ||
                                deposit.status === 'forfeited'
                            "
                            :href="route('deposits.receipt', deposit.id)"
                            class="text-sm font-medium text-slate-900"
                        >
                            Download Receipt
                        </a>
                    </div>

                    <div class="mt-4 grid gap-3 sm:grid-cols-3">
                        <p class="text-sm text-slate-500">
                            Amount
                            <span class="mt-1 block font-semibold text-slate-900">
                                RM {{ (deposit.amount_sen / 100).toFixed(2) }}
                            </span>
                        </p>
                        <p class="text-sm text-slate-500">
                            Deductions
                            <span class="mt-1 block font-semibold text-slate-900">
                                RM {{ (deposit.deducted_sen / 100).toFixed(2) }}
                            </span>
                        </p>
                        <p class="text-sm text-slate-500">
                            Net refundable
                            <span class="mt-1 block font-semibold text-slate-900">
                                RM {{ (deposit.net_refundable_sen / 100).toFixed(2) }}
                            </span>
                        </p>
                    </div>

                    <ul
                        v-if="deposit.deductions.length"
                        class="mt-4 divide-y divide-slate-100 border-t border-slate-100"
                    >
                        <li
                            v-for="deduction in deposit.deductions"
                            :key="deduction.id"
                            class="flex items-center justify-between gap-3 py-2 text-sm"
                        >
                            <span class="text-slate-700">{{ deduction.description }}</span>
                            <span class="font-medium text-slate-900">
                                RM {{ (deduction.amount_sen / 100).toFixed(2) }}
                            </span>
                        </li>
                    </ul>

                    <div
                        v-if="house?.is_admin && !deposit.frozen"
                        class="mt-5 flex flex-col gap-4 border-t border-slate-100 pt-5 sm:flex-row sm:items-end"
                    >
                        <form
                            class="flex flex-1 flex-col gap-3 sm:flex-row sm:items-end"
                            @submit.prevent="submitDeduction(deposit.id)"
                        >
                            <label class="block flex-1 text-sm font-medium text-slate-700">
                                Amount
                                <input
                                    v-model="deductionForms[deposit.id].amount"
                                    type="text"
                                    class="mt-1 block h-11 w-full rounded-lg border-slate-200"
                                />
                                <div
                                    v-if="deductionForms[deposit.id].errors.amount"
                                    class="mt-1 text-sm text-rose-600"
                                >
                                    {{ deductionForms[deposit.id].errors.amount }}
                                </div>
                            </label>
                            <label class="block flex-1 text-sm font-medium text-slate-700">
                                Description
                                <input
                                    v-model="deductionForms[deposit.id].description"
                                    type="text"
                                    class="mt-1 block h-11 w-full rounded-lg border-slate-200"
                                />
                                <div
                                    v-if="deductionForms[deposit.id].errors.description"
                                    class="mt-1 text-sm text-rose-600"
                                >
                                    {{ deductionForms[deposit.id].errors.description }}
                                </div>
                            </label>
                            <button
                                type="submit"
                                class="h-11 rounded-lg bg-slate-900 px-4 text-white hover:bg-slate-800"
                            >
                                Add Deduction
                            </button>
                        </form>
                        <div class="flex shrink-0 items-center gap-2">
                            <button
                                type="button"
                                class="rounded-full bg-slate-100 px-3 py-1 text-slate-700 disabled:opacity-50"
                                :disabled="action.processing.value"
                                @click="refundDeposit(deposit)"
                            >
                                {{ action.isPending(`refund-${deposit.id}`) ? 'Refunding…' : 'Refund' }}
                            </button>
                            <button
                                type="button"
                                class="rounded-full bg-rose-50 px-3 py-1 text-rose-700 disabled:opacity-50"
                                :disabled="action.processing.value"
                                @click="forfeitDeposit(deposit)"
                            >
                                {{ action.isPending(`forfeit-${deposit.id}`) ? 'Forfeiting…' : 'Forfeit' }}
                            </button>
                        </div>
                    </div>
                </article>

                <p
                    v-if="!deposits.length"
                    class="rounded-2xl bg-white p-6 text-sm text-slate-500 shadow-sm"
                >
                    No deposits.
                </p>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
