<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextArea from '@/Components/TextArea.vue';
import TextInput from '@/Components/TextInput.vue';
import { avatarTone, initials } from '@/lib/avatar';
import { formatMyr } from '@/lib/money';
import { DOCUMENT_ACCEPT, DOCUMENT_FORMATS_HINT, describeSelectedFile, documentLinkLabel, type DocumentFormat } from '@/lib/documents';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

type MemberOption = { id: number; name: string };

type ExpenseForm = {
    id: number;
    name: string;
    category: string;
    amount: string;
    year_month: string;
    description: string | null;
    due_date: string | null;
    notes: string | null;
    split_method: 'equal' | 'custom' | 'percentage';
    responsible_user_ids: number[];
    custom_amounts: Record<number, string>;
    percentages?: Record<number, string>;
    receipt_url?: string | null;
    receipt_format?: DocumentFormat | null;
    is_recurring?: boolean;
    recurrence_day_of_month?: number | null;
    recurring_series_id?: number | null;
    audit_logs?: Array<{
        id: number;
        action: string;
        description: string;
        user_name: string;
        created_at: string | null;
    }>;
};

type PercentagePreviewLine = {
    userId: number;
    name: string;
    percentage: string | null;
    sen: number;
    remainderOnly: boolean;
};

const props = defineProps<{
    expense: ExpenseForm | null;
    categories: Record<string, string[]>;
    default_month: string;
    members: MemberOption[];
}>();

const form = useForm({
    name: props.expense?.name ?? '',
    category: props.expense?.category ?? 'House Rent',
    amount: props.expense?.amount ?? '',
    year_month: props.expense?.year_month ?? props.default_month,
    description: props.expense?.description ?? '',
    due_date: props.expense?.due_date ?? '',
    notes: props.expense?.notes ?? '',
    split_method: props.expense?.split_method ?? 'equal',
    responsible_user_ids: props.expense?.responsible_user_ids ?? props.members.map((member) => member.id),
    custom_amounts: props.expense?.custom_amounts ?? ({} as Record<number, string>),
    percentages: props.expense?.percentages ?? ({} as Record<number, string>),
    receipt: null as File | null,
    is_recurring: props.expense?.is_recurring ?? false,
    recurrence_day_of_month: (props.expense?.recurrence_day_of_month ?? '') as string | number,
});

const adminUser = computed(() => usePage().props.auth.user);

const selectedMembers = computed(() =>
    props.members.filter((member) => form.responsible_user_ids.includes(member.id)),
);

const toggleMember = (id: number) => {
    if (form.responsible_user_ids.includes(id)) {
        form.responsible_user_ids = form.responsible_user_ids.filter((value) => value !== id);
        delete form.custom_amounts[id];
        delete form.percentages[id];
        return;
    }

    form.responsible_user_ids = [...form.responsible_user_ids, id];
};

watch(
    () => form.split_method,
    (method) => {
        if (method !== 'custom') {
            form.custom_amounts = {};
        }

        if (method !== 'percentage') {
            form.percentages = {};
        }
    },
);

const customPreview = computed(() => {
    if (form.split_method !== 'custom') {
        return null;
    }

    const totalSen = toSen(form.amount);
    let assignedSen = 0;

    const lines = selectedMembers.value.map((member) => {
        const sen = toSen(String(form.custom_amounts[member.id] ?? '')) ?? 0;
        assignedSen += sen;

        return {
            userId: member.id,
            name: member.name,
            sen,
        };
    });

    const valid = totalSen !== null && assignedSen === totalSen;

    return {
        valid,
        totalSen,
        assignedSen,
        lines,
        message:
            totalSen === null
                ? 'Enter a valid expense amount to preview shares.'
                : valid
                  ? 'Custom shares match the bill total.'
                  : `Assigned ${formatMyr(assignedSen)} of ${formatMyr(totalSen)}.`,
    };
});

