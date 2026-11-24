<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextArea from '@/Components/TextArea.vue';
import TextInput from '@/Components/TextInput.vue';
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
    receipt_path?: string | null;
    receipt_url?: string | null;
    is_recurring?: boolean;
    recurrence_day_of_month?: number | null;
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
              ? `Sum of percentages: 100. Leftover sen assigned to Admin: ${remainder}.`
              : `Sum of percentages: ${ (basisPointTotal / 100).toFixed(2) } (must equal exactly 100).`,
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

function formatSen(sen: number): string {
    return `RM${(sen / 100).toFixed(2)} (${sen} sen)`;
}

const pageErrors = computed(
    () => usePage().props.errors as Record<string, string>,
);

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
        <template #header>
            <h2 class="text-xl font-semibold tracking-tight text-slate-900">
                {{ expense ? 'Edit expense' : 'Add expense' }}
            </h2>
        </template>

        <div class="py-6 sm:py-8">
            <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
                <form class="space-y-6 rounded-2xl border border-slate-100 bg-white p-5 shadow-sm sm:p-6" @submit.prevent="submit">
                    <div>
                        <InputLabel for="name" value="Expense name" />
                        <TextInput id="name" class="mt-1 block w-full" v-model="form.name" required />
                        <InputError class="mt-2" :message="form.errors.name" />
                    </div>

                    <div>
                        <InputLabel for="category" value="Category" />
                        <select
                            id="category"
                            v-model="form.category"
                            class="mt-1 block h-11 w-full rounded-2xl border-slate-200 shadow-sm focus:border-slate-900 focus:ring-slate-900"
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

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <InputLabel for="amount" value="Amount (RM)" />
                            <TextInput
                                id="amount"
                                class="mt-1 block w-full"
                                v-model="form.amount"
                                required
                                placeholder="438.82"
                            />
                            <InputError class="mt-2" :message="form.errors.amount" />
                        </div>
                        <div>
                            <InputLabel for="year_month" value="Month" />
                            <TextInput
                                id="year_month"
                                type="month"
                                class="mt-1 block w-full"
                                v-model="form.year_month"
                                required
                            />
                        </div>
                    </div>

                    <div>
                        <InputLabel for="due_date" value="Due date (optional)" />
                        <TextInput
                            id="due_date"
                            type="date"
                            class="mt-1 block w-full"
                            v-model="form.due_date"
                        />
                    </div>

                    <div>
                        <InputLabel for="description" value="Description (optional)" />
                        <TextArea id="description" class="mt-1 block w-full" v-model="form.description" />
                    </div>

                    <div>
                        <InputLabel for="receipt" value="Receipt (optional)" />
                        <label
                            for="receipt"
                            class="mt-1 flex min-h-24 cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50 px-4 py-5 text-center"
                        >
                            <span class="text-sm font-medium text-slate-700">
                                {{ form.receipt ? form.receipt.name : 'Click to upload a bill or receipt' }}
                            </span>
                            <span class="mt-1 text-xs text-slate-500">JPG, PNG, or PDF</span>
                            <input
                                id="receipt"
                                type="file"
                                class="sr-only"
                                accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                                @change="
                                    form.receipt =
                                        ($event.target as HTMLInputElement).files?.[0] ??
                                        null
                                "
                            />
                        </label>
                        <InputError class="mt-2" :message="form.errors.receipt" />
                        <a
                            v-if="expense?.receipt_url"
                            :href="expense.receipt_url"
                            target="_blank"
                            rel="noopener"
                            class="mt-2 inline-flex text-sm font-medium text-slate-900"
                        >
                            View current receipt
                        </a>
                    </div>

                    <div>
                        <InputLabel value="People responsible" />
                        <div class="mt-2 grid gap-2">
                            <label
                                v-for="member in members"
                                :key="member.id"
                                class="flex min-h-11 items-center gap-3 rounded-2xl border border-slate-100 px-3 py-2 text-sm text-slate-800"
                            >
                                <input
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-slate-300 text-slate-900 focus:ring-slate-900"
                                    :checked="form.responsible_user_ids.includes(member.id)"
                                    @change="toggleMember(member.id)"
                                />
                                {{ member.name }}
                            </label>
                        </div>
                        <InputError class="mt-2" :message="form.errors.responsible_user_ids" />
                    </div>

                    <div>
                        <InputLabel value="Split method" />
                        <div class="mt-2 grid grid-cols-3 gap-1 rounded-2xl bg-slate-100 p-1">
                            <label
                                class="flex h-11 cursor-pointer items-center justify-center rounded-xl text-sm font-medium"
                                :class="form.split_method === 'equal' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500'"
                            >
                                <input type="radio" class="sr-only" value="equal" v-model="form.split_method" />
                                Equal
                            </label>
                            <label
                                class="flex h-11 cursor-pointer items-center justify-center rounded-xl text-sm font-medium"
                                :class="form.split_method === 'percentage' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500'"
                            >
                                <input type="radio" class="sr-only" value="percentage" v-model="form.split_method" />
                                Percentage
                            </label>
                            <label
                                class="flex h-11 cursor-pointer items-center justify-center rounded-xl text-sm font-medium"
                                :class="form.split_method === 'custom' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500'"
                            >
                                <input type="radio" class="sr-only" value="custom" v-model="form.split_method" />
                                Custom
                            </label>
                        </div>
                        <p class="mt-2 text-xs text-slate-500">
                            Equal and percentage splits assign leftover sen to the House Admin, even if they were not selected.
                        </p>
                    </div>

                    <div v-if="form.split_method === 'custom'" class="space-y-3">
                        <div v-for="member in selectedMembers" :key="member.id">
                            <InputLabel :value="member.name" />
                            <div class="relative mt-1">
                                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-slate-400">RM</span>
                                <TextInput
                                    class="block w-full ps-12"
                                    :model-value="form.custom_amounts[member.id] ?? ''"
                                    @update:model-value="form.custom_amounts[member.id] = $event"
                                />
                            </div>
                            <InputError class="mt-1" :message="pageErrors[`custom_amounts.${member.id}`]" />
                        </div>
                        <InputError :message="pageErrors.custom_amounts || pageErrors.participants" />
                    </div>

                    <div v-if="form.split_method === 'percentage'" class="space-y-3">
                        <div v-for="member in selectedMembers" :key="member.id">
                            <label :for="`percentage-${member.id}`" class="block text-sm font-medium text-slate-600">{{ member.name }}</label>
                            <div class="relative mt-1">
                                <input
                                    :id="`percentage-${member.id}`"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    max="100"
                                    class="h-11 w-full rounded-2xl border-slate-200 pe-10 shadow-sm focus:border-slate-900 focus:ring-slate-900"
                                    :value="form.percentages[member.id] ?? ''"
                                    @input="
                                        form.percentages[member.id] = (
                                            $event.target as HTMLInputElement
                                        ).value
                                    "
                                />
                                <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-slate-400">%</span>
                            </div>
                        </div>
                        <div
                            v-if="percentagePreview"
                            class="rounded-2xl bg-slate-50 p-4 text-sm text-slate-700"
                        >
                            <p
                                v-for="(line, index) in [
                                    ...percentagePreview.lines.map(
                                        (previewLine) =>
                                            previewLine.remainderOnly
                                                ? `${previewLine.name} (remainder only): ${formatSen(previewLine.sen)}`
                                                : `${previewLine.name} (${previewLine.percentage}%): ${formatSen(previewLine.sen)}`,
                                    ),
                                    percentagePreview.message,
                                ]"
                                :key="index"
                            >
                                {{ line }}
                            </p>
                        </div>
                        <InputError :message="form.errors.percentages || pageErrors.percentages" />
                    </div>

                    <div class="rounded-2xl border border-slate-100 p-4">
                        <label class="flex items-center justify-between gap-3">
                            <span>
                                <span class="block text-sm font-semibold text-slate-900">Make this a recurring monthly bill</span>
                                <span
                                    v-if="form.is_recurring && form.recurrence_day_of_month"
                                    class="mt-1 inline-flex rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600"
                                >
                                    Monthly on {{ form.recurrence_day_of_month }}
                                </span>
                            </span>
                            <span class="relative inline-flex h-7 w-12 shrink-0 items-center">
                                <input type="checkbox" class="peer sr-only" v-model="form.is_recurring" />
                                <span class="h-7 w-12 rounded-full bg-slate-200 transition peer-checked:bg-slate-900" />
                                <span class="absolute left-1 top-1 h-5 w-5 rounded-full bg-white shadow-sm transition peer-checked:translate-x-5" />
                            </span>
                        </label>
                        <div v-if="form.is_recurring" class="relative mt-3">
                            <input
                                type="number"
                                min="1"
                                max="31"
                                class="h-11 w-full rounded-2xl border-slate-200 pe-24 shadow-sm focus:border-slate-900 focus:ring-slate-900"
                                :value="form.recurrence_day_of_month ?? ''"
                                @input="
                                    form.recurrence_day_of_month = (
                                        $event.target as HTMLInputElement
                                    ).value
                                "
                            />
                            <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-slate-400">day of month</span>
                        </div>
                        <InputError :message="form.errors.recurrence_day_of_month" />
                    </div>

                    <InputError :message="pageErrors.expense" />

                    <div class="flex items-center gap-3">
                        <PrimaryButton :disabled="form.processing">
                            {{ expense ? 'Save expense' : 'Add expense' }}
                        </PrimaryButton>
                        <Link :href="route('dashboard')" class="text-sm font-medium text-slate-600">
                            Cancel
                        </Link>
                    </div>
                </form>

                <section
                    v-if="expense?.audit_logs?.length"
                    class="mt-6 rounded-2xl border border-slate-100 bg-white p-5 shadow-sm"
                >
                    <h3 class="font-semibold text-slate-900">Activity</h3>
                    <ol class="relative mt-5 space-y-6 border-s border-slate-100 ms-3">
                        <li
                            v-for="log in expense.audit_logs"
                            :key="log.id"
                            class="ms-6"
                        >
                            <span
                                class="absolute -start-3 flex h-6 w-6 items-center justify-center rounded-full bg-slate-900 text-[10px] font-bold text-white"
                            >
                                {{ log.user_name.charAt(0) }}
                            </span>
                            <p class="text-sm font-medium text-slate-900">{{ log.user_name }}</p>
                            <p class="text-sm text-slate-600">{{ log.description }}</p>
                            <p class="mt-1 text-xs text-slate-400">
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
        </div>
    </AuthenticatedLayout>
</template>
