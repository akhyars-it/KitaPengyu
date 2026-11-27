<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Modal from '@/Components/Modal.vue';
import PaymentDetails from '@/Components/PaymentDetails.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { avatarTone, initials } from '@/lib/avatar';
import { formatMonth, formatMyr } from '@/lib/money';
import { useAction } from '@/lib/useAction';
import { DOCUMENT_ACCEPT, DOCUMENT_FORMATS_HINT, describeSelectedFile, documentLinkLabel, type DocumentFormat } from '@/lib/documents';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

type Participant = {
    id: number;
    user_id: number;
    name: string;
    inactive: boolean;
    amount_sen: number;
    status: string;
    is_mine: boolean;
    can_mark_paid: boolean;
    can_confirm_or_reject: boolean;
    can_mark_inactive_paid: boolean;
    has_payment_proof: boolean;
    payment_proof_url: string | null;
    payment_proof_format: DocumentFormat | null;
};

type AuditLog = {
    id: number;
    action: string;
    description: string;
    user_name: string;
    created_at: string | null;
};

const props = defineProps<{
    expense: {
        id: number;
        name: string;
        category: string;
        amount_sen: number;
        year_month: string;
        description: string | null;
        due_date: string | null;
        notes: string | null;
        split_method: string;
        locked: boolean;
        payment_instructions: string | null;
        payment_qr_url: string | null;
        receipt_url: string | null;
        receipt_format: DocumentFormat | null;
        recurring_series_id: number | null;
        audit_logs: AuditLog[];
        participants: Participant[];
    };
}>();

const house = usePage().props.house;
const showingMarkPaid = ref(false);
const selectedParticipant = ref<Participant | null>(null);
const paymentProof = ref<File | null>(null);

const paidCount = computed(
    () => props.expense.participants.filter((participant) => participant.status === 'paid').length,
);

const memberCount = computed(() => props.expense.participants.length);

const settlementPercent = computed(() => {
    if (memberCount.value === 0) {
        return 0;
    }

    return Math.round((paidCount.value / memberCount.value) * 100);
});

const openMarkPaid = (participant: Participant) => {
    selectedParticipant.value = participant;
    showingMarkPaid.value = true;
};

const action = useAction();

const submitMarkPaid = () => {
    if (!selectedParticipant.value) {
        return;
    }

    action.run('post', route('payments.mark-paid', selectedParticipant.value.id), {
        data: { payment_proof: paymentProof.value },
        forceFormData: true,
        onSuccess: () => {
            showingMarkPaid.value = false;
            paymentProof.value = null;
        },
    });
};

const destroyExpense = () => {
    action.run('delete', route('expenses.destroy', props.expense.id), {
        confirm: 'Delete this expense?',
    });
};

const timelineTone = (actionName: string) => {
    if (actionName.includes('payment') || actionName.includes('confirm') || actionName.includes('paid')) {
        return 'bg-emerald-50 text-emerald-700';
    }

    if (actionName.includes('receipt') || actionName.includes('proof')) {
        return 'bg-sky-50 text-sky-700';
    }

    return 'bg-stone-100 text-stone-600';
};
</script>