const percentagePreview = computed(() => {
    if (form.split_method !== 'percentage') {
        return null;
    }

    const totalSen = toSen(form.amount);

    if (totalSen === null) {
        return {
            valid: false,
            sumPercentages: '0',
            remainder: 0,
            lines: [] as PercentagePreviewLine[],
            message: 'Enter a valid expense amount to preview shares.',
        };
    }

    const shares: Record<number, number> = {};
    const assigned: Record<number, string> = {};
    let basisPointTotal = 0;
    let invalidPercentage = false;

    for (const member of selectedMembers.value) {
        const raw = String(form.percentages[member.id] ?? '').trim();

        if (raw === '') {
            continue;
        }

        const points = toBasisPoints(raw);

        if (points === null || points <= 0) {
            invalidPercentage = true;
            continue;
        }

        assigned[member.id] = raw;
        shares[member.id] = Math.floor((points * totalSen) / 10000);
        basisPointTotal += points;
    }

    const remainder = totalSen - Object.values(shares).reduce((sum, sen) => sum + sen, 0);
    const adminId = adminUser.value?.id;
    const valid = !invalidPercentage && basisPointTotal === 10000;

    if (remainder > 0 && adminId) {
        shares[adminId] = (shares[adminId] ?? 0) + remainder;
    }

    const lines: PercentagePreviewLine[] = selectedMembers.value
        .filter((member) => assigned[member.id] !== undefined || (shares[member.id] ?? 0) > 0)
        .map((member) => ({
            userId: member.id,
            name: member.name,
            percentage: assigned[member.id] ?? null,
            sen: shares[member.id] ?? 0,
            remainderOnly: assigned[member.id] === undefined,
        }));

    if (adminId && remainder > 0 && !selectedMembers.value.some((member) => member.id === adminId)) {
        lines.push({
            userId: adminId,
            name: adminUser.value?.name ?? 'Admin',
            percentage: null,
            sen: remainder,
            remainderOnly: true,
        });
    }

    return {
        valid,
        sumPercentages: (basisPointTotal / 100).toFixed(2),
        remainder,
        lines,
        message: invalidPercentage
            ? 'Percentages must be numbers with up to two decimal places.'
            : valid
              ? `Sum of percentages: 100%. Leftover sen assigned to Admin: ${remainder}.`
              : `Sum of percentages: ${(basisPointTotal / 100).toFixed(2)}% (must equal exactly 100).`,
    };
});

function toSen(amount: string): number | null {
    const trimmed = amount.trim();

    if (!/^\d+(\.\d{1,2})?$/.test(trimmed)) {
        return null;
    }

    const [ringgit, sen = '0'] = trimmed.split('.');

    return parseInt(ringgit, 10) * 100 + parseInt(sen.padEnd(2, '0'), 10);
}

function toBasisPoints(percentage: string): number | null {
    const trimmed = percentage.trim();

    if (!/^\d+(\.\d{1,2})?$/.test(trimmed)) {
        return null;
    }

    const [whole, fraction = '0'] = trimmed.split('.');

    return parseInt(whole, 10) * 100 + parseInt(fraction.padEnd(2, '0'), 10);
}

const pageErrors = computed(
    () => usePage().props.errors as Record<string, string>,
);

const timelineTone = (action: string) => {
    if (action.includes('payment') || action.includes('confirm')) {
        return 'bg-emerald-50 text-emerald-700';
    }

    if (action.includes('receipt') || action.includes('proof')) {
        return 'bg-sky-50 text-sky-700';
    }

    return 'bg-stone-100 text-stone-600';
};

const submit = () => {
    if (props.expense) {
        form.put(route('expenses.update', props.expense.id), {
            forceFormData: true,
        });
        return;
    }

    form.post(route('expenses.store'), {
        forceFormData: true,
    });
};
</script>

