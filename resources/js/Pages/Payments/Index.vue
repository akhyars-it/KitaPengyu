<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Checkbox from '@/Components/Checkbox.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { formatMonth, formatMyr } from '@/lib/money';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    unpaid: Array<{
        id: number;
        expense: string;
        month: string;
        amount_sen: number;
    }>;
    history: Array<{
        id: number;
        date: string;
        expense: string;
        month: string;
        amount_sen: number;
        status: string;
        payment_proof_url: string | null;
    }>;
}>();

const form = useForm({
    expense_participant_ids: [] as number[],
    receipt: null as File | null,
    notes: '',
});

const selectedTotalSen = computed(() =>
    props.unpaid
        .filter((item) => form.expense_participant_ids.includes(item.id))
        .reduce((sum, item) => sum + item.amount_sen, 0),
);

const toggleShare = (id: number, checked: boolean) => {
    if (checked) {
        if (!form.expense_participant_ids.includes(id)) {
            form.expense_participant_ids.push(id);
        }

        return;
    }

    form.expense_participant_ids = form.expense_participant_ids.filter((value) => value !== id);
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
        <template #header>
            <h2 class="text-xl font-semibold tracking-tight text-slate-900">
                Payments
            </h2>
        </template>

        <div class="py-6 sm:py-8">
            <div class="mx-auto max-w-4xl space-y-6 px-4 sm:px-6 lg:px-8">
                <section class="overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
                        <h3 class="font-semibold text-slate-900">Pay unpaid expenses</h3>
                        <p class="mt-1 text-sm text-slate-500">
                            Select one or more unpaid shares, attach a receipt, and submit a single payment.
                        </p>
                    </div>

                    <form v-if="unpaid.length" class="space-y-5 p-5 sm:p-6" @submit.prevent="submit">
                        <div class="space-y-3">
                            <label
                                v-for="item in unpaid"
                                :key="item.id"
                                class="flex cursor-pointer items-start gap-3 rounded-2xl border border-slate-100 p-4 hover:bg-slate-50"
                            >
                                <Checkbox
                                    class="mt-1"
                                    :checked="form.expense_participant_ids.includes(item.id)"
                                    @update:checked="toggleShare(item.id, $event)"
                                />
                                <span class="min-w-0 flex-1">
                                    <span class="flex items-start justify-between gap-3">
                                        <span>
                                            <span class="block font-semibold text-slate-900">{{ item.expense }}</span>
                                            <span class="block text-sm text-slate-500">{{ formatMonth(item.month) }}</span>
                                        </span>
                                        <span class="font-semibold text-slate-900">{{ formatMyr(item.amount_sen) }}</span>
                                    </span>
                                </span>
                            </label>
                            <InputError :message="form.errors.expense_participant_ids" />
                        </div>

                        <div class="flex items-center justify-between rounded-2xl bg-slate-50 px-4 py-3">
                            <p class="text-sm font-medium text-slate-500">Selected total</p>
                            <p class="text-lg font-bold text-slate-900">{{ formatMyr(selectedTotalSen) }}</p>
                        </div>

                        <div>
                            <InputLabel for="receipt" value="Receipt" />
                            <input
                                id="receipt"
                                type="file"
                                accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                                class="mt-1 block w-full text-sm text-slate-600 file:me-4 file:rounded-xl file:border-0 file:bg-slate-900 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-slate-800"
                                @change="
                                    form.receipt =
                                        ($event.target as HTMLInputElement).files?.[0] ??
                                        null
                                "
                            />
                            <InputError class="mt-2" :message="form.errors.receipt" />
                        </div>

                        <div>
                            <InputLabel for="notes" value="Notes" />
                            <textarea
                                id="notes"
                                v-model="form.notes"
                                rows="3"
                                class="mt-1 block w-full rounded-2xl border-slate-200 text-sm shadow-sm focus:border-slate-900 focus:ring-slate-900"
                            />
                            <InputError class="mt-2" :message="form.errors.notes" />
                        </div>

                        <div class="flex justify-end">
                            <PrimaryButton
                                :class="{ 'opacity-25': form.processing }"
                                :disabled="form.processing || form.expense_participant_ids.length === 0"
                            >
                                Submit payment
                            </PrimaryButton>
                        </div>
                    </form>
                    <p v-else class="px-6 py-10 text-sm text-slate-500">
                        You have no unpaid expenses to settle.
                    </p>
                </section>

                <section class="overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
                        <h3 class="font-semibold text-slate-900">Payment history</h3>
                    </div>
                    <div v-if="history.length" class="space-y-3 p-4 md:hidden">
                        <article
                            v-for="item in history"
                            :key="item.id"
                            class="rounded-2xl border border-slate-100 p-4"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="font-semibold text-slate-900">{{ item.expense }}</p>
                                    <p class="text-sm text-slate-500">
                                        {{ item.date }} · {{ formatMonth(item.month) }}
                                    </p>
                                </div>
                                <p class="font-semibold text-slate-900">{{ formatMyr(item.amount_sen) }}</p>
                            </div>
                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                <StatusBadge :status="item.status" />
                                <a
                                    v-if="item.payment_proof_url"
                                    :href="item.payment_proof_url"
                                    target="_blank"
                                    rel="noopener"
                                    class="text-sm font-medium text-slate-900"
                                >
                                    View proof
                                </a>
                            </div>
                        </article>
                    </div>
                    <table v-if="history.length" class="hidden min-w-full text-left text-sm md:table">
                        <thead class="bg-slate-50 text-slate-500">
                            <tr>
                                <th class="px-6 py-3 font-medium">Date</th>
                                <th class="px-6 py-3 font-medium">Expense</th>
                                <th class="px-6 py-3 font-medium">Amount</th>
                                <th class="px-6 py-3 font-medium">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="item in history" :key="item.id" class="hover:bg-slate-50">
                                <td class="px-6 py-4 text-slate-700">{{ item.date }}</td>
                                <td class="px-6 py-4">
                                    <p class="font-medium text-slate-900">{{ item.expense }}</p>
                                    <p class="text-xs text-slate-500">{{ formatMonth(item.month) }}</p>
                                </td>
                                <td class="px-6 py-4 font-medium">{{ formatMyr(item.amount_sen) }}</td>
                                <td class="px-6 py-4">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <StatusBadge :status="item.status" />
                                        <a
                                            v-if="item.payment_proof_url"
                                            :href="item.payment_proof_url"
                                            target="_blank"
                                            rel="noopener"
                                            class="text-sm font-medium text-slate-900"
                                        >
                                            Proof
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="px-6 py-10 text-sm text-slate-500">
                        You have no payment records in this house yet.
                    </p>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
