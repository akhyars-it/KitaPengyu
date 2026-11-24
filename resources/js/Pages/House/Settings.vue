<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextArea from '@/Components/TextArea.vue';
import TextInput from '@/Components/TextInput.vue';
import { useAction } from '@/lib/useAction';
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const action = useAction();

const props = defineProps<{
    houseSettings: {
        name: string;
        address: string | null;
        description: string | null;
        rental_due_date: string | null;
        number_of_rooms: number | null;
        payment_instructions: string | null;
        house_code: string;
        house_code_enabled: boolean;
    };
}>();

const copied = ref(false);
const isEditing = ref(false);

const form = useForm({
    name: props.houseSettings.name,
    address: props.houseSettings.address ?? '',
    description: props.houseSettings.description ?? '',
    rental_due_date: props.houseSettings.rental_due_date ?? '',
    number_of_rooms: props.houseSettings.number_of_rooms
        ? String(props.houseSettings.number_of_rooms)
        : '',
    payment_instructions: props.houseSettings.payment_instructions ?? '',
});

const copyCode = async () => {
    await navigator.clipboard.writeText(props.houseSettings.house_code);
    copied.value = true;
    setTimeout(() => {
        copied.value = false;
    }, 1500);
};
</script>

<template>
    <Head title="House settings" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold tracking-tight text-slate-900">
                House settings
            </h2>
        </template>

        <div class="py-6 sm:py-8">
            <div class="mx-auto max-w-3xl space-y-6 px-4 sm:px-6 lg:px-8">
                <section class="rounded-2xl border border-slate-100 bg-white p-6 shadow-sm">
                    <h3 class="font-semibold text-slate-900">House code</h3>
                    <p class="mt-3 font-mono text-2xl tracking-wide text-slate-900">
                        {{ houseSettings.house_code }}
                    </p>
                    <p class="mt-2 text-sm text-slate-500">
                        {{
                            houseSettings.house_code_enabled
                                ? 'Active — housemates can join with this code.'
                                : 'Disabled — joining is blocked until you regenerate.'
                        }}
                    </p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="inline-flex h-11 items-center rounded-full border border-slate-100 bg-white px-4 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50"
                            @click="copyCode"
                        >
                            {{ copied ? 'Copied!' : 'Copy house code' }}
                        </button>
                        <SecondaryButton
                            :disabled="action.processing.value"
                            @click="
                                action.run('post', route('house.code.regenerate'), {
                                    confirm: 'Generate a new house code? The current code will stop working.',
                                })
                            "
                        >
                            Regenerate
                        </SecondaryButton>
                        <SecondaryButton
                            v-if="houseSettings.house_code_enabled"
                            :disabled="action.processing.value"
                            @click="action.run('post', route('house.code.disable'))"
                        >
                            Disable
                        </SecondaryButton>
                    </div>
                </section>

                <section class="space-y-4 rounded-2xl border border-slate-100 bg-white p-6 shadow-sm">
                    <div
                        v-if="!isEditing"
                        class="space-y-5"
                    >
                        <div>
                            <p class="text-sm text-slate-500">House name</p>
                            <p class="mt-1 font-medium text-slate-900">{{ form.name }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-slate-500">Address</p>
                            <p class="mt-1 whitespace-pre-line font-medium text-slate-900">
                                {{ form.address || '—' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-sm text-slate-500">Rental due date</p>
                            <p class="mt-1 font-medium text-slate-900">
                                {{ form.rental_due_date || '—' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-sm text-slate-500">Number of rooms</p>
                            <p class="mt-1 font-medium text-slate-900">
                                {{ form.number_of_rooms || '—' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-sm text-slate-500">Description</p>
                            <p class="mt-1 whitespace-pre-line font-medium text-slate-900">
                                {{ form.description || '—' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-sm text-slate-500">Payment instructions</p>
                            <p class="mt-1 whitespace-pre-line font-medium text-slate-900">
                                {{ form.payment_instructions || '—' }}
                            </p>
                        </div>
                        <PrimaryButton type="button" @click="isEditing = true">
                            Edit Settings
                        </PrimaryButton>
                    </div>

                    <form
                        v-else
                        class="space-y-4"
                        @submit.prevent="
                            form.patch(route('house.update'), {
                                onSuccess: () => {
                                    isEditing = false;
                                },
                            })
                        "
                    >
                        <div>
                            <InputLabel for="name" value="House name" />
                            <TextInput id="name" class="mt-1 block w-full" v-model="form.name" required />
                            <InputError class="mt-2" :message="form.errors.name" />
                        </div>
                        <div>
                            <InputLabel for="address" value="Address" />
                            <textarea
                                id="address"
                                v-model="form.address"
                                class="mt-1 w-full rounded-lg border-slate-200 p-3"
                            ></textarea>
                        </div>
                        <div>
                            <InputLabel for="rental_due_date" value="Rental due date" />
                            <TextInput
                                id="rental_due_date"
                                class="mt-1 block w-full"
                                v-model="form.rental_due_date"
                            />
                        </div>
                        <div>
                            <InputLabel for="number_of_rooms" value="Number of rooms" />
                            <TextInput
                                id="number_of_rooms"
                                class="mt-1 block w-full"
                                v-model="form.number_of_rooms"
                            />
                        </div>
                        <div>
                            <InputLabel for="description" value="Description" />
                            <TextArea id="description" class="mt-1 block w-full" v-model="form.description" />
                        </div>
                        <div>
                            <InputLabel for="payment_instructions" value="Payment instructions" />
                            <TextArea
                                id="payment_instructions"
                                class="mt-1 block w-full"
                                v-model="form.payment_instructions"
                            />
                            <p class="mt-1 text-xs text-slate-500">
                                Shown in the Mark as Paid confirmation. Bank, DuitNow, or who to pay.
                            </p>
                        </div>
                        <PrimaryButton :disabled="form.processing">Save</PrimaryButton>
                    </form>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
