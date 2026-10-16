<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextArea from '@/Components/TextArea.vue';
import TextInput from '@/Components/TextInput.vue';
import { computed } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';

const createForm = useForm({
    name: '',
    address: '',
    description: '',
    rental_due_date: '',
    number_of_rooms: '',
    payment_instructions: '',
});

const joinForm = useForm({
    house_code: '',
});

const pageErrors = computed(
    () => usePage().props.errors as Record<string, string>,
);
</script>

<template>
    <Head title="Set up your house" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold tracking-tight text-slate-900">
                Set up your house
            </h2>
        </template>

        <div class="py-6 sm:py-8">
            <div class="mx-auto grid max-w-5xl gap-6 px-4 sm:px-6 lg:grid-cols-2 lg:px-8">
                <section class="rounded-2xl border border-slate-100 bg-white p-6 shadow-sm">
                    <h3 class="text-lg font-semibold text-slate-900">Create a house</h3>
                    <p class="mt-1 text-sm text-slate-600">
                        You will become the House Admin and get a join code for housemates.
                    </p>

                    <form
                        class="mt-6 space-y-4"
                        @submit.prevent="createForm.post(route('houses.store'))"
                    >
                        <div>
                            <InputLabel for="name" value="House name" />
                            <TextInput
                                id="name"
                                class="mt-1 block w-full"
                                v-model="createForm.name"
                                required
                            />
                            <InputError class="mt-2" :message="createForm.errors.name" />
                        </div>
                        <div>
                            <InputLabel for="address" value="Address (optional)" />
                            <TextInput
                                id="address"
                                class="mt-1 block w-full"
                                v-model="createForm.address"
                            />
                        </div>
                        <div>
                            <InputLabel for="rental_due_date" value="Rental due date (optional)" />
                            <TextInput
                                id="rental_due_date"
                                class="mt-1 block w-full"
                                v-model="createForm.rental_due_date"
                                placeholder="1st of every month"
                            />
                        </div>
                        <div>
                            <InputLabel for="payment_instructions" value="Payment instructions (optional)" />
                            <TextArea
                                id="payment_instructions"
                                class="mt-1 block w-full"
                                v-model="createForm.payment_instructions"
                            />
                            <p class="mt-1 text-xs text-slate-500">
                                Shown when a housemate marks a bill as paid. Example: DuitNow ID or bank details.
                            </p>
                        </div>
                        <InputError :message="pageErrors.house" />
                        <PrimaryButton :disabled="createForm.processing">
                            Create house
                        </PrimaryButton>
                    </form>
                </section>

                <section class="rounded-2xl border border-slate-100 bg-white p-6 shadow-sm">
                    <h3 class="text-lg font-semibold text-slate-900">Join a house</h3>
                    <p class="mt-1 text-sm text-slate-600">
                        Enter the code from your House Admin.
                    </p>

                    <form
                        class="mt-6 space-y-4"
                        @submit.prevent="joinForm.post(route('houses.join'))"
                    >
                        <div>
                            <InputLabel for="house_code" value="House code" />
                            <TextInput
                                id="house_code"
                                class="mt-1 block w-full"
                                v-model="joinForm.house_code"
                                required
                                placeholder="xHejP17K27"
                            />
                            <InputError class="mt-2" :message="joinForm.errors.house_code" />
                        </div>
                        <PrimaryButton :disabled="joinForm.processing">
                            Join house
                        </PrimaryButton>
                    </form>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
