<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextArea from '@/Components/TextArea.vue';
import TextInput from '@/Components/TextInput.vue';
import { avatarTone, initials } from '@/lib/avatar';
import { formatMonth, formatMyr } from '@/lib/money';
import { useAction } from '@/lib/useAction';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

type MemberOption = { id: number; name: string };

type SeriesMember = {
    user_id: number;
    name: string;
    amount_sen: number | null;
    percentage: string | null;
};

type SeriesRow = {
    id: number;
    name: string;
    description: string | null;
    notes: string | null;
    category: string;
    amount_sen: number;
    amount: string;
    split_method: 'equal' | 'custom' | 'percentage';
    recurrence_day_of_month: number;
    status: 'active' | 'paused' | 'stopped';
    next_bill_month: string;
    next_due_day: number;
    responsible_user_ids: number[];
    custom_amounts: Record<number, string>;
    percentages: Record<number, string>;
    members: SeriesMember[];
};

const props = defineProps<{
    series: SeriesRow[];
    is_admin: boolean;
    categories: Record<string, string[]>;
    members: MemberOption[];
}>();

const action = useAction();
const showingForm = ref(false);
const editingId = ref<number | null>(null);
const stoppedOpen = ref(false);

const form = useForm({
    name: '',
    category: 'House Rent',
    amount: '',
    description: '',
    notes: '',
    split_method: 'equal' as 'equal' | 'custom' | 'percentage',
    recurrence_day_of_month: '1',
    responsible_user_ids: props.members.map((member) => member.id),
    custom_amounts: {} as Record<number, string>,
    percentages: {} as Record<number, string>,
    generate_current_month: false,
});

const activeSeries = computed(() => props.series.filter((row) => row.status === 'active'));
const pausedSeries = computed(() => props.series.filter((row) => row.status === 'paused'));
const stoppedSeries = computed(() => props.series.filter((row) => row.status === 'stopped'));

const selectedMembers = computed(() =>
    props.members.filter((member) => form.responsible_user_ids.includes(member.id)),
);

const categoryOptions = computed(() => Object.values(props.categories).flat());

const resetForm = () => {
    editingId.value = null;
    form.reset();
    form.clearErrors();
    form.split_method = 'equal';
    form.recurrence_day_of_month = '1';
    form.responsible_user_ids = props.members.map((member) => member.id);
    form.custom_amounts = {};
    form.percentages = {};
    form.generate_current_month = false;
    form.category = 'House Rent';
};

const openCreate = () => {
    resetForm();
    showingForm.value = true;
};

const openEdit = (row: SeriesRow) => {
    editingId.value = row.id;
    showingForm.value = true;
    form.name = row.name;
    form.category = row.category;
    form.amount = row.amount;
    form.description = row.description ?? '';
    form.notes = row.notes ?? '';
    form.split_method = row.split_method;
    form.recurrence_day_of_month = String(row.recurrence_day_of_month);
    form.responsible_user_ids =
        row.responsible_user_ids.length > 0
            ? [...row.responsible_user_ids]
            : props.members.map((member) => member.id);
    form.custom_amounts = { ...row.custom_amounts };
    form.percentages = { ...row.percentages };
    form.generate_current_month = false;
    form.clearErrors();
};

const closeForm = () => {
    showingForm.value = false;
    resetForm();
};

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

const submitForm = () => {
    if (form.processing) {
        return;
    }

    if (editingId.value !== null) {
        form.patch(route('recurring.update', editingId.value), {
            preserveScroll: true,
            onSuccess: () => closeForm(),
        });
        return;
    }

    form.post(route('recurring.store'), {
        preserveScroll: true,
        onSuccess: () => closeForm(),
    });
};

const pauseSeries = (id: number) => {
    action.run('post', route('recurring.pause', id), { key: `pause-${id}` });
};

const resumeSeries = (id: number) => {
    action.run('post', route('recurring.resume', id), { key: `resume-${id}` });
};

const stopSeries = (id: number) => {
    action.run('post', route('recurring.stop', id), {
        key: `stop-${id}`,
        confirm:
            'Stop this recurring bill permanently? Past bills are kept. Future months will not be generated.',
    });
};

