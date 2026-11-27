<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PaymentDetails from '@/Components/PaymentDetails.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import TextArea from '@/Components/TextArea.vue';
import { formatMonth, formatMyr } from '@/lib/money';
import { DOCUMENT_ACCEPT, DOCUMENT_FORMATS_HINT, describeSelectedFile, documentLinkLabel, type DocumentFormat } from '@/lib/documents';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const house = usePage().props.house;

const props = defineProps<{
    unpaid: Array<{
        id: number;
        expense: string;
        category?: string;
        month: string;
        amount_sen: number;
    }>;
    history: Array<{
        id: number;
        date: string;
        expense: string;
        category?: string;
        month: string;
        amount_sen: number;
        status: string;
        payment_proof_url: string | null;
        payment_proof_format: DocumentFormat | null;
    }>;
}>();

const form = useForm({
    expense_participant_ids: [] as number[],
    receipt: null as File | null,
    notes: '',
});

const receiptInput = ref<HTMLInputElement | null>(null);

const selectedTotalSen = computed(() =>
    props.unpaid
        .filter((item) => form.expense_participant_ids.includes(item.id))
        .reduce((sum, item) => sum + item.amount_sen, 0),
);

const selectedCount = computed(() => form.expense_participant_ids.length);

const allSelected = computed(
    () =>
        props.unpaid.length > 0 &&
        props.unpaid.every((item) => form.expense_participant_ids.includes(item.id)),
);

const toggleShare = (id: number) => {
    if (form.expense_participant_ids.includes(id)) {
        form.expense_participant_ids = form.expense_participant_ids.filter((value) => value !== id);
        return;
    }

    form.expense_participant_ids = [...form.expense_participant_ids, id];
};

const toggleSelectAll = () => {
    if (allSelected.value) {
        form.expense_participant_ids = [];
        return;
    }

    form.expense_participant_ids = props.unpaid.map((item) => item.id);
};

const openFilePicker = () => {
    receiptInput.value?.click();
};

const submit = () => {
    form.post(route('payments.store'), {
        forceFormData: true,
        onSuccess: () => form.reset('expense_participant_ids', 'receipt', 'notes'),
    });
};
</script>

