<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import CategoryIcon from '@/Components/CategoryIcon.vue';
import InputError from '@/Components/InputError.vue';
import PaymentDetails from '@/Components/PaymentDetails.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { avatarTone, initials } from '@/lib/avatar';
import { adjacentMonth, formatMonth, formatMyr, formatShortDate } from '@/lib/money';
import { DOCUMENT_ACCEPT, DOCUMENT_FORMATS_HINT, describeSelectedFile } from '@/lib/documents';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Participant = {
    id: number;
    name: string;
    inactive: boolean;
    amount_sen: number;
    status: string;
};

type ExpenseShare = {
    id: number;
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
    share: ExpenseShare | null;
    unpaid_count: number;
    participants: Participant[];
};

type UpcomingExpense = {
    id: number;
    name: string;
    category: string;
    amount_sen: number;
    due_date: string | null;
    share: ExpenseShare | null;
};

type UpcomingNextMonth = {
    year_month: string;
    label: string;
    expenses: UpcomingExpense[];
    my_total_sen: number;
    my_outstanding_sen: number;
    household_total_sen: number;
    unpaid_count: number;
};

const props = defineProps<{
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
    upcoming_next_month: UpcomingNextMonth | null;
}>();

const house = usePage().props.house;
const isAdmin = computed(() => house?.is_admin === true);
const showingSettleUp = ref(false);

const hasUnpaidShares = computed(() =>
    props.expenses.some((expense) => expense.share?.status === 'unpaid'),
);

const hasPersonalDues = computed(
    () => props.summary.my_outstanding_sen > 0 || hasUnpaidShares.value,
);

const collectedPercent = computed(() => {
    if (props.summary.household_total_sen <= 0) {
        return 0;
    }

    return Math.min(
        100,
        Math.round(
            (props.summary.household_paid_sen / props.summary.household_total_sen) * 100,
        ),
    );
});

const depositPercent = computed(() => {
    if (props.total_held_deposits <= 0) {
        return 0;
    }

    return Math.min(100, Math.round((props.my_deposit / props.total_held_deposits) * 100));
});

const form = useForm({
    expense_participant_ids: [] as Array<number | string>,
    receipt: null as File | null,
});

const selectedTotalSen = computed(() => {
    const selected = new Set(form.expense_participant_ids.map(Number));

    return props.expenses.reduce((sum, expense) => {
        const share = expense.share;

        if (share === null || share.status !== 'unpaid' || !selected.has(share.id)) {
            return sum;
        }

        return sum + share.amount_sen;
    }, 0);
});

