<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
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
        <div class="mx-auto max-w-xl px-4 py-8 sm:py-12">
            <div class="mb-8">
                <div
                    class="inline-flex items-center gap-2 rounded-full border border-stone-200 bg-white px-3 py-1.5 text-xs font-semibold tracking-wide text-stone-600 shadow-sm"
                >
                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-600" aria-hidden="true" />
                    HOUSE SETUP
                </div>
                <h1
                    class="mt-4 font-display text-2xl font-extrabold tracking-tight text-[#1C1917] sm:text-3xl"
                >
                    Set up your house
                </h1>
                <p class="mt-2 max-w-lg text-sm leading-6 text-[#57534E] sm:text-base">
                    Create a shared ledger for your unit, or join one using a housemate’s invite code.
                </p>
            </div>

            <div class="space-y-6">
                <section
                    class="rounded-2xl border border-stone-200 bg-white p-6 shadow-sm sm:p-8"
                >
                    <h2 class="font-display text-lg font-bold tracking-tight text-[#1C1917]">
                        Create a house
                    </h2>
                    <p class="mt-1 text-sm text-[#57534E]">
                        You’ll become the House Admin and get a shareable join code.
                    </p>

                    <form
                        class="mt-6 space-y-4"
                        @submit.prevent="createForm.post(route('houses.store'))"
                    >
                        <div>
                            <InputLabel for="name" value="House name" />
                            <TextInput
                                id="name"
                                v-model="createForm.name"
                                required
                                placeholder="e.g. Unit B-12-04 or Rumah Seksyen 7"
                            />
                            <InputError :message="createForm.errors.name" />
                        </div>

                        <div class="mt-5 border-t border-stone-100 pt-5">
                            <p class="mb-4 text-xs font-medium text-stone-400">
                                Optional details (you can edit these later)
                            </p>

                            <div class="space-y-4">
                                <div>
                                    <div class="mb-1.5 flex items-center justify-between gap-3">
                                        <label for="address" class="text-xs font-semibold text-stone-700">
                                            Address
                                        </label>
                                        <span class="text-[11px] font-normal text-stone-400">Optional</span>
                                    </div>
                                    <TextInput
                                        id="address"
                                        v-model="createForm.address"
                                        placeholder="e.g. Residensi Vista, Kuala Lumpur"
                                    />
                                </div>

                                <div>
                                    <div class="mb-1.5 flex items-center justify-between gap-3">
                                        <label
                                            for="rental_due_date"
                                            class="text-xs font-semibold text-stone-700"
                                        >
                                            Rental due date
                                        </label>
                                        <span class="text-[11px] font-normal text-stone-400">Optional</span>
                                    </div>
                                    <div class="relative">
                                        <span
                                            class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-stone-400"
                                            aria-hidden="true"
                                        >
                                            <svg
                                                class="h-4 w-4"
                                                viewBox="0 0 24 24"
                                                fill="none"
                                                stroke="currentColor"
                                                stroke-width="1.8"
                                            >
                                                <path
                                                    stroke-linecap="round"
                                                    stroke-linejoin="round"
                                                    d="M6.75 3v2.25M17.25 3v2.25M3.75 8.25h16.5M4.5 6.75h15A1.5 1.5 0 0 1 21 8.25v10.5a1.5 1.5 0 0 1-1.5 1.5h-15a1.5 1.5 0 0 1-1.5-1.5V8.25a1.5 1.5 0 0 1 1.5-1.5Z"
                                                />
                                            </svg>
                                        </span>
                                        <TextInput
                                            id="rental_due_date"
                                            class="pl-10"
                                            v-model="createForm.rental_due_date"
                                            placeholder="1st of every month"
                                        />
                                    </div>
                                </div>

                                <div>
                                    <div class="mb-1.5 flex items-center justify-between gap-3">
                                        <label
                                            for="payment_instructions"
                                            class="text-xs font-semibold text-stone-700"
                                        >
                                            Payment instructions
                                        </label>
                                        <span class="text-[11px] font-normal text-stone-400">Optional</span>
                                    </div>
                                    <TextArea
                                        id="payment_instructions"
                                        class="block"
                                        rows="3"
                                        v-model="createForm.payment_instructions"
                                        placeholder="e.g. DuitNow ID: 012-345 6789 (Maybank - Amir)"
                                    />
                                    <p class="mt-1.5 text-xs text-stone-500">
                                        Shown to housemates when they mark a bill as paid.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <InputError :message="pageErrors.house" />

                        <PrimaryButton
                            class="w-full gap-2"
                            :disabled="createForm.processing"
                        >
                            Create house
                            <svg
                                class="h-4 w-4"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                aria-hidden="true"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"
                                />
                            </svg>
                        </PrimaryButton>
                    </form>
                </section>

                <section
                    class="rounded-2xl border border-stone-200 bg-white p-6 shadow-sm sm:p-8"
                >
                    <h2 class="font-display text-lg font-bold tracking-tight text-[#1C1917]">
                        Join a house
                    </h2>
                    <p class="mt-1 text-sm text-[#57534E]">
                        Enter the invite code from your House Admin.
                    </p>

                    <form
                        class="mt-6 space-y-4"
                        @submit.prevent="joinForm.post(route('houses.join'))"
                    >
                        <div>
                            <InputLabel for="house_code" value="House code" />
                            <TextInput
                                id="house_code"
                                v-model="joinForm.house_code"
                                required
                                placeholder="xHejP17K27"
                            />
                            <InputError :message="joinForm.errors.house_code" />
                        </div>
                        <SecondaryButton
                            type="submit"
                            class="w-full"
                            :disabled="joinForm.processing"
                        >
                            Join house
                        </SecondaryButton>
                    </form>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
