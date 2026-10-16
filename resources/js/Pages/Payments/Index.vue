<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { formatMonth, formatMyr } from '@/lib/money';
import { Head } from '@inertiajs/vue3';

defineProps<{
    history: Array<{
        id: number;
        date: string;
        expense: string;
        month: string;
        amount_sen: number;
        status: string;
        payment_proof_path: string | null;
        payment_proof_url: string | null;
    }>;
}>();
</script>

<template>
    <Head title="Payments" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold tracking-tight text-slate-900">
                Payment history
            </h2>
        </template>

        <div class="py-6 sm:py-8">
            <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">
                <div class="overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-sm">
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
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