const jumpToMonth = (event: Event) => {
    const value = (event.target as HTMLInputElement).value;

    if (!value) {
        return;
    }

    router.get(
        route('dashboard'),
        { month: value },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const submitSelected = () => {
    form.post(route('payments.store'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset('expense_participant_ids', 'receipt');
            showingSettleUp.value = false;
        },
    });
};
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <div class="mx-auto max-w-6xl px-4 pt-8 sm:px-6">
            <div class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-stone-500">
                        Household overview
                    </p>
                    <h1
                        class="mt-1.5 font-display text-2xl font-extrabold tracking-tight text-[#1C1917] sm:text-3xl"
                    >
                        {{ formatMonth(month) }}
                    </h1>
                </div>

                <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                    <div
                        class="inline-flex items-center rounded-xl border border-stone-200 bg-white p-1 shadow-sm"
                    >
                        <Link
                            :href="route('dashboard', { month: adjacentMonth(month, -1) })"
                            preserve-state
                            preserve-scroll
                            class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-stone-500 transition hover:bg-stone-50 hover:text-[#1C1917]"
                            aria-label="Previous month"
                        >
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                            </svg>
                        </Link>
                        <label class="relative min-w-[8.5rem]">
                            <span class="sr-only">Jump to month</span>
                            <input
                                type="month"
                                :value="month"
                                class="h-9 w-full cursor-pointer border-0 bg-transparent text-center text-sm font-semibold tabular-nums text-[#1C1917] shadow-none focus:border-0 focus:outline-none focus:ring-0 [&::-webkit-calendar-picker-indicator]:absolute [&::-webkit-calendar-picker-indicator]:inset-0 [&::-webkit-calendar-picker-indicator]:h-full [&::-webkit-calendar-picker-indicator]:w-full [&::-webkit-calendar-picker-indicator]:cursor-pointer [&::-webkit-calendar-picker-indicator]:opacity-0"
                                @change="jumpToMonth"
                            />
                        </label>
                        <Link
                            :href="route('dashboard', { month: adjacentMonth(month, 1) })"
                            preserve-state
                            preserve-scroll
                            class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-stone-500 transition hover:bg-stone-50 hover:text-[#1C1917]"
                            aria-label="Next month"
                        >
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                            </svg>
                        </Link>
                    </div>

                    <Link v-if="isAdmin" :href="route('expenses.create')">
                        <PrimaryButton class="w-full gap-1.5 sm:w-auto">
                            <span aria-hidden="true">+</span>
                            Add expense
                        </PrimaryButton>
                    </Link>
                </div>
            </div>

            <section
                v-if="hasPersonalDues"
                class="mt-6 rounded-2xl border border-stone-200/90 bg-white p-5 shadow-[0_1px_3px_rgba(28,25,23,0.04)] sm:p-6"
            >
                <p class="text-xs font-medium text-stone-500">How much do I owe?</p>
                <p class="mt-1.5 font-display text-3xl font-bold tabular-nums tracking-tight text-[#1C1917]">
                    {{ formatMyr(summary.my_outstanding_sen) }}
                </p>
                <p class="mt-2 text-sm text-stone-500">
                    Paid
                    <span class="tabular-nums">{{ formatMyr(summary.my_paid_sen) }}</span>
                    of
                    <span class="tabular-nums">{{ formatMyr(summary.my_total_sen) }}</span>
                    this month
                </p>
                <div v-if="hasUnpaidShares" class="mt-5 flex flex-wrap gap-2">
                    <PrimaryButton @click="showingSettleUp = !showingSettleUp">
                        Settle Up
                    </PrimaryButton>
                    <SecondaryButton v-if="showingSettleUp" @click="showingSettleUp = false">
                        Cancel
                    </SecondaryButton>
                </div>
            </section>

            <div
                v-if="isAdmin"
                class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4"
            >
                <div
                    class="rounded-2xl border border-stone-200/90 bg-white p-5 shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
                >
                    <p class="text-xs font-medium text-stone-500">Total Expenses</p>
                    <p class="mt-1.5 font-display text-2xl font-bold tabular-nums text-[#1C1917]">
                        {{ formatMyr(summary.household_total_sen) }}
                    </p>
                    <p class="mt-1 text-xs text-stone-400">
                        {{ expenses.length }}
                        {{ expenses.length === 1 ? 'bill' : 'bills' }} this month
                    </p>
                </div>

                <div
                    class="rounded-2xl border border-stone-200/90 bg-white p-5 shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
                >
                    <p class="text-xs font-medium text-stone-500">Collected</p>
                    <p class="mt-1.5 font-display text-2xl font-bold tabular-nums text-[#14532D]">
                        {{ formatMyr(summary.household_paid_sen) }}
                    </p>
                    <div class="mt-3 h-1 overflow-hidden rounded-full bg-stone-100">
                        <div
                            class="h-full rounded-full bg-[#14532D] transition-all"
                            :style="{ width: `${collectedPercent}%` }"
                        />
                    </div>
                    <p class="mt-1.5 text-xs tabular-nums text-stone-400">
                        {{ collectedPercent }}% collected
                    </p>
                </div>

                <div
                    class="rounded-2xl border border-stone-200/90 bg-white p-5 shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
                >
                    <p class="text-xs font-medium text-stone-500">Outstanding</p>
                    <p
                        class="mt-1.5 font-display text-2xl font-bold tabular-nums"
                        :class="
                            summary.household_outstanding_sen > 0
                                ? 'text-rose-600'
                                : 'text-[#1C1917]'
                        "
                    >
                        {{ formatMyr(summary.household_outstanding_sen) }}
                    </p>
                    <p
                        v-if="summary.household_outstanding_sen === 0"
                        class="mt-1 text-xs font-medium text-emerald-700"
                    >
                        All settled
                    </p>
                </div>

                <div
                    class="rounded-2xl border border-stone-200/90 bg-white p-5 shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
                >
                    <p class="text-xs font-medium text-stone-500">Security Deposit</p>
                    <p class="mt-1.5 font-display text-2xl font-bold tabular-nums text-[#1C1917]">
                        {{ formatMyr(my_deposit) }}
                        <span class="text-sm font-medium tabular-nums text-stone-400">
                            / {{ formatMyr(total_held_deposits) }}
                        </span>
                    </p>
                    <div class="mt-3 h-1 overflow-hidden rounded-full bg-stone-100">
                        <div
                            class="h-full rounded-full bg-[#14532D]/70 transition-all"
                            :style="{ width: `${depositPercent}%` }"
                        />
                    </div>
                </div>
            </div>

            <div
                v-else-if="!hasPersonalDues"
                class="mt-6 rounded-2xl border border-stone-200/90 bg-white p-5 shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
            >
                <p class="text-xs font-medium text-stone-500">Security Deposit</p>
                <p class="mt-1.5 font-display text-2xl font-bold tabular-nums text-[#1C1917]">
                    {{ formatMyr(my_deposit) }}
                </p>
            </div>

            <section
                class="mt-6 overflow-hidden rounded-2xl border border-stone-200/90 bg-white shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
            >
                <div class="flex items-center justify-between gap-3 border-b border-stone-100 px-5 py-4 sm:px-6">
                    <div class="flex items-center gap-2">
                        <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                            {{ isAdmin ? 'Expenses' : 'Your expenses' }}
                        </h2>
                        <span
                            class="inline-flex items-center rounded-full bg-stone-100 px-2 py-0.5 text-[11px] font-semibold tabular-nums text-stone-600"
                        >
                            {{ expenses.length }}
                        </span>
                    </div>
                </div>

                <div v-if="expenses.length" class="space-y-2 p-3 md:hidden">
                    <Link
                        v-for="expense in expenses"
                        :key="expense.id"
                        :href="route('expenses.show', expense.id)"
                        class="flex items-start gap-3 rounded-xl border border-stone-100 p-3.5 transition-colors hover:bg-stone-50/80"
                    >
                        <input
                            v-if="showingSettleUp && expense.share?.status === 'unpaid'"
                            type="checkbox"
                            :value="expense.share.id"
                            v-model="form.expense_participant_ids"
                            class="mt-2 rounded border-stone-300 text-[#14532D] shadow-sm focus:ring-[#14532D]"
                            @click.stop
                        />
                        <CategoryIcon :category="expense.category" />
                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="flex items-center gap-1.5 font-semibold text-[#1C1917]">
                                        <span class="truncate">{{ expense.name }}</span>
                                        <svg
                                            v-if="expense.locked"
                                            title="Locked after payment"
                                            class="h-3.5 w-3.5 shrink-0 text-stone-400"
                                            fill="none"
                                            viewBox="0 0 24 24"
                                            stroke="currentColor"
                                            stroke-width="2"
                                        >
                                            <path
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"
                                            />
                                        </svg>
                                    </p>
                                    <p class="text-sm text-stone-500">{{ expense.category }}</p>
                                </div>
                                <p class="shrink-0 text-sm font-semibold tabular-nums text-[#1C1917]">
                                    {{ formatMyr(expense.amount_sen) }}
                                </p>
                            </div>
                            <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                                <p
                                    class="text-sm tabular-nums"
                                    :class="
                                        (expense.my_share_sen ?? 0) === 0
                                            ? 'text-stone-400'
                                            : 'text-stone-500'
                                    "
                                >
                                    Your share {{ formatMyr(expense.my_share_sen ?? 0) }}
                                </p>
                                <StatusBadge
                                    v-if="expense.my_status"
                                    :status="expense.my_status"
                                />
                                <StatusBadge
                                    v-else-if="(expense.my_share_sen ?? 0) === 0"
                                    status="not_included"
                                />
                            </div>
                        </div>
                    </Link>
                </div>

                <div v-if="expenses.length" class="hidden overflow-x-auto md:block">
                    <table class="min-w-full text-left text-sm">
                        <thead class="bg-stone-50/80 text-stone-500">
                            <tr>
                                <th v-if="showingSettleUp" class="w-12 px-6 py-3" />
                                <th class="px-6 py-3 font-medium">Expense</th>
                                <th class="px-6 py-3 text-right font-medium">Total</th>
                                <th class="px-6 py-3 text-right font-medium">Your share</th>
                                <th class="px-6 py-3 text-right font-medium">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr
                                v-for="expense in expenses"
                                :key="expense.id"
                                class="cursor-pointer transition-colors hover:bg-stone-50/80"
                                @click="router.visit(route('expenses.show', expense.id))"
                            >
                                <td v-if="showingSettleUp" class="px-6 py-4" @click.stop>
                                    <input
                                        v-if="expense.share?.status === 'unpaid'"
                                        type="checkbox"
                                        :value="expense.share.id"
                                        v-model="form.expense_participant_ids"
                                        class="rounded border-stone-300 text-[#14532D] shadow-sm focus:ring-[#14532D]"
                                    />
                                </td>
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <CategoryIcon :category="expense.category" />
                                        <span>
                                            <span
                                                class="flex items-center gap-1.5 font-semibold text-[#1C1917]"
                                            >
                                                {{ expense.name }}
                                                <svg
                                                    v-if="expense.locked"
                                                    title="Locked after payment"
                                                    class="h-4 w-4 text-stone-400"
                                                    fill="none"
                                                    viewBox="0 0 24 24"
                                                    stroke="currentColor"
                                                    stroke-width="2"
                                                >
                                                    <path
                                                        stroke-linecap="round"
                                                        stroke-linejoin="round"
                                                        d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"
                                                    />
                                                </svg>
                                            </span>
                                            <span class="block text-stone-500">{{
                                                expense.category
                                            }}</span>
                                        </span>
                                    </div>
                                </td>
                                <td class="px-6 py-4 text-right font-medium tabular-nums text-[#1C1917]">
                                    {{ formatMyr(expense.amount_sen) }}
                                </td>
                                <td
                                    class="px-6 py-4 text-right tabular-nums"
                                    :class="
                                        (expense.my_share_sen ?? 0) === 0
                                            ? 'text-stone-400'
                                            : 'text-stone-700'
                                    "
                                >
                                    {{ formatMyr(expense.my_share_sen ?? 0) }}
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <StatusBadge
                                        v-if="expense.my_status"
                                        :status="expense.my_status"
                                    />
                                    <StatusBadge
                                        v-else-if="(expense.my_share_sen ?? 0) === 0"
                                        status="not_included"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p v-else class="px-6 py-10 text-sm text-stone-500">
                    No expenses for {{ formatMonth(month) }} yet.
                </p>

                <form
                    v-if="showingSettleUp && hasUnpaidShares"
                    class="space-y-4 border-t border-stone-100 px-5 py-5 sm:px-6"
                    @submit.prevent="submitSelected"
                >
                    <div
                        class="flex items-center justify-between rounded-xl bg-stone-50 px-4 py-3"
                    >
                        <p class="text-sm font-medium text-stone-500">Selected total</p>
                        <p
                            class="font-display text-lg font-bold tabular-nums"
                            :class="
                                selectedTotalSen > 0 ? 'text-[#14532D]' : 'text-stone-400'
                            "
                        >
                            {{ formatMyr(selectedTotalSen) }}
                        </p>
                    </div>
                    <InputError :message="form.errors.expense_participant_ids" />

                    <div
                        v-if="house?.payment_instructions || house?.payment_qr_url"
                    >
                        <PaymentDetails
                            :instructions="house?.payment_instructions"
                            :qr-url="house?.payment_qr_url"
                            collapsible
                        />
                    </div>

                    <div>
                        <input
                            id="receipt"
                            type="file"
                            :accept="DOCUMENT_ACCEPT"
                            class="sr-only"
                            @change="
                                form.receipt =
                                    ($event.target as HTMLInputElement).files?.[0] ?? null
                            "
                        />
                        <label
                            for="receipt"
                            class="flex cursor-pointer items-center justify-between gap-4 rounded-xl border border-dashed border-stone-300 bg-stone-50/50 p-4 transition hover:border-[#14532D]/50 hover:bg-stone-50"
                        >
                            <span class="flex min-w-0 items-center gap-3">
                                <span
                                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-stone-200 bg-white text-stone-600"
                                    aria-hidden="true"
                                >
                                    <svg
                                        class="h-5 w-5"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.8"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"
                                        />
                                    </svg>
                                </span>
                                <span class="min-w-0">
                                    <span
                                        class="block text-sm font-semibold"
                                        :class="
                                            form.receipt
                                                ? 'text-[#14532D]'
                                                : 'text-[#1C1917]'
                                        "
                                    >
                                        {{
                                            form.receipt
                                                ? describeSelectedFile(form.receipt)
                                                : 'Upload payment receipt'
                                        }}
                                    </span>
                                    <span class="mt-0.5 block text-xs text-stone-500">
                                        DuitNow / bank transfer slip · {{ DOCUMENT_FORMATS_HINT }}
                                    </span>
                                </span>
                            </span>
                            <span
                                class="shrink-0 rounded-lg border border-stone-200 bg-white px-3 py-1.5 text-xs font-medium text-stone-700"
                            >
                                {{ form.receipt ? 'Change' : 'Browse file' }}
                            </span>
                        </label>
                        <InputError :message="form.errors.receipt" />
                    </div>

                    <div class="flex justify-end">
                        <PrimaryButton
                            :class="{ 'opacity-50': form.processing }"
                            :disabled="form.processing || form.expense_participant_ids.length === 0"
                        >
                            Pay Selected
                        </PrimaryButton>
                    </div>
                </form>
            </section>

            <section
                v-if="isAdmin && housemates.length"
                class="mt-6 overflow-hidden rounded-2xl border border-stone-200/90 bg-white shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
            >
                <div class="border-b border-stone-100 px-6 py-4">
                    <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                        By housemate
                    </h2>
                </div>

                <div class="space-y-2 p-3 md:hidden">
                    <div
                        v-for="member in housemates"
                        :key="member.id"
                        class="rounded-xl border border-stone-100 p-4"
                    >
                        <div class="flex items-center gap-3">
                            <span
                                class="inline-flex h-8 w-8 items-center justify-center rounded-full text-xs font-semibold"
                                :class="avatarTone(member.name)"
                            >
                                {{ initials(member.name) }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2">
                                    <p class="truncate font-semibold text-[#1C1917]">
                                        {{ member.name }}
                                    </p>
                                    <span
                                        v-if="member.inactive"
                                        class="rounded-full bg-stone-100 px-2 py-0.5 text-[11px] font-medium text-stone-500"
                                    >
                                        Inactive
                                    </span>
                                </div>
                                <p
                                    class="mt-0.5 text-sm tabular-nums"
                                    :class="
                                        member.outstanding_sen > 0
                                            ? 'font-semibold text-rose-600'
                                            : 'text-stone-400'
                                    "
                                >
                                    Outstanding {{ formatMyr(member.outstanding_sen) }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="hidden overflow-x-auto md:block">
                    <table class="min-w-full text-left text-sm">
                        <thead class="bg-stone-50/80 text-stone-500">
                            <tr>
                                <th class="px-6 py-3 font-medium">Member</th>
                                <th class="px-6 py-3 text-right font-medium">Total</th>
                                <th class="px-6 py-3 text-right font-medium">Paid</th>
                                <th class="px-6 py-3 text-right font-medium">Outstanding</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr
                                v-for="member in housemates"
                                :key="member.id"
                                class="transition-colors hover:bg-stone-50/80"
                            >
                                <td class="px-6 py-3">
                                    <div class="flex items-center gap-3">
                                        <span
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-full text-xs font-semibold"
                                            :class="avatarTone(member.name)"
                                        >
                                            {{ initials(member.name) }}
                                        </span>
                                        <span class="font-medium text-[#1C1917]">
                                            {{ member.name }}
                                        </span>
                                        <span
                                            v-if="member.inactive"
                                            class="rounded-full bg-stone-100 px-2 py-0.5 text-[11px] font-medium text-stone-500"
                                        >
                                            Inactive
                                        </span>
                                    </div>
                                </td>
                                <td class="px-6 py-3 text-right tabular-nums text-stone-700">
                                    {{ formatMyr(member.total_sen) }}
                                </td>
                                <td
                                    class="px-6 py-3 text-right tabular-nums"
                                    :class="
                                        member.outstanding_sen === 0 && member.paid_sen > 0
                                            ? 'font-semibold text-[#14532D]'
                                            : 'text-stone-700'
                                    "
                                >
                                    {{ formatMyr(member.paid_sen) }}
                                </td>
                                <td
                                    class="px-6 py-3 text-right tabular-nums"
                                    :class="
                                        member.outstanding_sen > 0
                                            ? 'font-semibold text-rose-600'
                                            : 'text-stone-400'
                                    "
                                >
                                    {{ formatMyr(member.outstanding_sen) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section
                v-if="upcoming_next_month"
                class="mt-6 overflow-hidden rounded-2xl border border-stone-200/90 bg-white shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
                aria-labelledby="upcoming-heading"
            >
                <div class="flex flex-wrap items-end justify-between gap-3 border-b border-stone-100 px-5 py-4 sm:px-6">
                    <div>
                        <p class="text-xs font-medium text-stone-500">Upcoming (next month)</p>
                        <h2
                            id="upcoming-heading"
                            class="mt-0.5 font-display text-base font-bold tracking-tight text-[#1C1917]"
                        >
                            {{ upcoming_next_month.label }}
                        </h2>
                    </div>
                    <div class="text-right">
                        <p class="text-xs font-medium text-stone-500">Your total due</p>
                        <p
                            class="mt-0.5 font-display text-lg font-bold tabular-nums"
                            :class="
                                upcoming_next_month.my_outstanding_sen > 0
                                    ? 'text-[#1C1917]'
                                    : 'text-stone-400'
                            "
                        >
                            {{ formatMyr(upcoming_next_month.my_outstanding_sen) }}
                        </p>
                    </div>
                </div>

                <ul
                    v-if="upcoming_next_month.expenses.length"
                    class="divide-y divide-stone-100"
                >
                    <li v-for="expense in upcoming_next_month.expenses" :key="expense.id">
                        <Link
                            :href="route('expenses.show', expense.id)"
                            class="flex items-center gap-3 px-5 py-3.5 transition-colors hover:bg-stone-50/80 sm:px-6"
                        >
                            <CategoryIcon :category="expense.category" />
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-semibold text-[#1C1917]">{{ expense.name }}</p>
                                <p class="text-sm text-stone-500">
                                    {{ expense.category
                                    }}<template v-if="expense.due_date">
                                        · Due {{ formatShortDate(expense.due_date) }}</template
                                    >
                                </p>
                            </div>
                            <div class="flex shrink-0 flex-col items-end gap-1">
                                <p
                                    class="text-sm font-semibold tabular-nums"
                                    :class="expense.share ? 'text-[#1C1917]' : 'text-stone-400'"
                                >
                                    {{ formatMyr(expense.share?.amount_sen ?? 0) }}
                                </p>
                                <StatusBadge v-if="expense.share" :status="expense.share.status" />
                                <StatusBadge v-else status="not_included" />
                            </div>
                        </Link>
                    </li>
                </ul>

                <p v-else class="px-6 py-8 text-sm text-stone-500">
                    No bills for {{ upcoming_next_month.label }} yet.
                </p>

                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-t border-stone-100 bg-stone-50/50 px-5 py-4 sm:px-6"
                >
                    <p class="text-sm text-stone-500">
                        <template v-if="upcoming_next_month.unpaid_count > 0">
                            {{ upcoming_next_month.unpaid_count }}
                            {{ upcoming_next_month.unpaid_count === 1 ? 'bill' : 'bills' }} to pay
                            · household total
                            {{ formatMyr(upcoming_next_month.household_total_sen) }}
                        </template>
                        <template v-else>
                            Household total {{ formatMyr(upcoming_next_month.household_total_sen) }}
                        </template>
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <Link
                            :href="route('dashboard', { month: upcoming_next_month.year_month })"
                            class="inline-flex h-11 items-center justify-center rounded-xl border border-stone-300 bg-white px-4 text-sm font-semibold text-[#1C1917] shadow-sm transition-all hover:bg-stone-50 focus:outline-none focus:ring-2 focus:ring-[#14532D]/20 focus:ring-offset-2"
                        >
                            View {{ formatMonth(upcoming_next_month.year_month) }}
                        </Link>
                        <Link
                            v-if="upcoming_next_month.unpaid_count > 0"
                            :href="route('payments.index')"
                            class="inline-flex h-11 items-center justify-center rounded-xl border border-transparent bg-[#14532D] px-4 text-sm font-semibold text-white shadow-sm transition-all hover:bg-[#166534] focus:outline-none focus:ring-2 focus:ring-[#14532D]/30 focus:ring-offset-2"
                        >
                            Settle in Payments
                        </Link>
                    </div>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
