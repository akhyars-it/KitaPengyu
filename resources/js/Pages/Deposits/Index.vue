<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';

type Deduction = {
    id: number;
    amount_sen: number;
    description: string;
};

type DepositRow = {
    id: number;
    name: string;
    user_id: number;
    user_name: string;
    amount_sen: number;
    deducted_sen: number;
    net_refundable_sen: number;
    status: string;
    frozen: boolean;
    deductions: Deduction[];
};

const props = defineProps<{
    deposits: DepositRow[];
    deposit_members: Array<{
        id: number;
        name: string;
    }>;
}>();

const house = usePage().props.house;

const depositForm = useForm({
    user_id: '' as number | '',
    name: '',
    amount: '',
});

const deductionForms = Object.fromEntries(
    props.deposits.map((deposit) => [
        deposit.id,
        useForm({
            amount: '',
            description: '',
        }),
    ]),
);

const submitDeposit = () => {
    depositForm.post(route('deposits.store'), {
        preserveScroll: true,
        onSuccess: () => depositForm.reset(),
    });
};

const submitDeduction = (id: number) => {
    deductionForms[id].post(route('deposits.deductions.store', id), {
        preserveScroll: true,
        onSuccess: () => deductionForms[id].reset(),
    });
};

const refundDeposit = (id: number) => {
    router.post(route('deposits.refund', id), {}, { preserveScroll: true });
};

const forfeitDeposit = (id: number) => {
    router.post(route('deposits.forfeit', id), {}, { preserveScroll: true });
};
</script>

<template>
    <Head title="Deposits" />

    <AuthenticatedLayout>
        <template #header>
            <h2>Deposits</h2>
        </template>

        <section v-if="house?.is_admin">
            <h3>Log deposit</h3>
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
                    Name
                    <input v-model="depositForm.name" type="text" />
                </label>
                <div v-if="depositForm.errors.name">{{ depositForm.errors.name }}</div>
                <label>
                    Amount
                    <input v-model="depositForm.amount" type="text" />
                </label>
                <div v-if="depositForm.errors.amount">{{ depositForm.errors.amount }}</div>
                <button type="submit">Log deposit</button>
            </form>
        </section>

        <ul>
            <li v-for="deposit in deposits" :key="deposit.id">
                <p>{{ deposit.name }} — {{ deposit.user_name }}</p>
                <p>Status: {{ deposit.status }}</p>
                <p>Amount: {{ deposit.amount_sen }}</p>
                <p>Deductions: {{ deposit.deducted_sen }}</p>
                <p>Net refundable: {{ deposit.net_refundable_sen }}</p>

                <ul>
                    <li v-for="deduction in deposit.deductions" :key="deduction.id">
                        {{ deduction.description }} {{ deduction.amount_sen }}
                    </li>
                </ul>

                <form
                    v-if="house?.is_admin && !deposit.frozen"
                    @submit.prevent="submitDeduction(deposit.id)"
                >
                    <label>
                        Amount
                        <input v-model="deductionForms[deposit.id].amount" type="text" />
                    </label>
                    <div v-if="deductionForms[deposit.id].errors.amount">
                        {{ deductionForms[deposit.id].errors.amount }}
                    </div>
                    <label>
                        Description
                        <input v-model="deductionForms[deposit.id].description" type="text" />
                    </label>
                    <div v-if="deductionForms[deposit.id].errors.description">
                        {{ deductionForms[deposit.id].errors.description }}
                    </div>
                    <button type="submit">Add Deduction</button>
                </form>

                <div v-if="house?.is_admin && !deposit.frozen">
                    <button type="button" @click="refundDeposit(deposit.id)">Refund</button>
                    <button type="button" @click="forfeitDeposit(deposit.id)">Forfeit</button>
                </div>
                <a
                    v-if="deposit.status === 'refunded' || deposit.status === 'forfeited'"
                    :href="route('deposits.receipt', deposit.id)"
                >
                    Download Receipt
                </a>
            </li>
        </ul>
        <p v-if="!deposits.length">No deposits.</p>
    </AuthenticatedLayout>
</template>