<template>
    <Head :title="expense.name" />

    <AuthenticatedLayout>
        <div class="mx-auto max-w-3xl px-4 pt-8 sm:px-6">
            <Link
                :href="route('dashboard')"
                class="inline-flex items-center gap-1.5 text-sm font-medium text-stone-500 transition hover:text-[#14532D]"
            >
                ← Back to expenses
            </Link>

            <div class="mt-4 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0">
                    <p class="text-sm font-medium text-stone-500">
                        {{ formatMonth(expense.year_month) }} · {{ expense.category }}
                    </p>
                    <div class="mt-1.5 flex flex-wrap items-center gap-2">
                        <h1
                            class="font-display text-2xl font-extrabold tracking-tight text-[#1C1917] sm:text-3xl"
                        >
                            {{ expense.name }}
                        </h1>
                        <span
                            v-if="expense.locked"
                            class="inline-flex items-center gap-1 rounded-full border border-amber-200/80 bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-800"
                        >
                            <svg
                                class="h-3.5 w-3.5"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                aria-hidden="true"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"
                                />
                            </svg>
                            Locked
                        </span>
                        <span
                            v-if="expense.recurring_series_id"
                            class="inline-flex items-center gap-1 rounded-full border border-stone-200 bg-stone-50 px-2.5 py-0.5 text-xs font-medium text-stone-600"
                        >
                            Recurring
                            <Link
                                v-if="house?.is_admin"
                                :href="route('recurring.index')"
                                class="text-[#14532D] hover:underline"
                            >
                                Manage
                            </Link>
                        </span>
                    </div>
                </div>

                <div v-if="house?.is_admin" class="flex flex-wrap items-center gap-2">
                    <template v-if="!expense.locked">
                        <Link :href="route('expenses.edit', expense.id)">
                            <SecondaryButton>Edit</SecondaryButton>
                        </Link>
                        <button
                            type="button"
                            class="inline-flex h-11 items-center justify-center rounded-xl border border-rose-200 bg-white px-4 text-sm font-semibold text-rose-700 transition hover:bg-rose-50 disabled:opacity-50"
                            :disabled="action.processing.value"
                            @click="destroyExpense"
                        >
                            Delete
                        </button>
                    </template>
                    <span
                        v-else
                        title="This bill is locked because a payment has already been recorded."
                        class="inline-flex h-11 cursor-not-allowed items-center rounded-xl border border-stone-200 bg-stone-100 px-4 text-sm font-medium text-stone-500 opacity-90"
                    >
                        Editing disabled
                    </span>
                </div>
            </div>

            <section
                class="mt-6 rounded-2xl border border-stone-200 bg-white p-6 shadow-sm"
            >
                <div class="flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="text-xs font-medium text-stone-500">Total bill</p>
                        <p
                            class="mt-1.5 font-display text-3xl font-extrabold tabular-nums tracking-tight text-[#1C1917] sm:text-4xl"
                        >
                            {{ formatMyr(expense.amount_sen) }}
                        </p>
                    </div>
                    <div class="sm:text-right">
                        <p class="text-sm font-medium text-stone-600">
                            <span class="tabular-nums">{{ paidCount }}</span>
                            of
                            <span class="tabular-nums">{{ memberCount }}</span>
                            members paid
                        </p>
                        <div class="mt-2 inline-flex items-center gap-2 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-600" aria-hidden="true" />
                            <span class="tabular-nums">{{ settlementPercent }}%</span> settled
                        </div>
                    </div>
                </div>

                <p v-if="expense.description" class="mt-4 text-sm leading-6 text-stone-600">
                    {{ expense.description }}
                </p>
                <p
                    v-if="expense.notes"
                    class="mt-3 whitespace-pre-line rounded-xl bg-stone-50 px-3 py-2 text-sm leading-6 text-stone-600"
                >
                    <span class="font-semibold text-stone-700">Notes:</span>
                    {{ expense.notes }}
                </p>

                <a
                    v-if="expense.receipt_url"
                    :href="expense.receipt_url"
                    target="_blank"
                    rel="noopener"
                    class="mt-5 inline-flex h-10 items-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3.5 text-sm font-medium text-stone-700 transition hover:bg-stone-50"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                    </svg>
                    {{ documentLinkLabel(expense.receipt_format) }}
                </a>

                <div
                    v-if="expense.locked"
                    class="mt-5 flex items-center gap-2 rounded-xl border border-amber-200/70 bg-amber-50/70 px-3.5 py-2.5 text-xs font-medium text-amber-800"
                >
                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"
                        />
                    </svg>
                    This bill is locked because a payment has already been recorded.
                </div>
            </section>

            <section
                class="mt-6 overflow-hidden rounded-2xl border border-stone-200/90 bg-white shadow-[0_1px_3px_rgba(28,25,23,0.04)]"
            >
                <div class="flex items-center justify-between gap-3 border-b border-stone-100 px-5 py-4 sm:px-6">
                    <h2 class="font-display text-base font-bold tracking-tight text-[#1C1917]">
                        Responsible members
                    </h2>
                    <span
                        class="inline-flex items-center rounded-full bg-stone-100 px-2 py-0.5 text-[11px] font-semibold tabular-nums text-stone-600"
                    >
                        {{ memberCount }}
                    </span>
                </div>

                <ul class="divide-y divide-stone-100">
                    <li
                        v-for="participant in expense.participants"
                        :key="participant.id"
                        class="flex flex-col gap-4 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6"
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <span
                                class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-semibold"
                                :class="avatarTone(participant.name)"
                            >
                                {{ initials(participant.name) }}
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-[#1C1917]">
                                    {{ participant.name }}
                                    <span
                                        v-if="participant.inactive"
                                        class="ms-1 rounded-full bg-stone-100 px-2 py-0.5 text-[11px] font-medium text-stone-500"
                                    >
                                        Inactive
                                    </span>
                                </p>
                                <p class="text-xs font-medium tabular-nums text-stone-500">
                                    {{ formatMyr(participant.amount_sen) }}
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <StatusBadge :status="participant.status" />

                            <PrimaryButton
                                v-if="participant.can_mark_paid"
                                class="h-9 px-3 text-xs"
                                @click="openMarkPaid(participant)"
                            >
                                Mark as paid
                            </PrimaryButton>

                            <a
                                v-if="participant.payment_proof_url"
                                :href="participant.payment_proof_url"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3 py-1.5 text-xs font-medium text-stone-700 transition hover:bg-stone-50"
                            >
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                </svg>
                                {{ documentLinkLabel(participant.payment_proof_format) }}
                            </a>
                            <span
                                v-else-if="participant.has_payment_proof"
                                class="text-xs text-stone-500"
                            >
                                Proof attached (visible to the House Admin)
                            </span>

                            <button
                                v-if="participant.can_confirm_or_reject"
                                type="button"
                                class="inline-flex h-9 items-center rounded-xl bg-[#14532D] px-3 text-xs font-semibold text-white transition hover:bg-[#166534] disabled:opacity-50"
                                :disabled="action.processing.value"
                                @click="
                                    action.run('post', route('payments.confirm', participant.id))
                                "
                            >
                                Confirm Payment
                            </button>
                            <button
                                v-if="participant.can_confirm_or_reject"
                                type="button"
                                class="inline-flex h-9 items-center rounded-xl border border-rose-200 bg-white px-3 text-xs font-semibold text-rose-700 transition hover:bg-rose-50 disabled:opacity-50"
                                :disabled="action.processing.value"
                                @click="
                                    action.run('post', route('payments.reject', participant.id))
                                "
                            >
                                Reject
                            </button>
                            <SecondaryButton
                                v-if="participant.can_mark_inactive_paid"
                                class="h-9 px-3 text-xs"
                                :disabled="action.processing.value"
                                @click="
                                    action.run(
                                        'post',
                                        route('payments.mark-inactive-paid', participant.id),
                                        {
                                            confirm: `Record ${participant.name}'s share as paid? No payment is received in Rumah; this writes the share off.`,
                                        },
                                    )
                                "
                            >
                                Mark paid
                            </SecondaryButton>
                        </div>
                    </li>
                </ul>
            </section>

            <section
                v-if="expense.audit_logs.length"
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

        <Modal :show="showingMarkPaid" max-width="md" @close="showingMarkPaid = false">
            <div class="p-6">
                <h3 class="font-display text-lg font-bold tracking-tight text-[#1C1917]">
                    Mark as paid
                </h3>
                <div class="mt-4">
                    <PaymentDetails
                        v-if="expense.payment_instructions || expense.payment_qr_url"
                        :instructions="expense.payment_instructions"
                        :qr-url="expense.payment_qr_url"
                    />
                    <div
                        v-else
                        class="rounded-xl border border-amber-200/70 bg-amber-50 p-4"
                    >
                        <p class="text-xs font-semibold uppercase tracking-wide text-amber-800">
                            Payment instructions
                        </p>
                        <p class="mt-2 text-sm text-amber-950">
                            No payment instructions set. Confirm with your House Admin before
                            paying.
                        </p>
                    </div>
                </div>
                <div class="mt-4">
                    <label
                        for="payment_proof"
                        class="flex min-h-32 cursor-pointer flex-col items-center justify-center rounded-xl border border-dashed border-stone-300 bg-stone-50/50 px-4 py-6 text-center transition hover:border-[#14532D]/50 hover:bg-stone-50"
                        @dragover.prevent
                        @drop.prevent="
                            paymentProof = $event.dataTransfer?.files?.[0] ?? null
                        "
                    >
                        <span class="text-sm font-medium text-[#1C1917]">
                            {{
                                paymentProof
                                    ? describeSelectedFile(paymentProof)
                                    : 'Drop a transfer screenshot or click to upload'
                            }}
                        </span>
                        <span class="mt-1 text-xs text-stone-500">{{ DOCUMENT_FORMATS_HINT }} · optional</span>
                        <input
                            id="payment_proof"
                            type="file"
                            class="sr-only"
                            :accept="DOCUMENT_ACCEPT"
                            @change="
                                paymentProof =
                                    ($event.target as HTMLInputElement).files?.[0] ?? null
                            "
                        />
                    </label>
                </div>
                <div class="mt-6 flex justify-end gap-3">
                    <SecondaryButton @click="showingMarkPaid = false">Cancel</SecondaryButton>
                    <PrimaryButton :disabled="action.processing.value" @click="submitMarkPaid">
                        I have paid
                    </PrimaryButton>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