<template>
    <Head :title="expense ? 'Edit expense' : 'Add expense'" />

    <AuthenticatedLayout>
        <div class="mx-auto max-w-2xl px-4 pt-8 sm:px-6">
            <Link
                :href="route('dashboard')"
                class="inline-flex items-center gap-1.5 text-sm font-medium text-stone-500 transition hover:text-[#14532D]"
            >
                ← Back to expenses
            </Link>
            <h1 class="mt-3 font-display text-2xl font-extrabold tracking-tight text-[#1C1917] sm:text-3xl">
                {{ expense ? 'Edit expense' : 'Add expense' }}
            </h1>
            <p class="mt-1.5 text-sm text-[#57534E]">
                {{
                    expense
                        ? 'Update the bill details, split, or attachment.'
                        : 'Log a bill once and split it cleanly across housemates.'
                }}
            </p>

            <form
                class="mt-6 overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm"
                @submit.prevent="submit"
            >
                <section class="space-y-4 p-6 sm:p-7">
                    <div>
                        <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                            Bill details
                        </h2>
                        <p class="mt-1 text-sm text-stone-500">
                            Name the expense and set the amount for this month.
                        </p>
                    </div>

                    <div>
                        <InputLabel for="name" value="Expense name" />
                        <TextInput
                            id="name"
                            v-model="form.name"
                            required
                            placeholder="e.g. Sewa Rumah"
                        />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div>
                        <InputLabel for="category" value="Category" />
                        <select
                            id="category"
                            v-model="form.category"
                            class="h-11 w-full rounded-xl border-stone-300 bg-white text-sm text-[#1C1917] shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15"
                        >
                            <optgroup
                                v-for="(items, group) in categories"
                                :key="group"
                                :label="group"
                            >
                                <option v-for="item in items" :key="item" :value="item">
                                    {{ item }}
                                </option>
                            </optgroup>
                        </select>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <InputLabel for="amount" value="Amount (RM)" />
                            <div class="relative">
                                <span
                                    class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm font-medium text-stone-400"
                                >
                                    RM
                                </span>
                                <TextInput
                                    id="amount"
                                    class="tabular-nums pl-11"
                                    v-model="form.amount"
                                    required
                                    placeholder="438.82"
                                />
                            </div>
                            <InputError :message="form.errors.amount" />
                        </div>
                        <div>
                            <InputLabel for="year_month" value="Month" />
                            <TextInput
                                id="year_month"
                                type="month"
                                v-model="form.year_month"
                                required
                            />
                        </div>
                    </div>

                    <div>
                        <div class="mb-1.5 flex items-center justify-between gap-3">
                            <label for="due_date" class="text-xs font-semibold text-stone-700">
                                Due date
                            </label>
                            <span class="text-[11px] font-normal text-stone-400">Optional</span>
                        </div>
                        <TextInput id="due_date" type="date" v-model="form.due_date" />
                    </div>

                    <div>
                        <div class="mb-1.5 flex items-center justify-between gap-3">
                            <label for="description" class="text-xs font-semibold text-stone-700">
                                Description
                            </label>
                            <span class="text-[11px] font-normal text-stone-400">Optional</span>
                        </div>
                        <TextArea id="description" rows="3" v-model="form.description" />
                        <InputError :message="form.errors.description" />
                    </div>

                    <div>
                        <div class="mb-1.5 flex items-center justify-between gap-3">
                            <label for="notes" class="text-xs font-semibold text-stone-700">
                                Notes
                            </label>
                            <span class="text-[11px] font-normal text-stone-400">Optional</span>
                        </div>
                        <TextArea
                            id="notes"
                            rows="3"
                            maxlength="2000"
                            placeholder="Anything housemates should know, e.g. meter reading or account number"
                            v-model="form.notes"
                        />
                        <InputError :message="form.errors.notes" />
                    </div>
                </section>

                <section class="space-y-4 border-t border-stone-100 p-6 sm:p-7">
                    <div>
                        <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                            Receipt / bill attachment
                        </h2>
                        <p class="mt-1 text-sm text-stone-500">
                            Optional proof for the house ledger.
                        </p>
                    </div>

                    <label
                        for="receipt"
                        class="flex cursor-pointer flex-col items-center justify-center rounded-xl border border-dashed border-stone-300 bg-stone-50/50 p-6 text-center transition hover:border-[#14532D]/50 hover:bg-stone-50"
                    >
                        <span
                            class="mb-3 inline-flex h-10 w-10 items-center justify-center rounded-xl bg-white text-[#14532D] shadow-sm ring-1 ring-stone-200"
                            aria-hidden="true"
                        >
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5" />
                            </svg>
                        </span>
                        <span class="text-sm font-medium text-[#1C1917]">
                            {{ form.receipt ? describeSelectedFile(form.receipt) : 'Click to upload a bill or receipt' }}
                        </span>
                        <span class="mt-1 text-xs text-stone-500">{{ DOCUMENT_FORMATS_HINT }}</span>
                        <input
                            id="receipt"
                            type="file"
                            class="sr-only"
                            :accept="DOCUMENT_ACCEPT"
                            @change="
                                form.receipt =
                                    ($event.target as HTMLInputElement).files?.[0] ?? null
                            "
                        />
                    </label>
                    <InputError :message="form.errors.receipt" />
                    <a
                        v-if="expense?.receipt_url"
                        :href="expense.receipt_url"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex text-sm font-medium text-[#14532D] hover:underline"
                    >
                        Current receipt · {{ documentLinkLabel(expense.receipt_format) }}
                    </a>
                </section>

                <section class="space-y-5 border-t border-stone-100 p-6 sm:p-7">
                    <div>
                        <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                            Split & schedule
                        </h2>
                        <p class="mt-1 text-sm text-stone-500">
                            Choose who’s responsible and how the bill is split.
                        </p>
                    </div>

                    <div>
                        <InputLabel value="People responsible" />
                        <div class="mt-2 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                            <button
                                v-for="member in members"
                                :key="member.id"
                                type="button"
                                class="flex items-center gap-3 rounded-xl border px-3.5 py-2.5 text-left text-sm transition"
                                :class="
                                    form.responsible_user_ids.includes(member.id)
                                        ? 'border-[#14532D]/40 bg-emerald-50/40'
                                        : 'border-stone-200 bg-white hover:bg-stone-50'
                                "
                                @click="toggleMember(member.id)"
                            >
                                <input
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-stone-300 text-[#14532D] focus:ring-[#14532D]"
                                    :checked="form.responsible_user_ids.includes(member.id)"
                                    tabindex="-1"
                                    @click.prevent
                                />
                                <span
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-full text-xs font-semibold"
                                    :class="avatarTone(member.name)"
                                >
                                    {{ initials(member.name) }}
                                </span>
                                <span class="font-medium text-[#1C1917]">{{ member.name }}</span>
                            </button>
                        </div>
                        <InputError :message="form.errors.responsible_user_ids" />
                    </div>

                    <div>
                        <InputLabel value="Split method" />
                        <div class="mt-2 grid grid-cols-3 gap-1 rounded-xl bg-stone-100 p-1">
                            <label
                                class="flex h-10 cursor-pointer items-center justify-center rounded-lg text-sm font-medium transition"
                                :class="
                                    form.split_method === 'equal'
                                        ? 'bg-white font-semibold text-[#1C1917] shadow-sm'
                                        : 'text-stone-500'
                                "
                            >
                                <input type="radio" class="sr-only" value="equal" v-model="form.split_method" />
                                Equal
                            </label>
                            <label
                                class="flex h-10 cursor-pointer items-center justify-center rounded-lg text-sm font-medium transition"
                                :class="
                                    form.split_method === 'percentage'
                                        ? 'bg-white font-semibold text-[#1C1917] shadow-sm'
                                        : 'text-stone-500'
                                "
                            >
                                <input
                                    type="radio"
                                    class="sr-only"
                                    value="percentage"
                                    v-model="form.split_method"
                                />
                                Percentage
                            </label>
                            <label
                                class="flex h-10 cursor-pointer items-center justify-center rounded-lg text-sm font-medium transition"
                                :class="
                                    form.split_method === 'custom'
                                        ? 'bg-white font-semibold text-[#1C1917] shadow-sm'
                                        : 'text-stone-500'
                                "
                            >
                                <input type="radio" class="sr-only" value="custom" v-model="form.split_method" />
                                Custom
                            </label>
                        </div>
                        <div
                            class="mt-3 rounded-xl border border-stone-200/70 bg-stone-50 px-3.5 py-2.5 text-xs text-stone-600"
                        >
                            Equal and percentage splits assign leftover sen to the House Admin, even if
                            they were not selected.
                        </div>
                    </div>

                    <div
                        v-if="form.split_method === 'custom'"
                        class="overflow-hidden rounded-xl border border-stone-200 bg-white"
                    >
                        <div
                            v-for="member in selectedMembers"
                            :key="member.id"
                            class="flex items-center justify-between gap-3 border-b border-stone-100 px-3.5 py-3 last:border-b-0"
                        >
                            <div class="flex min-w-0 items-center gap-2.5">
                                <span
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-full text-xs font-semibold"
                                    :class="avatarTone(member.name)"
                                >
                                    {{ initials(member.name) }}
                                </span>
                                <span class="truncate text-sm font-medium text-[#1C1917]">
                                    {{ member.name }}
                                </span>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                <div class="relative">
                                    <span
                                        class="pointer-events-none absolute inset-y-0 left-2.5 flex items-center text-xs text-stone-400"
                                    >
                                        RM
                                    </span>
                                    <input
                                        type="text"
                                        inputmode="decimal"
                                        class="h-9 w-28 rounded-lg border-stone-300 pe-2 ps-8 text-right text-sm tabular-nums text-[#1C1917] shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15 sm:w-32"
                                        :value="form.custom_amounts[member.id] ?? ''"
                                        @input="
                                            form.custom_amounts[member.id] = (
                                                $event.target as HTMLInputElement
                                            ).value
                                        "
                                    />
                                </div>
                            </div>
                        </div>
                        <div
                            v-if="customPreview"
                            class="border-t border-stone-100 px-3.5 py-2.5 text-xs"
                            :class="
                                customPreview.valid
                                    ? 'bg-emerald-50 text-emerald-800'
                                    : 'bg-amber-50 text-amber-800'
                            "
                        >
                            {{ customPreview.message }}
                        </div>
                        <InputError
                            class="px-3.5 pb-3"
                            :message="pageErrors.custom_amounts || pageErrors.participants"
                        />
                    </div>

                    <div
                        v-if="form.split_method === 'percentage'"
                        class="overflow-hidden rounded-xl border border-stone-200 bg-white"
                    >
                        <div
                            v-for="member in selectedMembers"
                            :key="member.id"
                            class="flex items-center justify-between gap-3 border-b border-stone-100 px-3.5 py-3 last:border-b-0"
                        >
                            <div class="flex min-w-0 items-center gap-2.5">
                                <span
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-full text-xs font-semibold"
                                    :class="avatarTone(member.name)"
                                >
                                    {{ initials(member.name) }}
                                </span>
                                <span class="truncate text-sm font-medium text-[#1C1917]">
                                    {{ member.name }}
                                </span>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                <div class="relative">
                                    <input
                                        :id="`percentage-${member.id}`"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        max="100"
                                        class="h-9 w-24 rounded-lg border-stone-300 pe-8 ps-2 text-right text-sm tabular-nums text-[#1C1917] shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15 sm:w-28"
                                        :value="form.percentages[member.id] ?? ''"
                                        @input="
                                            form.percentages[member.id] = (
                                                $event.target as HTMLInputElement
                                            ).value
                                        "
                                    />
                                    <span
                                        class="pointer-events-none absolute inset-y-0 right-2.5 flex items-center text-xs text-stone-400"
                                    >
                                        %
                                    </span>
                                </div>
                                <span
                                    v-if="percentagePreview"
                                    class="hidden min-w-[4.5rem] text-right text-xs font-medium tabular-nums text-stone-500 sm:inline"
                                >
                                    {{
                                        formatMyr(
                                            percentagePreview.lines.find(
                                                (line) => line.userId === member.id,
                                            )?.sen ?? 0,
                                        )
                                    }}
                                </span>
                            </div>
                        </div>
                        <div
                            v-if="percentagePreview"
                            class="space-y-1 border-t border-stone-100 px-3.5 py-2.5 text-xs"
                            :class="
                                percentagePreview.valid
                                    ? 'bg-emerald-50 text-emerald-800'
                                    : 'bg-amber-50 text-amber-800'
                            "
                        >
                            <p
                                v-for="line in percentagePreview.lines.filter((item) => item.remainderOnly)"
                                :key="`remainder-${line.userId}`"
                            >
                                {{ line.name }} (remainder):
                                <span class="font-semibold tabular-nums">{{ formatMyr(line.sen) }}</span>
                            </p>
                            <p>{{ percentagePreview.message }}</p>
                        </div>
                        <InputError
                            class="px-3.5 pb-3"
                            :message="form.errors.percentages || pageErrors.percentages"
                        />
                    </div>

                    <div
                        v-if="!expense"
                        class="rounded-xl border border-stone-200 bg-stone-50/50 px-4 py-3.5"
                    >
                        <label class="flex items-center justify-between gap-3">
                            <span>
                                <span class="block text-sm font-semibold text-[#1C1917]">
                                    Repeat monthly
                                </span>
                                <span class="mt-0.5 block text-xs text-stone-500">
                                    Also creates a recurring schedule you can manage later
                                </span>
                            </span>
                            <span class="relative inline-flex h-7 w-12 shrink-0 items-center">
                                <input type="checkbox" class="peer sr-only" v-model="form.is_recurring" />
                                <span
                                    class="h-7 w-12 rounded-full bg-stone-200 transition peer-checked:bg-[#14532D]"
                                />
                                <span
                                    class="absolute left-1 top-1 h-5 w-5 rounded-full bg-white shadow-sm transition peer-checked:translate-x-5"
                                />
                            </span>
                        </label>
                        <div v-if="form.is_recurring" class="relative mt-3">
                            <input
                                type="number"
                                min="1"
                                max="31"
                                class="h-11 w-full rounded-xl border-stone-300 pe-24 text-sm text-[#1C1917] shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15"
                                :value="form.recurrence_day_of_month ?? ''"
                                @input="
                                    form.recurrence_day_of_month = (
                                        $event.target as HTMLInputElement
                                    ).value
                                "
                            />
                            <span
                                class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-stone-400"
                            >
                                day of month
                            </span>
                        </div>
                        <InputError :message="form.errors.recurrence_day_of_month" />
                    </div>

                    <div
                        v-else-if="expense?.recurring_series_id"
                        class="rounded-xl border border-stone-200 bg-stone-50/50 px-4 py-3.5 text-sm text-stone-600"
                    >
                        This bill is part of a recurring schedule. Changes here apply only to
                        {{ expense.year_month }}. Manage future months in
                        <Link :href="route('recurring.index')" class="font-medium text-[#14532D] hover:underline">
                            Recurring Bills
                        </Link>.
                    </div>

                    <InputError :message="pageErrors.expense" />
                </section>

                <div
                    class="flex items-center justify-end gap-3 border-t border-stone-100 bg-stone-50/70 px-6 py-4 sm:px-7"
                >
                    <Link :href="route('dashboard')">
                        <SecondaryButton type="button">Cancel</SecondaryButton>
                    </Link>
                    <PrimaryButton :disabled="form.processing">
                        {{ expense ? 'Save changes' : 'Add expense' }}
                    </PrimaryButton>
                </div>
            </form>

            <section
                v-if="expense?.audit_logs?.length"
                class="mt-6 rounded-2xl border border-stone-200/90 bg-white p-5 shadow-[0_1px_3px_rgba(28,25,23,0.04)] sm:p-6"
            >
                <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                    Activity
                </h2>
                <ol class="relative mt-5 space-y-6 border-s border-stone-200 ms-3.5">
                    <li
                        v-for="log in expense.audit_logs"
                        :key="log.id"
                        class="relative ms-6"
                    >
                        <span
                            class="absolute -start-[1.9rem] flex h-7 w-7 items-center justify-center rounded-full text-[10px] font-bold"
                            :class="timelineTone(log.action)"
                        >
                            {{ log.user_name.charAt(0) }}
                        </span>
                        <p class="text-sm text-stone-600">
                            <strong class="font-semibold text-[#1C1917]">{{ log.user_name }}</strong>
                            {{ ' ' }}{{ log.description }}
                        </p>
                        <p class="mt-1 text-xs text-stone-400">
                            {{
                                log.created_at
                                    ? new Date(log.created_at).toLocaleString('en-MY', {
                                          dateStyle: 'medium',
                                          timeStyle: 'short',
                                      })
                                    : ''
                            }}
                        </p>
                    </li>
                </ol>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
