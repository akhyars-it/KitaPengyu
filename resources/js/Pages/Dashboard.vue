<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { adjacentMonth, formatMonth, formatMyr } from '@/lib/money';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';

type Participant = {
    id: number;
    name: string;
    inactive: boolean;
    amount_sen: number;
    status: string;
};

type ExpenseRow = {
    id: number;
    name: string;
    category: string;
    amount_sen: number;
    locked: boolean;
    my_share_sen: number | null;
    my_status: string | null;
    unpaid_count: number;
    participants: Participant[];
};

defineProps<{
    month: string;
    months: string[];
    summary: {
        household_total_sen: number;
        household_paid_sen: number;
        household_outstanding_sen: number;
        my_total_sen: number;
        my_paid_sen: number;
        my_outstanding_sen: number;
        unpaid_expense_count: number;
        member_count: number;
        members_paid_count: number;
        members_outstanding_count: number;
    };
    expenses: ExpenseRow[];
    housemates: Array<{
        id: number;
        name: string;
        inactive: boolean;
        role: string;
        total_sen: number;
        paid_sen: number;
        outstanding_sen: number;
    }>;
    my_deposit: number;
    total_held_deposits: number;
    held_deposits: Array<{
        id: number;
        user_id: number;
        user_name: string;
        amount_sen: number;
    }>;
    deposit_members: Array<{
        id: number;
        name: string;
    }>;
}>();

const house = usePage().props.house;

const depositForm = useForm({
    user_id: '' as number | '',
    amount: '',
});

const submitDeposit = () => {
    depositForm.post(route('deposits.store'), {
        preserveScroll: true,
        onSuccess: () => depositForm.reset(),
    });
};

const refundDeposit = (id: number) => {
    router.post(route('deposits.refund', id), {}, { preserveScroll: true });
};

const forfeitDeposit = (id: number) => {
    router.post(route('deposits.forfeit', id), {}, { preserveScroll: true });
};

