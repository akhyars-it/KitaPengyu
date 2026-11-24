<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DangerButton from '@/Components/DangerButton.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { formatMonth, formatMyr } from '@/lib/money';
import { useAction } from '@/lib/useAction';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';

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
        receipt_url: string | null;
        audit_logs: AuditLog[];
        participants: Participant[];
    };
}>();

const house = usePage().props.house;
const showingMarkPaid = ref(false);
const selectedParticipant = ref<Participant | null>(null);
const paymentProof = ref<File | null>(null);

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
</script>

<template>
    <Head :title="expense.name" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-sm text-slate-500">
                        {{ formatMonth(expense.year_month) }} · {{ expense.category }}
                    </p>
                    <h2 class="mt-1 flex items-center gap-2 text-xl font-semibold tracking-tight text-slate-900">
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
                    </h2>
                </div>
                <div v-if="house?.is_admin" class="flex gap-2">
                    <Link v-if="!expense.locked" :href="route('expenses.edit', expense.id)">
                        <SecondaryButton>Edit</SecondaryButton>
                    </Link>
                    <span
                        v-else
                        title="Locked: Payments in progress"
                        class="inline-flex cursor-not-allowed opacity-40"
                    >
                        <SecondaryButton disabled>Edit</SecondaryButton>
                    </span>
                    <DangerButton
                        v-if="!expense.locked"
                        :disabled="action.processing.value"
                        @click="destroyExpense"
                    >
                        Delete
                    </DangerButton>
                    <span
                        v-else
                        title="Locked: Payments in progress"
                        class="inline-flex cursor-not-allowed opacity-40"
                    >
                        <DangerButton disabled>Delete</DangerButton>
                    </span>
                </div>
            </div>
        </template>

        <div class="py-6 sm:py-8">
            <div class="mx-auto max-w-3xl space-y-6 px-4 sm:px-6 lg:px-8">
                <section class="rounded-2xl border border-slate-100 bg-white p-6 shadow-sm">
                    <p class="text-sm font-medium text-slate-500">Total</p>
                    <p class="mt-1 text-3xl font-extrabold tracking-tight text-slate-900">
                        {{ formatMyr(expense.amount_sen) }}
                    </p>
                    <p v-if="expense.locked" class="mt-3 text-sm text-amber-700">
                        This bill is locked because a payment has already been made.
                    </p>
                    <p v-if="expense.description" class="mt-4 text-sm text-slate-700">
                        {{ expense.description }}
                    </p>
                    <a
                        v-if="expense.receipt_url"
                        :href="expense.receipt_url"
                        target="_blank"
                        rel="noopener"
                        class="mt-5 inline-flex h-11 items-center rounded-2xl bg-slate-900 px-4 text-sm font-semibold text-white shadow-sm hover:bg-slate-800"
                    >
                        View attached bill
                    </a>
                </section>

                <section class="overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
                        <h3 class="font-semibold text-slate-900">Responsible members</h3>
                    </div>
                    <ul class="divide-y divide-slate-100">
                        <li
                            v-for="participant in expense.participants"
                            :key="participant.id"
                            class="flex flex-col gap-4 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6"
                        >
                            <div class="flex items-start gap-3">
                                <span
                                    class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-slate-100 text-sm font-bold text-slate-700"
                                >
                                    {{ participant.name.charAt(0) }}
                                </span>
                                <div>
                                    <p class="font-semibold text-slate-900">
                                        {{ participant.name }}
                                        <span
                                            v-if="participant.inactive"
                                            class="ms-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-500"
                                        >
                                            Inactive
                                        </span>
                                    </p>
                                    <p class="text-sm text-slate-500">
                                        {{ formatMyr(participant.amount_sen) }}
                                    </p>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <StatusBadge :status="participant.status" />
                                <PrimaryButton
                                    v-if="participant.can_mark_paid"
                                    @click="openMarkPaid(participant)"
                                >
                                    Mark as paid
                                </PrimaryButton>
                                <a
                                    v-if="participant.payment_proof_url"
                                    :href="participant.payment_proof_url"
                                    target="_blank"
                                    rel="noopener"
                                    class="inline-flex h-11 items-center rounded-2xl border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50"
                                >
                                    View payment proof
                                </a>
                                <span
                                    v-else-if="participant.has_payment_proof"
                                    class="text-xs text-slate-500"
                                >
                                    Proof attached (visible to the House Admin)
                                </span>
                                <button
                                    v-if="participant.can_confirm_or_reject"
                                    type="button"
                                    class="inline-flex h-11 items-center rounded-2xl bg-emerald-600 px-4 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 disabled:opacity-50"
                                    :disabled="action.processing.value"
                                    @click="
                                        action.run(
                                            'post',
                                            route('payments.confirm', participant.id),
                                        )
                                    "
                                >
                                    Confirm Payment
                                </button>
                                <button
                                    v-if="participant.can_confirm_or_reject"
                                    type="button"
                                    class="inline-flex h-11 items-center rounded-2xl border border-rose-200 bg-white px-4 text-sm font-semibold text-rose-700 shadow-sm hover:bg-rose-50 disabled:opacity-50"
                                    :disabled="action.processing.value"
                                    @click="
                                        action.run(
                                            'post',
                                            route('payments.reject', participant.id),
                                        )
                                    "
                                >
                                    Reject
                                </button>
                                <SecondaryButton
                                    v-if="participant.can_mark_inactive_paid"
                                    :disabled="action.processing.value"
                                    @click="
                                        action.run(
                                            'post',
                                            route(
                                                'payments.mark-inactive-paid',
                                                participant.id,
                                            ),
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
                    class="rounded-2xl border border-slate-100 bg-white p-5 shadow-sm sm:p-6"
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
                            <p class="text-sm font-medium text-slate-900">
                                {{ log.user_name }}
                            </p>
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

        <Modal :show="showingMarkPaid" max-width="md" @close="showingMarkPaid = false">
            <div class="p-6">
                <h3 class="text-lg font-semibold text-slate-900">Mark as paid</h3>
                <div class="mt-4 rounded-2xl border border-amber-100 bg-amber-50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-amber-800">
                        Payment instructions
                    </p>
                    <p class="mt-2 whitespace-pre-line text-sm text-amber-950">
                        {{
                            expense.payment_instructions ||
                            'No payment instructions set. Confirm with your House Admin before paying.'
                        }}
                    </p>
                </div>
                <div class="mt-4">
                    <label
                        for="payment_proof"
                        class="flex min-h-32 cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50 px-4 py-6 text-center"
                        @dragover.prevent
                        @drop.prevent="
                            paymentProof = $event.dataTransfer?.files?.[0] ?? null
                        "
                    >
                        <span class="text-sm font-medium text-slate-700">
                            {{
                                paymentProof
                                    ? paymentProof.name
                                    : 'Drop a transfer screenshot or click to upload'
                            }}
                        </span>
                        <span class="mt-1 text-xs text-slate-500">JPG, PNG, or PDF · optional</span>
                        <input
                            id="payment_proof"
                            type="file"
                            class="sr-only"
                            accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                            @change="
                                paymentProof =
                                    ($event.target as HTMLInputElement).files?.[0] ??
                                    null
                            "
                        />
                    </label>
                </div>
                <div class="mt-6 flex justify-end gap-3">
                    <SecondaryButton @click="showingMarkPaid = false">Cancel</SecondaryButton>
                    <PrimaryButton :disabled="action.processing.value" @click="submitMarkPaid">I have paid</PrimaryButton>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