const splitSummary = (row: SeriesRow): string => {
    if (row.split_method === 'equal') {
        const count = row.members.length || props.members.length || 0;
        return count > 0 ? `Equal · ${count} people` : 'Equal';
    }

    if (row.split_method === 'percentage') {
        return `Percentage · ${row.members.map((member) => `${member.name} ${member.percentage}%`).join(', ')}`;
    }

    return `Custom · ${row.members.map((member) => `${member.name} ${formatMyr(member.amount_sen ?? 0)}`).join(', ')}`;
};

const statusLabel = (status: SeriesRow['status']): string => {
    if (status === 'active') {
        return 'Active';
    }

    if (status === 'paused') {
        return 'Paused';
    }

    return 'Stopped';
};
</script>

<template>
    <Head title="Recurring Bills" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h1 class="font-display text-2xl font-extrabold tracking-tight text-[#1C1917]">
                        Recurring Bills
                    </h1>
                    <p class="mt-1 text-sm text-stone-500">
                        Monthly schedules for rent, wifi, and other repeating house costs.
                    </p>
                </div>
                <PrimaryButton v-if="is_admin && !showingForm" type="button" @click="openCreate">
                    Add recurring bill
                </PrimaryButton>
            </div>
        </template>

        <div class="mx-auto max-w-6xl space-y-6 px-4 pt-6 sm:px-6">
            <section
                v-if="is_admin && showingForm"
                class="overflow-hidden rounded-2xl border border-stone-200/90 bg-white shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
            >
                <div class="border-b border-stone-100 px-6 py-5 sm:px-7">
                    <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                        {{ editingId ? 'Edit recurring bill' : 'New recurring bill' }}
                    </h2>
                    <p class="mt-1 text-sm text-stone-500">
                        Future months use these terms. Existing bills are left unchanged.
                    </p>
                </div>

                <form class="space-y-5 p-6 sm:p-7" @submit.prevent="submitForm">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <InputLabel for="name" value="Name" />
                            <TextInput id="name" class="mt-1.5 block w-full" v-model="form.name" />
                            <InputError :message="form.errors.name" />
                        </div>
                        <div>
                            <InputLabel for="category" value="Category" />
                            <select
                                id="category"
                                class="mt-1.5 h-11 w-full rounded-xl border-stone-300 text-sm text-[#1C1917] shadow-sm focus:border-[#14532D] focus:outline-none focus:ring-2 focus:ring-[#14532D]/15"
                                v-model="form.category"
                            >
                                <option v-for="category in categoryOptions" :key="category" :value="category">
                                    {{ category }}
                                </option>
                            </select>
                            <InputError :message="form.errors.category" />
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <InputLabel for="amount" value="Amount (RM)" />
                            <TextInput id="amount" class="mt-1.5 block w-full" v-model="form.amount" />
                            <InputError :message="form.errors.amount" />
                        </div>
                        <div>
                            <InputLabel for="day" value="Day of month" />
                            <TextInput
                                id="day"
                                type="number"
                                min="1"
                                max="31"
                                class="mt-1.5 block w-full"
                                v-model="form.recurrence_day_of_month"
                            />
                            <InputError :message="form.errors.recurrence_day_of_month" />
                        </div>
                    </div>

                    <div>
                        <InputLabel for="description" value="Description" />
                        <TextArea id="description" class="mt-1.5" rows="2" v-model="form.description" />
                        <InputError :message="form.errors.description" />
                    </div>

                    <div>
                        <InputLabel for="notes" value="Notes" />
                        <TextArea id="notes" class="mt-1.5" rows="2" v-model="form.notes" />
                        <InputError :message="form.errors.notes" />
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
                                v-for="method in ['equal', 'percentage', 'custom'] as const"
                                :key="method"
                                class="flex h-10 cursor-pointer items-center justify-center rounded-lg text-sm font-medium capitalize transition"
                                :class="
                                    form.split_method === method
                                        ? 'bg-white font-semibold text-[#1C1917] shadow-sm'
                                        : 'text-stone-500'
                                "
                            >
                                <input type="radio" class="sr-only" :value="method" v-model="form.split_method" />
                                {{ method }}
                            </label>
                        </div>
                    </div>

                    <div
                        v-if="form.split_method === 'custom'"
                        class="overflow-hidden rounded-xl border border-stone-200"
                    >
                        <div
                            v-for="member in selectedMembers"
                            :key="member.id"
                            class="flex items-center justify-between gap-3 border-b border-stone-100 px-3.5 py-3 last:border-b-0"
                        >
                            <span class="text-sm font-medium text-[#1C1917]">{{ member.name }}</span>
                            <input
                                type="text"
                                inputmode="decimal"
                                class="h-9 w-28 rounded-lg border-stone-300 text-right text-sm"
                                :value="form.custom_amounts[member.id] ?? ''"
                                @input="
                                    form.custom_amounts[member.id] = (
                                        $event.target as HTMLInputElement
                                    ).value
                                "
                            />
                        </div>
                        <InputError class="px-3.5 py-2" :message="form.errors.custom_amounts" />
                    </div>

                    <div
                        v-if="form.split_method === 'percentage'"
                        class="overflow-hidden rounded-xl border border-stone-200"
                    >
                        <div
                            v-for="member in selectedMembers"
                            :key="member.id"
                            class="flex items-center justify-between gap-3 border-b border-stone-100 px-3.5 py-3 last:border-b-0"
                        >
                            <span class="text-sm font-medium text-[#1C1917]">{{ member.name }}</span>
                            <input
                                type="text"
                                inputmode="decimal"
                                class="h-9 w-24 rounded-lg border-stone-300 text-right text-sm"
                                :value="form.percentages[member.id] ?? ''"
                                @input="
                                    form.percentages[member.id] = (
                                        $event.target as HTMLInputElement
                                    ).value
                                "
                            />
                        </div>
                        <InputError class="px-3.5 py-2" :message="form.errors.percentages" />
                    </div>

                    <label
                        v-if="editingId === null"
                        class="flex items-start gap-3 rounded-xl border border-stone-200 bg-stone-50/60 px-4 py-3"
                    >
                        <input
                            type="checkbox"
                            class="mt-0.5 h-4 w-4 rounded border-stone-300 text-[#14532D] focus:ring-[#14532D]"
                            v-model="form.generate_current_month"
                        />
                        <span>
                            <span class="block text-sm font-semibold text-[#1C1917]">
                                Generate this month’s bill now
                            </span>
                            <span class="mt-0.5 block text-xs text-stone-500">
                                Creates the current Kuala Lumpur month immediately.
                            </span>
                        </span>
                    </label>

                    <InputError
                        :message="(form.errors as Record<string, string | undefined>).series"
                    />

                    <div class="flex justify-end gap-3">
                        <SecondaryButton type="button" @click="closeForm">Cancel</SecondaryButton>
                        <PrimaryButton :disabled="form.processing">
                            {{ editingId ? 'Save changes' : 'Create schedule' }}
                        </PrimaryButton>
                    </div>
                </form>
            </section>

            <section v-if="!is_admin" class="space-y-3">
                <article
                    v-for="row in activeSeries"
                    :key="row.id"
                    class="rounded-2xl border border-stone-200/90 bg-white p-5 shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
                >
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-xs font-medium uppercase tracking-wide text-stone-500">
                                {{ row.category }}
                            </p>
                            <h2 class="mt-1 font-display text-lg font-bold text-[#1C1917]">
                                {{ row.name }}
                            </h2>
                            <p class="mt-1 text-sm text-stone-500">
                                Day {{ row.recurrence_day_of_month }} · Next
                                {{ formatMonth(row.next_bill_month) }} (day {{ row.next_due_day }})
                            </p>
                        </div>
                        <p class="font-display text-lg font-bold tabular-nums text-[#1C1917]">
                            {{ formatMyr(row.amount_sen) }}
                        </p>
                    </div>
                    <p class="mt-3 text-sm text-stone-600">{{ splitSummary(row) }}</p>
                </article>

                <p
                    v-if="activeSeries.length === 0"
                    class="rounded-2xl border border-dashed border-stone-200 bg-white px-5 py-10 text-center text-sm text-stone-500"
                >
                    No active recurring bills right now.
                </p>
            </section>

            <template v-else>
                <section class="space-y-3">
                    <h2 class="font-display text-sm font-bold uppercase tracking-wide text-stone-500">
                        Active
                    </h2>
                    <article
                        v-for="row in activeSeries"
                        :key="row.id"
                        class="rounded-2xl border border-stone-200/90 bg-white p-5 shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
                    >
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="font-display text-lg font-bold text-[#1C1917]">
                                        {{ row.name }}
                                    </h3>
                                    <span
                                        class="rounded-md bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-[#14532D]"
                                    >
                                        {{ statusLabel(row.status) }}
                                    </span>
                                </div>
                                <p class="mt-1 text-sm text-stone-500">
                                    {{ row.category }} · Day {{ row.recurrence_day_of_month }} · Next
                                    {{ formatMonth(row.next_bill_month) }}
                                </p>
                                <p class="mt-2 text-sm text-stone-600">{{ splitSummary(row) }}</p>
                            </div>
                            <div class="flex flex-col items-stretch gap-2 sm:items-end">
                                <p class="font-display text-lg font-bold tabular-nums text-[#1C1917]">
                                    {{ formatMyr(row.amount_sen) }}
                                </p>
                                <div class="flex flex-wrap gap-2">
                                    <SecondaryButton type="button" @click="openEdit(row)">
                                        Edit
                                    </SecondaryButton>
                                    <SecondaryButton
                                        type="button"
                                        :disabled="action.processing.value"
                                        @click="pauseSeries(row.id)"
                                    >
                                        Pause
                                    </SecondaryButton>
                                    <button
                                        type="button"
                                        class="inline-flex h-11 items-center justify-center rounded-xl border border-rose-200 bg-white px-4 text-sm font-semibold text-rose-700 transition hover:bg-rose-50 disabled:opacity-50"
                                        :disabled="action.processing.value"
                                        @click="stopSeries(row.id)"
                                    >
                                        Stop
                                    </button>
                                </div>
                            </div>
                        </div>
                    </article>
                    <p
                        v-if="activeSeries.length === 0"
                        class="rounded-2xl border border-dashed border-stone-200 bg-white px-5 py-8 text-center text-sm text-stone-500"
                    >
                        No active schedules. Add one to automate monthly bills.
                    </p>
                </section>

                <section v-if="pausedSeries.length" class="space-y-3">
                    <h2 class="font-display text-sm font-bold uppercase tracking-wide text-stone-500">
                        Paused
                    </h2>
                    <article
                        v-for="row in pausedSeries"
                        :key="row.id"
                        class="rounded-2xl border border-stone-200/90 bg-white p-5"
                    >
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h3 class="font-display text-lg font-bold text-[#1C1917]">
                                    {{ row.name }}
                                </h3>
                                <p class="mt-1 text-sm text-stone-500">
                                    {{ row.category }} · Day {{ row.recurrence_day_of_month }} ·
                                    {{ formatMyr(row.amount_sen) }}
                                </p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <SecondaryButton type="button" @click="openEdit(row)">
                                    Edit
                                </SecondaryButton>
                                <SecondaryButton
                                    type="button"
                                    :disabled="action.processing.value"
                                    @click="resumeSeries(row.id)"
                                >
                                    Resume
                                </SecondaryButton>
                                <button
                                    type="button"
                                    class="inline-flex h-11 items-center justify-center rounded-xl border border-rose-200 bg-white px-4 text-sm font-semibold text-rose-700 transition hover:bg-rose-50 disabled:opacity-50"
                                    :disabled="action.processing.value"
                                    @click="stopSeries(row.id)"
                                >
                                    Stop
                                </button>
                            </div>
                        </div>
                    </article>
                </section>

                <section v-if="stoppedSeries.length" class="space-y-3">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between rounded-xl border border-stone-200 bg-stone-50 px-4 py-3 text-left"
                        @click="stoppedOpen = !stoppedOpen"
                    >
                        <span class="font-display text-sm font-bold uppercase tracking-wide text-stone-500">
                            Stopped ({{ stoppedSeries.length }})
                        </span>
                        <span class="text-sm text-stone-500">{{ stoppedOpen ? 'Hide' : 'Show' }}</span>
                    </button>
                    <template v-if="stoppedOpen">
                        <article
                            v-for="row in stoppedSeries"
                            :key="row.id"
                            class="rounded-2xl border border-stone-200/70 bg-white/80 p-5 opacity-80"
                        >
                            <h3 class="font-display text-base font-bold text-stone-700">
                                {{ row.name }}
                            </h3>
                            <p class="mt-1 text-sm text-stone-500">
                                {{ row.category }} · Day {{ row.recurrence_day_of_month }} ·
                                {{ formatMyr(row.amount_sen) }}
                            </p>
                        </article>
                    </template>
                </section>
            </template>
        </div>
    </AuthenticatedLayout>
</template>