const goToMonth = (next: string) => {
    router.get(route('dashboard'), { month: next }, { preserveState: true, replace: true });
};
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-xl font-semibold tracking-tight text-slate-900">
                        {{ formatMonth(month) }}
                    </h2>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ house?.is_admin ? 'Household overview' : 'Your share this month' }}
                    </p>
                </div>
                <Link v-if="house?.is_admin" :href="route('expenses.create')">
                    <PrimaryButton>Add expense</PrimaryButton>
                </Link>
            </div>
        </template>

        <div class="py-6 sm:py-8">
            <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
                <div class="flex items-center gap-1 rounded-2xl border border-slate-100 bg-white p-1 shadow-sm">
                    <button
                        type="button"
                        class="inline-flex h-11 flex-1 items-center justify-center rounded-xl px-3 text-sm font-medium text-slate-600 hover:bg-slate-50"
                        @click="goToMonth(adjacentMonth(month, -1))"
                    >
                        &lt; Previous
                    </button>
                    <p class="min-w-0 flex-1 truncate text-center text-sm font-semibold text-slate-900">
                        {{ formatMonth(month) }}
                    </p>
                    <button
                        type="button"
                        class="inline-flex h-11 flex-1 items-center justify-center rounded-xl px-3 text-sm font-medium text-slate-600 hover:bg-slate-50"
                        @click="goToMonth(adjacentMonth(month, 1))"
                    >
                        Next &gt;
                    </button>
                </div>

                <section v-if="!house?.is_admin">
                    <p>Held Deposit: {{ my_deposit }}</p>
                </section>

                <section
                    v-if="!house?.is_admin"
                    class="rounded-2xl border border-slate-100 bg-white p-6 shadow-sm"
                >
                    <p class="text-sm font-medium text-slate-500">How much do I owe?</p>
                    <p class="mt-2 text-3xl font-extrabold tracking-tight text-slate-900">
                        {{ formatMyr(summary.my_outstanding_sen) }}
                    </p>
                    <p class="mt-2 text-sm text-slate-500">
                        Paid {{ formatMyr(summary.my_paid_sen) }} of
                        {{ formatMyr(summary.my_total_sen) }} this month
                    </p>
                    <template
                        v-for="expense in expenses
                            .filter(
                                (item) =>
                                    item.my_status === 'unpaid' ||
                                    item.my_status === 'pending_verification',
                            )
                            .slice(0, 1)"
                        :key="'settle-' + expense.id"
                    >
                        <Link :href="route('expenses.show', expense.id)" class="mt-5 inline-flex">
                            <PrimaryButton>Settle up</PrimaryButton>
                        </Link>
                    </template>
                </section>

                <div
                    v-if="house?.is_admin"
                    class="grid gap-4 sm:grid-cols-3"
                >
                    <div class="rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
                        <p class="text-sm text-slate-500">Total Expenses</p>
                        <p class="mt-2 text-2xl font-bold tracking-tight text-slate-900">
                            {{ formatMyr(summary.household_total_sen) }}
                        </p>
                    </div>
                    <div class="rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
                        <p class="text-sm text-slate-500">Collected</p>
                        <p class="mt-2 text-2xl font-bold tracking-tight text-emerald-700">
                            {{ formatMyr(summary.household_paid_sen) }}
                        </p>
                    </div>
                    <div class="rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
                        <p class="text-sm text-slate-500">Outstanding</p>
                        <p class="mt-2 text-2xl font-bold tracking-tight text-rose-700">
                            {{ formatMyr(summary.household_outstanding_sen) }}
                        </p>
                    </div>
                </div>

                <section v-if="house?.is_admin">
                    <h3>Security deposits</h3>
                    <p>Total held deposits: {{ total_held_deposits }}</p>
                    <form @submit.prevent="submitDeposit">
                        <label>
                            Housemate
                            <select v-model="depositForm.user_id">
                                <option disabled value="">Select housemate</option>
                                <option
                                    v-for="member in deposit_members"
                                    :key="member.id"
                                    :value="member.id"
                                >
                                    {{ member.name }}
                                </option>
                            </select>
                        </label>
                        <div v-if="depositForm.errors.user_id">{{ depositForm.errors.user_id }}</div>
                        <label>
                            Amount
                            <input v-model="depositForm.amount" type="text" />
                        </label>
                        <div v-if="depositForm.errors.amount">{{ depositForm.errors.amount }}</div>
                        <button type="submit">Log deposit</button>
                    </form>
                    <ul>
                        <li v-for="deposit in held_deposits" :key="deposit.id">
                            {{ deposit.user_name }} {{ deposit.amount_sen }}
                            <button type="button" @click="refundDeposit(deposit.id)">Refund</button>
                            <button type="button" @click="forfeitDeposit(deposit.id)">Forfeit</button>
                        </li>
                    </ul>
                    <p v-if="!held_deposits.length">No held deposits.</p>
                </section>

                <section class="overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
                        <h3 class="font-semibold text-slate-900">
                            {{ house?.is_admin ? 'Expenses' : 'Your expenses' }}
                        </h3>
                    </div>

                    <div v-if="expenses.length" class="space-y-3 p-4 md:hidden">
                        <Link
                            v-for="expense in expenses"
                            :key="expense.id"
                            :href="route('expenses.show', expense.id)"
                            class="flex items-start gap-3 rounded-2xl border border-slate-100 p-4"
                        >
                            <span
                                class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-slate-900 text-sm font-bold text-white"
                            >
                                {{ expense.category.charAt(0) }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <p class="font-semibold text-slate-900">{{ expense.name }}</p>
                                        <p class="text-sm text-slate-500">{{ expense.category }}</p>
                                    </div>
                                    <p class="text-sm font-semibold text-slate-900">
                                        {{ formatMyr(expense.amount_sen) }}
                                    </p>
                                </div>
                                <div class="mt-2 flex flex-wrap items-center gap-2">
                                    <p class="text-sm text-slate-500">
                                        Your share
                                        {{ formatMyr(expense.my_share_sen ?? 0) }}
                                    </p>
                                    <StatusBadge
                                        v-if="expense.my_status"
                                        :status="expense.my_status"
                                    />
                                    <span
                                        v-if="expense.locked"
                                        title="Locked: Payments in progress"
                                        class="inline-flex items-center gap-1 text-xs text-slate-400"
                                    >
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                                        </svg>
                                        Locked
                                    </span>
                                </div>
                            </div>
                        </Link>
                    </div>

                    <div v-if="expenses.length" class="hidden overflow-x-auto md:block">
                        <table class="min-w-full text-left text-sm">
                            <thead class="bg-slate-50 text-slate-500">
                                <tr>
                                    <th class="px-6 py-3 font-medium">Expense</th>
                                    <th class="px-6 py-3 font-medium">Total</th>
                                    <th class="px-6 py-3 font-medium">Your share</th>
                                    <th class="px-6 py-3 font-medium">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr
                                    v-for="expense in expenses"
                                    :key="expense.id"
                                    class="hover:bg-slate-50"
                                >
                                    <td class="px-6 py-4">
                                        <Link
                                            :href="route('expenses.show', expense.id)"
                                            class="flex items-center gap-3"
                                        >
                                            <span
                                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-slate-900 text-xs font-bold text-white"
                                            >
                                                {{ expense.category.charAt(0) }}
                                            </span>
                                            <span>
                                                <span class="flex items-center gap-2 font-semibold text-slate-900">
                                                    {{ expense.name }}
                                                    <svg
                                                        v-if="expense.locked"
                                                        title="Locked: Payments in progress"
                                                        class="h-4 w-4 text-slate-400"
                                                        fill="none"
                                                        viewBox="0 0 24 24"
                                                        stroke="currentColor"
                                                        stroke-width="2"
                                                    >
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                                                    </svg>
                                                </span>
                                                <span class="block text-slate-500">{{ expense.category }}</span>
                                            </span>
                                        </Link>
                                    </td>
                                    <td class="px-6 py-4 font-medium text-slate-900">
                                        {{ formatMyr(expense.amount_sen) }}
                                    </td>
                                    <td class="px-6 py-4 text-slate-700">
                                        {{ formatMyr(expense.my_share_sen ?? 0) }}
                                    </td>
                                    <td class="px-6 py-4">
                                        <StatusBadge
                                            v-if="expense.my_status"
                                            :status="expense.my_status"
                                        />
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-else class="px-6 py-10 text-sm text-slate-500">
                        No expenses for {{ formatMonth(month) }} yet.
                    </p>
                </section>

                <section
                    v-if="house?.is_admin && housemates.length"
                    class="overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-sm"
                >
                    <div class="border-b border-slate-100 px-6 py-4">
                        <h3 class="font-semibold text-slate-900">By housemate</h3>
                    </div>
                    <div class="space-y-3 p-4 md:hidden">
                        <div
                            v-for="member in housemates"
                            :key="member.id"
                            class="rounded-2xl border border-slate-100 p-4"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <p class="font-semibold text-slate-900">{{ member.name }}</p>
                                <span
                                    v-if="member.inactive"
                                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-500"
                                >
                                    Inactive
                                </span>
                            </div>
                            <p class="mt-2 text-sm text-slate-500">
                                Outstanding {{ formatMyr(member.outstanding_sen) }}
                            </p>
                        </div>
                    </div>
                    <div class="hidden overflow-x-auto md:block">
                        <table class="min-w-full text-left text-sm">
                            <thead class="bg-slate-50 text-slate-500">
                                <tr>
                                    <th class="px-6 py-3 font-medium">Member</th>
                                    <th class="px-6 py-3 font-medium">Total</th>
                                    <th class="px-6 py-3 font-medium">Paid</th>
                                    <th class="px-6 py-3 font-medium">Outstanding</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr
                                    v-for="member in housemates"
                                    :key="member.id"
                                    class="hover:bg-slate-50"
                                >
                                    <td class="px-6 py-3 text-slate-900">
                                        <span class="font-medium">{{ member.name }}</span>
                                        <span
                                            v-if="member.inactive"
                                            class="ms-2 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-500"
                                        >
                                            Inactive
                                        </span>
                                    </td>
                                    <td class="px-6 py-3">{{ formatMyr(member.total_sen) }}</td>
                                    <td class="px-6 py-3">{{ formatMyr(member.paid_sen) }}</td>
                                    <td class="px-6 py-3 font-medium">
                                        {{ formatMyr(member.outstanding_sen) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