<template>
    <Head title="Payments" />

    <AuthenticatedLayout>
        <div class="mx-auto max-w-5xl px-4 pt-8 pb-14 sm:px-6">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-stone-500">
                Settlements & receipts
            </p>
            <h1 class="mt-1.5 font-display text-2xl font-extrabold tracking-tight text-[#1C1917] sm:text-3xl">
                Payments
            </h1>

            <section
                class="mt-6 overflow-hidden rounded-2xl border border-stone-200/90 bg-white shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
            >
                <div class="border-b border-stone-100 p-6">
                    <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                        Pay unpaid expenses
                    </h2>
                    <p class="mt-1 text-sm text-[#57534E]">
                        Select one or more unpaid shares, attach a transfer receipt, and submit a
                        single payment.
                    </p>
                </div>

                <div v-if="!unpaid.length" class="p-8 text-center">
                    <div
                        class="mx-auto flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-50 text-[#14532D]"
                        aria-hidden="true"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                        </svg>
                    </div>
                    <p class="mt-3 font-display text-sm font-bold text-[#1C1917]">
                        You’re all caught up
                    </p>
                    <p class="mt-1 text-xs text-stone-500">
                        No unpaid expense shares to settle right now.
                    </p>
                </div>

                <form v-else class="p-6" @submit.prevent="submit">
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">
                            Unpaid shares
                        </p>
                        <button
                            v-if="unpaid.length > 1"
                            type="button"
                            class="text-xs font-medium text-[#14532D] hover:underline"
                            @click="toggleSelectAll"
                        >
                            {{ allSelected ? 'Clear selection' : 'Select all' }}
                        </button>
                    </div>

                    <div class="space-y-2.5">
                        <button
                            v-for="item in unpaid"
                            :key="item.id"
                            type="button"
                            class="flex w-full cursor-pointer items-center justify-between gap-4 rounded-xl border p-4 text-left transition"
                            :class="
                                form.expense_participant_ids.includes(item.id)
                                    ? 'border-[#14532D]/40 bg-emerald-50/35'
                                    : 'border-stone-200 bg-white hover:bg-stone-50/80'
                            "
                            @click="toggleShare(item.id)"
                        >
                            <span class="flex min-w-0 items-start gap-3">
                                <input
                                    type="checkbox"
                                    class="mt-0.5 rounded-md border-stone-300 text-[#14532D] shadow-sm focus:ring-[#14532D]"
                                    :checked="form.expense_participant_ids.includes(item.id)"
                                    tabindex="-1"
                                    @click.prevent
                                />
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold text-[#1C1917]">
                                        {{ item.expense }}
                                    </span>
                                    <span class="mt-0.5 block text-xs text-stone-500">
                                        {{ formatMonth(item.month)
                                        }}{{ item.category ? ` · ${item.category}` : '' }}
                                    </span>
                                </span>
                            </span>
                            <span
                                class="shrink-0 font-display text-sm font-bold tabular-nums text-[#1C1917]"
                            >
                                {{ formatMyr(item.amount_sen) }}
                            </span>
                        </button>
                    </div>
                    <InputError :message="form.errors.expense_participant_ids" />

                    <div
                        v-if="house?.payment_instructions || house?.payment_qr_url"
                        class="mt-4"
                    >
                        <PaymentDetails
                            :instructions="house?.payment_instructions"
                            :qr-url="house?.payment_qr_url"
                            collapsible
                        />
                    </div>

                    <div
                        class="mt-4 flex items-center justify-between rounded-xl border border-stone-200/80 bg-stone-50 px-4 py-3.5"
                    >
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">
                                Selected total
                            </p>
                            <p class="mt-0.5 text-xs tabular-nums text-stone-400">
                                {{ selectedCount }}
                                {{ selectedCount === 1 ? 'item' : 'items' }} selected
                            </p>
                        </div>
                        <p
                            class="font-display text-xl font-extrabold tabular-nums"
                            :class="selectedTotalSen > 0 ? 'text-[#14532D]' : 'text-stone-400'"
                        >
                            {{ formatMyr(selectedTotalSen) }}
                        </p>
                    </div>

                    <div class="mt-5">
                        <input
                            ref="receiptInput"
                            type="file"
                            class="sr-only"
                            :accept="DOCUMENT_ACCEPT"
                            @change="
                                form.receipt =
                                    ($event.target as HTMLInputElement).files?.[0] ?? null
                            "
                        />
                        <button
                            type="button"
                            class="flex w-full cursor-pointer items-center justify-between gap-4 rounded-xl border border-dashed border-stone-300 bg-stone-50/50 p-5 text-left transition hover:border-[#14532D]/50 hover:bg-stone-50"
                            @click="openFilePicker"
                        >
                            <span class="flex min-w-0 items-center gap-3">
                                <span
                                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-stone-200 bg-white text-stone-600"
                                    aria-hidden="true"
                                >
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5" />
                                    </svg>
                                </span>
                                <span class="min-w-0">
                                    <span
                                        class="block text-sm font-medium"
                                        :class="form.receipt ? 'text-emerald-700' : 'text-[#1C1917]'"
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
                        </button>
                        <InputError :message="form.errors.receipt" />
                    </div>

                    <div class="mt-5">
                        <InputLabel for="notes" value="Notes" />
                        <TextArea
                            id="notes"
                            rows="2"
                            v-model="form.notes"
                            placeholder="Optional reference or transfer note..."
                        />
                        <InputError :message="form.errors.notes" />
                    </div>

                    <div class="mt-6 flex items-center justify-end border-t border-stone-100 pt-4">
                        <PrimaryButton
                            class="px-5"
                            :class="{ 'opacity-45': form.processing }"
                            :disabled="form.processing || form.expense_participant_ids.length === 0"
                        >
                            Submit payment
                        </PrimaryButton>
                    </div>
                </form>
            </section>

            <section
                class="mt-6 overflow-hidden rounded-2xl border border-stone-200/90 bg-white shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
            >
                <div class="border-b border-stone-100 px-6 py-4">
                    <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                        Payment history
                    </h2>
                </div>

                <div v-if="history.length" class="space-y-2 p-3 md:hidden">
                    <article
                        v-for="item in history"
                        :key="item.id"
                        class="rounded-xl border border-stone-100 p-4"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-[#1C1917]">{{ item.expense }}</p>
                                <p class="mt-0.5 text-xs text-stone-400">
                                    {{ item.date }} · {{ formatMonth(item.month) }}
                                </p>
                            </div>
                            <p class="shrink-0 text-sm font-semibold tabular-nums text-[#1C1917]">
                                {{ formatMyr(item.amount_sen) }}
                            </p>
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            <StatusBadge :status="item.status" />
                            <a
                                v-if="item.payment_proof_url"
                                :href="item.payment_proof_url"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-1 rounded-lg border border-stone-200 bg-white px-2.5 py-1 text-xs font-medium text-stone-700 transition hover:bg-stone-50"
                            >
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                </svg>
                                {{ documentLinkLabel(item.payment_proof_format) }}
                            </a>
                        </div>
                    </article>
                </div>

                <div v-if="history.length" class="hidden overflow-x-auto md:block">
                    <table class="min-w-full text-left text-sm">
                        <thead class="bg-stone-50/70 text-[11px] font-semibold uppercase tracking-wider text-stone-500">
                            <tr>
                                <th class="px-6 py-3">Date</th>
                                <th class="px-6 py-3">Expense</th>
                                <th class="px-6 py-3 text-right">Amount</th>
                                <th class="px-6 py-3 text-right">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr
                                v-for="item in history"
                                :key="item.id"
                                class="transition-colors hover:bg-stone-50/80"
                            >
                                <td class="px-6 py-4 text-xs tabular-nums text-stone-500">
                                    {{ item.date }}
                                </td>
                                <td class="px-6 py-4">
                                    <p class="text-sm font-semibold text-[#1C1917]">
                                        {{ item.expense }}
                                    </p>
                                    <p class="text-xs text-stone-400">
                                        {{ formatMonth(item.month) }}
                                    </p>
                                </td>
                                <td
                                    class="px-6 py-4 text-right text-sm font-semibold tabular-nums text-[#1C1917]"
                                >
                                    {{ formatMyr(item.amount_sen) }}
                                </td>
                                <td class="px-6 py-4">
                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        <StatusBadge :status="item.status" />
                                        <a
                                            v-if="item.payment_proof_url"
                                            :href="item.payment_proof_url"
                                            target="_blank"
                                            rel="noopener"
                                            class="inline-flex items-center gap-1 rounded-lg border border-stone-200 bg-white px-2.5 py-1 text-xs font-medium text-stone-700 transition hover:bg-stone-50"
                                        >
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                            </svg>
                                            {{ documentLinkLabel(item.payment_proof_format) }}
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p v-else class="px-6 py-10 text-sm text-stone-500">
                    You have no payment records in this house yet.
                </p>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
